<?php

namespace App\Http\Controllers\Api\Students;

use App\Http\Controllers\Controller;
use App\Http\Resources\Students\StudentDocumentResource;
use App\Http\Resources\Students\StudentIdCardResource;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentIdCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StudentRecordsController extends Controller
{
    /** @var array<string, string> */
    private const STUDENT_DOCUMENT_CATEGORIES = [
        'birth_certificate' => 'Birth Certificate',
        'medical_record' => 'Medical Record',
        'previous_transcript' => 'Previous Transcript',
    ];

    /** @var array<string, string> */
    private const STAFF_ONLY_DOCUMENT_CATEGORIES = [
        'identity_document' => 'Identity Document',
        'other' => 'Other',
    ];

    public function bulkIdCards(Request $request, School $school): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewSchoolIdCards', [Student::class, (int) $school->id]);

        $filters = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $cards = StudentIdCard::query()
            ->where('school_id', $school->id)
            ->where('status', 'active')
            ->where(fn (Builder $query) => $query->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->whereHas('student', fn (Builder $query) => $query->where('school_id', $school->id))
            ->with($this->idCardRelations())
            ->orderBy('student_id')
            ->paginate($filters['per_page'] ?? 50);

        return StudentIdCardResource::collection($cards);
    }

    public function issueBulkIdCards(Request $request, School $school): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('manageSchoolIdCards', [Student::class, (int) $school->id]);

        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:100'],
            'student_ids.*' => ['required', 'integer', 'distinct', 'exists:students,id'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after:issued_on'],
        ]);
        $studentIds = array_map('intval', $validated['student_ids']);
        $cardAttributes = [
            'issued_on' => $validated['issued_on'],
            'expires_on' => $validated['expires_on'] ?? null,
        ];

        $cards = DB::transaction(function () use ($school, $studentIds, $user, $cardAttributes) {
            $students = Student::query()
                ->whereKey($studentIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            abort_unless(
                $students->count() === count($studentIds)
                && $students->every(fn (Student $student): bool => (int) $student->school_id === (int) $school->id),
                404,
            );

            return $students->map(function (Student $student) use ($user, $cardAttributes): StudentIdCard {
                Gate::authorize('manageIdCard', $student);

                return $this->createIssuedIdCard($student, $user, $cardAttributes);
            });
        });

        return StudentIdCardResource::collection($cards->load($this->idCardRelations()))
            ->response()
            ->setStatusCode(201);
    }

    public function documents(Request $request, Student $student): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewDocuments', [$student, (int) $student->school_id]);

        $documents = $student->documents()
            ->when(! $this->isLinkedFamilyMember($user, $student), fn (Builder $query) => $query
                ->where('school_id', $student->school_id))
            ->with(['uploader:id,name', 'reviewer:id,name'])
            ->latest()->paginate(min(max($request->integer('per_page', 25), 1), 100));

        $canUpload = Gate::forUser($user)->allows('manageDocuments', $student);

        return StudentDocumentResource::collection($documents)->additional([
            'can_upload' => $canUpload,
            'eligible_categories' => $canUpload ? $this->eligibleCategoriesFor($student, $user) : [],
        ]);
    }

    public function uploadDocument(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('manageDocuments', $student);

        $isRecordOfficer = $user->hasRole('record_officer') && $user->hasPermissionTo('students.documents.manage');
        $allowedCategories = array_keys($this->allowedCategoriesForUser($user));
        $validated = $request->validate([
            'document_type' => ['required', 'string', Rule::in($allowedCategories)],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'document_type.in' => 'Choose an eligible student record category.',
            'file.required' => 'Choose a PDF, JPG, or PNG document to upload.',
            'file.mimes' => 'Choose a PDF, JPG, or PNG file.',
            'file.max' => 'The file must be 10 MB or smaller.',
        ]);

        $category = (string) $validated['document_type'];
        $enforcesSingleActive = $category !== 'other' || ! $isRecordOfficer;
        if ($enforcesSingleActive && $this->hasBlockingDocument($student, $category)) {
            throw ValidationException::withMessages([
                'document_type' => ['A pending or verified document already exists for this category.'],
            ]);
        }

        $file = $validated['file'];
        $storagePath = $file->store('student-documents/'.$student->school_id.'/'.$student->id, 'local');
        abort_unless(is_string($storagePath) && $storagePath !== '', 500, 'The document could not be stored.');

        try {
            $document = DB::transaction(function () use ($student, $user, $isRecordOfficer, $category, $enforcesSingleActive, $file, $storagePath): StudentDocument {
                $lockedStudent = Student::query()->with('school:id,status')->whereKey($student->id)->lockForUpdate()->firstOrFail();
                if (! $isRecordOfficer) {
                    abort_unless(
                        (int) $lockedStudent->user_id === (int) $user->id
                        && $lockedStudent->status === 'active'
                        && $lockedStudent->school?->status === 'active',
                        403,
                    );
                }

                if ($enforcesSingleActive && $this->hasBlockingDocument($lockedStudent, $category)) {
                    throw ValidationException::withMessages([
                        'document_type' => ['A pending or verified document already exists for this category.'],
                    ]);
                }

                return $lockedStudent->documents()->create([
                    'school_id' => $lockedStudent->school_id,
                    'uploaded_by' => $user->id,
                    'document_type' => $category,
                    'original_name' => $this->safeOriginalName($file->getClientOriginalName()),
                    'storage_path' => $storagePath,
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'size_bytes' => (int) $file->getSize(),
                    'status' => 'pending',
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storagePath);
            throw $exception;
        }

        return (new StudentDocumentResource($document->load(['uploader:id,name', 'reviewer:id,name'])))
            ->response()->setStatusCode(201);
    }

    public function downloadDocument(Request $request, StudentDocument $studentDocument): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $studentDocument->loadMissing('student');
        Gate::authorize('viewDocuments', [$studentDocument->student, (int) $studentDocument->school_id]);
        abort_unless(Storage::disk('local')->exists($studentDocument->storage_path), 404);

        return Storage::disk('local')->download($studentDocument->storage_path, $studentDocument->original_name, [
            'Content-Type' => $studentDocument->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reviewDocument(Request $request, StudentDocument $studentDocument): StudentDocumentResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $studentDocument->loadMissing('student');
        Gate::authorize('reviewDocuments', [$studentDocument->student, (int) $studentDocument->school_id]);
        abort_unless($studentDocument->status === 'pending', 409);
        $validated = $request->validate([
            'decision' => ['required', 'in:verified,rejected'],
            'review_note' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000'],
        ]);
        $reviewedDocument = DB::transaction(function () use ($studentDocument, $user, $validated): StudentDocument {
            $lockedDocument = StudentDocument::query()->whereKey($studentDocument->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedDocument->status === 'pending', 409);
            $lockedDocument->forceFill([
                'status' => $validated['decision'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ])->save();

            return $lockedDocument;
        });

        return new StudentDocumentResource($reviewedDocument->load(['uploader:id,name', 'reviewer:id,name']));
    }

    public function currentIdCard(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewIdCard', $student);
        $card = $student->idCards()
            ->where('school_id', $student->school_id)
            ->where('status', 'active')
            ->where(fn (Builder $query) => $query->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->with($this->idCardRelations())
            ->latest('issued_on')->first();

        return response()->json(['data' => $card === null ? null : new StudentIdCardResource($card)]);
    }

    public function issueIdCard(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('manageIdCard', $student);
        $validated = $request->validate([
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after:issued_on'],
        ]);

        $card = DB::transaction(function () use ($student, $user, $validated): StudentIdCard {
            $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            return $this->createIssuedIdCard($lockedStudent, $user, $validated);
        });

        return (new StudentIdCardResource($card->load($this->idCardRelations())))
            ->response()->setStatusCode(201);
    }

    public function showPhoto(Request $request, Student $student): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewIdCard', $student);
        abort_unless(
            is_string($student->photo_storage_path)
            && $student->photo_storage_path !== ''
            && Storage::disk('local')->exists($student->photo_storage_path),
            404,
        );

        return Storage::disk('local')->response($student->photo_storage_path, null, [
            'Content-Type' => $student->photo_mime_type ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function uploadPhoto(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('uploadPhoto', $student);

        $validated = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'photo.required' => 'Choose a JPG, PNG, or WEBP photo to upload.',
            'photo.image' => 'The selected file must be a valid image.',
            'photo.mimes' => 'Choose a JPG, PNG, or WEBP photo.',
            'photo.max' => 'The photo must be 5 MB or smaller.',
        ]);

        $file = $validated['photo'];
        $storagePath = $file->store('student-photos/'.$student->school_id.'/'.$student->id, 'local');
        abort_unless(is_string($storagePath) && $storagePath !== '', 500, 'The student photo could not be stored.');
        $mimeType = $file->getMimeType() ?? 'image/jpeg';

        try {
            $updatedStudent = DB::transaction(function () use ($student, $storagePath, $mimeType): Student {
                $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
                $previousPath = $lockedStudent->photo_storage_path;

                $lockedStudent->forceFill([
                    'photo_storage_path' => $storagePath,
                    'photo_mime_type' => $mimeType,
                    'photo_updated_at' => now(),
                ])->save();

                if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $storagePath) {
                    DB::afterCommit(static function () use ($previousPath): void {
                        Storage::disk('local')->delete($previousPath);
                    });
                }

                return $lockedStudent;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storagePath);
            throw $exception;
        }

        return response()->json([
            'data' => [
                'has_photo' => true,
                'photo_updated_at' => $updatedStudent->photo_updated_at?->toIso8601String(),
            ],
            'message' => 'Student photo updated.',
        ]);
    }

    /** @return array<int|string, mixed> */
    private function idCardRelations(): array
    {
        return [
            'student.enrollments' => fn ($query) => $query
                ->where('status', 'active')
                ->with([
                    'academicYear:id,name',
                    'schoolClass:id,grade_level_id,name',
                    'schoolClass.gradeLevel:id,name',
                    'section:id,name',
                ])
                ->orderByDesc('academic_year_id'),
            'school:id,name',
            'issuer:id,name',
        ];
    }

    /**
     * @param  array{issued_on: string, expires_on: string|null}  $validated
     */
    private function createIssuedIdCard(Student $student, User $user, array $validated): StudentIdCard
    {
        $schoolId = (int) $student->school_id;
        $student->idCards()
            ->where('school_id', $schoolId)
            ->where('status', 'active')
            ->update(['status' => 'revoked', 'updated_at' => now()]);

        do {
            $cardNumber = 'EMS-'.Str::upper(Str::random(16));
        } while (StudentIdCard::query()->where('card_number', $cardNumber)->exists());

        return $student->idCards()->create([
            'school_id' => $schoolId,
            'issued_by' => $user->id,
            'card_number' => $cardNumber,
            'issued_on' => $validated['issued_on'],
            'expires_on' => $validated['expires_on'] ?? null,
            'status' => 'active',
        ]);
    }

    private function isLinkedFamilyMember(User $user, Student $student): bool
    {
        if ($user->hasRole('student') && (int) $student->user_id === (int) $user->id) {
            return true;
        }

        return $user->hasRole('parent')
            && $user->parentProfile?->students()->whereKey($student->id)->exists() === true;
    }

    /** @return array<string, string> */
    private function allowedCategoriesForUser(User $user): array
    {
        if ($user->hasRole('record_officer') && $user->hasPermissionTo('students.documents.manage')) {
            return self::STUDENT_DOCUMENT_CATEGORIES + self::STAFF_ONLY_DOCUMENT_CATEGORIES;
        }

        return self::STUDENT_DOCUMENT_CATEGORIES;
    }

    /** @return list<array{code: string, label: string}> */
    private function eligibleCategoriesFor(Student $student, User $user): array
    {
        $isRecordOfficer = $user->hasRole('record_officer') && $user->hasPermissionTo('students.documents.manage');
        $blockedCategories = $student->documents()
            ->where('school_id', $student->school_id)
            ->whereIn('status', ['pending', 'verified'])
            ->pluck('document_type')
            ->all();

        $categories = [];
        foreach ($this->allowedCategoriesForUser($user) as $code => $label) {
            if (($code !== 'other' || ! $isRecordOfficer) && in_array($code, $blockedCategories, true)) {
                continue;
            }
            $categories[] = ['code' => $code, 'label' => $label];
        }

        return $categories;
    }

    private function hasBlockingDocument(Student $student, string $category): bool
    {
        return $student->documents()
            ->where('school_id', $student->school_id)
            ->where('document_type', $category)
            ->whereIn('status', ['pending', 'verified'])
            ->exists();
    }

    private function safeOriginalName(string $filename): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'student-document';

        return mb_substr($name, 0, 255);
    }
}
