<?php

namespace App\Http\Controllers\Api\Assignments;

use App\Http\Controllers\Controller;
use App\Http\Resources\Assignments\AssignmentResource;
use App\Http\Resources\Assignments\AssignmentSubmissionResource;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\StudentEnrollment;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Notifications\EmsMessageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AssignmentController extends Controller
{
    public const ATTACHMENT_MAX_KB = 10240;

    public const ATTACHMENT_ALLOWED_MIMES = 'pdf,doc,docx,txt,jpg,jpeg,png';

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');

        $filters = $request->validate([
            'school_id' => ['sometimes', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'student_id' => ['sometimes', 'integer', 'exists:students,id'],
            'search' => ['sometimes', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $parentLinkedStudentIds = null;
        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $allLinkedIds = $user->parentProfile->students()
                ->whereNull('students.deleted_at')
                ->pluck('students.id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if (isset($filters['student_id'])) {
                $requestedStudentId = (int) $filters['student_id'];
                abort_unless(
                    in_array($requestedStudentId, $allLinkedIds, true),
                    403,
                    'You can only view assignments for your linked children.',
                );
                $parentLinkedStudentIds = [$requestedStudentId];
            } else {
                $parentLinkedStudentIds = $allLinkedIds;
            }
        } elseif (isset($filters['student_id'])) {
            abort(403, 'Student filtering is only available to parents for their linked children.');
        }

        $query = $this->visibleTo($user, $parentLinkedStudentIds)
            ->when(isset($filters['school_id']), fn (Builder $query) => $query->where('school_id', $filters['school_id']))
            ->when(isset($filters['academic_year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']))
            ->when(isset($filters['search']), fn (Builder $query) => $query->where('title', 'ilike', '%'.$filters['search'].'%'))
            ->with($this->resourceRelations());

        $parentActiveEnrollments = collect();
        if ($user->hasRole('student') && $user->studentProfile !== null) {
            $enrollmentIds = $user->studentProfile->enrollments()->where('status', 'active')->select('id');
            $query->with(['submissions' => fn ($submissions) => $submissions->whereIn('student_enrollment_id', $enrollmentIds)->with(['studentEnrollment.student', 'assignment:id,due_at'])]);
        } elseif ($user->hasRole('parent') && $user->parentProfile !== null) {
            $parentActiveEnrollments = StudentEnrollment::query()
                ->whereIn('student_id', $parentLinkedStudentIds ?? [])
                ->where('status', 'active')
                ->whereHas('student', fn (Builder $studentQuery) => $studentQuery->whereNull('deleted_at'))
                ->with('student')
                ->get();
            $enrollmentIds = $parentActiveEnrollments->pluck('id');
            $query->with(['submissions' => fn ($submissions) => $submissions->whereIn('student_enrollment_id', $enrollmentIds)->with(['studentEnrollment.student', 'assignment:id,due_at'])]);
        } else {
            $query->with(['submissions' => fn ($submissions) => $this->applySubmissionAssignmentScope($submissions)
                ->with(['studentEnrollment.student', 'assignment:id,due_at'])
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')]);
        }

        $assignments = $query->orderByDesc('due_at')->paginate($filters['per_page'] ?? 25);

        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $assignments->getCollection()->each(function (Assignment $assignment) use ($parentActiveEnrollments): void {
                $children = $this->matchingLinkedChildren($assignment, $parentActiveEnrollments);
                $assignment->setAttribute('linked_children', $children);
            });
        }

        return AssignmentResource::collection($assignments);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->assertCanManageAssignments($user);

        $data = $this->validateAssignment($request);
        $this->assertTeacherAssignment($user, $data);
        $classSubject = ClassSubject::query()->with(['section.schoolClass.gradeLevel', 'subject'])->findOrFail($data['class_subject_id']);
        $this->assertAcademicContextMatches($data, (int) $classSubject->section->schoolClass->academic_year_id);

        $uploadedFile = $request->file('attachment');
        $newStoragePath = null;

        try {
            $assignment = DB::transaction(function () use ($data, $classSubject, $user, $uploadedFile, &$newStoragePath): Assignment {
                $assignment = Assignment::query()->create([
                    'academic_year_id' => $data['academic_year_id'],
                    'term_id' => $data['term_id'] ?? null,
                    'class_subject_id' => $data['class_subject_id'],
                    'teacher_assignment_id' => $data['teacher_assignment_id'],
                    'title' => $data['title'],
                    'instructions' => $data['instructions'],
                    'due_at' => $data['due_at'],
                    'maximum_score' => $data['maximum_score'] ?? null,
                    'school_id' => $classSubject->subject->school_id,
                    'section_id' => $classSubject->section_id,
                    'created_by' => $user->id,
                    'status' => 'draft',
                ]);

                if ($uploadedFile instanceof UploadedFile) {
                    $storedPath = $uploadedFile->store(
                        'assignments/'.$assignment->school_id.'/'.$assignment->id,
                        'local',
                    );
                    abort_unless(is_string($storedPath) && $storedPath !== '', 500, 'The assignment file could not be stored.');
                    $newStoragePath = $storedPath;

                    $assignment->forceFill([
                        'attachment_original_name' => $this->safeOriginalName($uploadedFile->getClientOriginalName(), 'assignment-file'),
                        'attachment_storage_path' => $storedPath,
                        'attachment_mime_type' => $uploadedFile->getMimeType() ?? 'application/octet-stream',
                        'attachment_size_bytes' => (int) $uploadedFile->getSize(),
                    ])->save();
                }

                return $assignment;
            });
        } catch (Throwable $exception) {
            if (is_string($newStoragePath) && $newStoragePath !== '') {
                Storage::disk('local')->delete($newStoragePath);
            }
            throw $exception;
        }

        return (new AssignmentResource($assignment->fresh()->load($this->resourceRelations())))->response()->setStatusCode(201);
    }

    public function update(Request $request, Assignment $assignment): AssignmentResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->assertCanManageAssignments($user);
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless($assignment->status === 'draft' && ! $assignment->submissions()->exists(), 409);

        $data = $this->validateAssignment($request, allowRemoval: true);
        $this->assertTeacherAssignment($user, $data);
        $classSubject = ClassSubject::query()->with(['section.schoolClass.gradeLevel', 'subject'])->findOrFail($data['class_subject_id']);
        $this->assertAcademicContextMatches($data, (int) $classSubject->section->schoolClass->academic_year_id);

        $uploadedFile = $request->file('attachment');
        $removeAttachment = (bool) ($data['remove_attachment'] ?? false);
        $newStoragePath = null;
        $previousStoragePath = null;

        try {
            DB::transaction(function () use ($assignment, $data, $classSubject, $uploadedFile, $removeAttachment, &$newStoragePath, &$previousStoragePath): void {
                $attachmentAttributes = [];
                if ($uploadedFile instanceof UploadedFile) {
                    $storedPath = $uploadedFile->store(
                        'assignments/'.$classSubject->subject->school_id.'/'.$assignment->id,
                        'local',
                    );
                    abort_unless(is_string($storedPath) && $storedPath !== '', 500, 'The assignment file could not be stored.');
                    $newStoragePath = $storedPath;
                    $previousStoragePath = $assignment->attachment_storage_path;
                    $attachmentAttributes = [
                        'attachment_original_name' => $this->safeOriginalName($uploadedFile->getClientOriginalName(), 'assignment-file'),
                        'attachment_storage_path' => $storedPath,
                        'attachment_mime_type' => $uploadedFile->getMimeType() ?? 'application/octet-stream',
                        'attachment_size_bytes' => (int) $uploadedFile->getSize(),
                    ];
                } elseif ($removeAttachment && $assignment->attachment_storage_path !== null) {
                    $previousStoragePath = $assignment->attachment_storage_path;
                    $attachmentAttributes = [
                        'attachment_original_name' => null,
                        'attachment_storage_path' => null,
                        'attachment_mime_type' => null,
                        'attachment_size_bytes' => null,
                    ];
                }

                $assignment->fill([
                    'academic_year_id' => $data['academic_year_id'],
                    'term_id' => $data['term_id'] ?? null,
                    'class_subject_id' => $data['class_subject_id'],
                    'teacher_assignment_id' => $data['teacher_assignment_id'],
                    'title' => $data['title'],
                    'instructions' => $data['instructions'],
                    'due_at' => $data['due_at'],
                    'maximum_score' => $data['maximum_score'] ?? null,
                    'school_id' => $classSubject->subject->school_id,
                    'section_id' => $classSubject->section_id,
                    ...$attachmentAttributes,
                ])->save();
            });
        } catch (Throwable $exception) {
            if (is_string($newStoragePath) && $newStoragePath !== '') {
                Storage::disk('local')->delete($newStoragePath);
            }
            throw $exception;
        }

        if (is_string($previousStoragePath) && $previousStoragePath !== '' && $previousStoragePath !== $newStoragePath) {
            Storage::disk('local')->delete($previousStoragePath);
        }

        return new AssignmentResource($assignment->fresh()->load($this->resourceRelations()));
    }

    public function destroy(Request $request, Assignment $assignment): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->assertCanManageAssignments($user);
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless($assignment->status === 'draft' && ! $assignment->submissions()->exists(), 409);

        $attachmentPath = $assignment->attachment_storage_path;
        $assignment->delete();

        if (is_string($attachmentPath) && $attachmentPath !== '') {
            Storage::disk('local')->delete($attachmentPath);
        }

        return response()->json(['message' => 'Draft assignment deleted.']);
    }

    public function publish(Request $request, Assignment $assignment): AssignmentResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->assertCanManageAssignments($user);
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless($assignment->status === 'draft', 409);
        $assignment->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $studentIds = DB::table('student_enrollments')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.section_id', $assignment->section_id)
            ->where('student_enrollments.academic_year_id', $assignment->academic_year_id)
            ->where('student_enrollments.status', 'active')
            ->where('students.school_id', $assignment->school_id)
            ->whereNull('students.deleted_at')
            ->pluck('students.id');
        $userIds = DB::table('students')->whereIn('id', $studentIds)->whereNotNull('user_id')->pluck('user_id')
            ->merge(DB::table('parent_student')->whereIn('student_id', $studentIds)->join('parents', 'parents.id', '=', 'parent_student.parent_id')->pluck('parents.user_id'))
            ->unique();
        Notification::send(User::query()->whereIn('id', $userIds)->get(), new EmsMessageNotification(
            'assignment_published',
            $assignment->title,
            'A new assignment is available. It is due '.$assignment->due_at->toDateTimeString().'.',
            (int) $assignment->id,
        ));

        return new AssignmentResource($assignment->fresh()->load($this->resourceRelations()));
    }

    public function downloadAssignmentAttachment(Request $request, Assignment $assignment): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');

        abort_unless(
            $this->canDownloadAssignmentAttachment($user, $assignment),
            403,
            'You are not authorized to access this assignment attachment.',
        );

        abort_unless(
            is_string($assignment->attachment_storage_path)
            && $assignment->attachment_storage_path !== ''
            && Storage::disk('local')->exists($assignment->attachment_storage_path),
            404,
            'Assignment attachment not found.',
        );

        return Storage::disk('local')->download(
            $assignment->attachment_storage_path,
            $assignment->attachment_original_name ?: 'assignment-file',
            [
                'Content-Type' => $assignment->attachment_mime_type ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function submit(Request $request, Assignment $assignment): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasRole('student') && $user->studentProfile !== null, 403);
        $validated = $request->validate([
            'answer' => ['nullable', 'string', 'max:50000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'mimes:'.self::ATTACHMENT_ALLOWED_MIMES, 'max:'.self::ATTACHMENT_MAX_KB, 'required_without:answer'],
        ], [
            'answer.required_without' => 'Enter a text answer or attach a file before submitting.',
            'attachment.required_without' => 'Enter a text answer or attach a file before submitting.',
            'attachment.mimes' => 'The attachment must be a PDF, DOC, DOCX, TXT, JPG, or PNG file.',
            'attachment.max' => 'The attachment must not be larger than 10 MB.',
        ]);

        $answerText = isset($validated['answer']) ? trim((string) $validated['answer']) : null;
        if ($answerText === '') {
            $answerText = null;
        }
        $uploadedFile = $request->file('attachment');
        if ($answerText === null && ! ($uploadedFile instanceof UploadedFile)) {
            throw ValidationException::withMessages([
                'answer' => ['Enter a text answer or attach a file before submitting.'],
            ]);
        }

        $newStoragePath = null;
        $previousStoragePath = null;

        try {
            $submission = DB::transaction(function () use ($assignment, $user, $answerText, $uploadedFile, &$newStoragePath, &$previousStoragePath): AssignmentSubmission {
                $lockedAssignment = Assignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
                abort_unless($lockedAssignment->status === 'published', 404);
                $lockedAssignment->loadMissing('section');
                $enrollment = StudentEnrollment::query()
                    ->where('student_id', $user->studentProfile->id)
                    ->where('academic_year_id', $lockedAssignment->academic_year_id)
                    ->where('school_class_id', $lockedAssignment->section->school_class_id)
                    ->where('section_id', $lockedAssignment->section_id)
                    ->where('status', 'active')
                    ->whereHas('student', fn (Builder $query) => $query->where('school_id', $lockedAssignment->school_id))
                    ->firstOrFail();
                $submission = AssignmentSubmission::query()
                    ->where('assignment_id', $lockedAssignment->id)
                    ->where('student_enrollment_id', $enrollment->id)
                    ->lockForUpdate()->first();
                abort_if($submission?->status === 'graded', 409, 'A graded submission cannot be replaced.');
                abort_if($submission !== null && $lockedAssignment->due_at->isPast(), 409, 'A submitted answer cannot be edited after the deadline.');
                $isLate = $lockedAssignment->due_at->isPast();

                if ($submission === null) {
                    $submission = new AssignmentSubmission([
                        'assignment_id' => $lockedAssignment->id,
                        'student_enrollment_id' => $enrollment->id,
                    ]);
                }

                $attachmentAttributes = [];
                if ($uploadedFile instanceof UploadedFile) {
                    $storedPath = $uploadedFile->store(
                        'assignment-submissions/'.$lockedAssignment->school_id.'/'.$lockedAssignment->id.'/'.$enrollment->id,
                        'local',
                    );
                    abort_unless(is_string($storedPath) && $storedPath !== '', 500, 'The attachment could not be stored.');
                    $newStoragePath = $storedPath;
                    $previousStoragePath = $submission->attachment_storage_path;
                    $attachmentAttributes = [
                        'attachment_original_name' => $this->safeOriginalName($uploadedFile->getClientOriginalName(), 'assignment-submission'),
                        'attachment_storage_path' => $storedPath,
                        'attachment_mime_type' => $uploadedFile->getMimeType() ?? 'application/octet-stream',
                        'attachment_size_bytes' => (int) $uploadedFile->getSize(),
                    ];
                }

                $submission->fill([
                    'answer' => $answerText,
                    ...$attachmentAttributes,
                    'status' => $isLate ? 'late' : 'submitted',
                    'submitted_at' => now(),
                    'score' => null,
                    'feedback' => null,
                    'graded_by' => null,
                    'graded_at' => null,
                ])->save();

                return $submission;
            });
        } catch (Throwable $exception) {
            if (is_string($newStoragePath) && $newStoragePath !== '') {
                Storage::disk('local')->delete($newStoragePath);
            }
            throw $exception;
        }

        if (is_string($previousStoragePath) && $previousStoragePath !== '' && $previousStoragePath !== $newStoragePath) {
            Storage::disk('local')->delete($previousStoragePath);
        }

        $teacherUser = $assignment->teacherAssignment()->with('teacher.user')->first()?->teacher?->user;
        if ($teacherUser !== null) {
            $teacherUser->notify(new EmsMessageNotification(
                'assignment_submitted',
                $assignment->title,
                'A student submitted an assignment response.',
                (int) $assignment->id,
            ));
        }

        return (new AssignmentSubmissionResource($submission->load(['studentEnrollment.student', 'assignment:id,due_at'])))
            ->response()
            ->setStatusCode(201);
    }

    public function downloadAttachment(Request $request, Assignment $assignment, AssignmentSubmission $submission): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        abort_unless((int) $submission->assignment_id === (int) $assignment->id, 404);
        $assignment->loadMissing('section');
        $submission->loadMissing('studentEnrollment.student');

        abort_unless(
            $this->canDownloadSubmissionAttachment($user, $assignment, $submission),
            403,
            'You are not authorized to access this submission attachment.',
        );

        abort_unless(
            is_string($submission->attachment_storage_path)
            && $submission->attachment_storage_path !== ''
            && Storage::disk('local')->exists($submission->attachment_storage_path),
            404,
            'Submission attachment not found.',
        );

        $mimeType = $submission->attachment_mime_type ?: 'application/octet-stream';
        $headers = [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ];
        $safeInlineMimes = ['application/pdf', 'text/plain', 'image/jpeg', 'image/png'];

        if ($request->query('disposition') === 'inline' && in_array($mimeType, $safeInlineMimes, true)) {
            return Storage::disk('local')->response(
                $submission->attachment_storage_path,
                $submission->attachment_original_name ?: 'assignment-submission',
                $headers,
            );
        }

        return Storage::disk('local')->download(
            $submission->attachment_storage_path,
            $submission->attachment_original_name ?: 'assignment-submission',
            $headers,
        );
    }

    public function submissions(Request $request, Assignment $assignment): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->assertCanManageAssignments($user);
        $this->authorizeTeacherOwner($user, $assignment);
        $assignment->loadMissing('section');

        $submissions = $this->applySubmissionAssignmentScope($assignment->submissions()->getQuery(), $assignment)
            ->with(['studentEnrollment.student', 'assignment:id,due_at'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(50);

        return AssignmentSubmissionResource::collection($submissions);
    }

    public function grade(Request $request, Assignment $assignment, AssignmentSubmission $submission): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->assertCanManageAssignments($user);
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless((int) $submission->assignment_id === (int) $assignment->id, 404);
        $assignment->loadMissing('section');
        $enrollment = $submission->studentEnrollment()->with(['student.user', 'student.parents.user'])->first();
        abort_unless($this->enrollmentMatchesAssignmentScope($assignment, $enrollment), 404);
        $student = $enrollment->student;

        $scoreRules = ['nullable', 'numeric', 'min:0'];
        if ($assignment->maximum_score !== null) {
            $scoreRules[] = 'max:'.$assignment->maximum_score;
        }
        $validated = $request->validate([
            'score' => $scoreRules,
            'feedback' => ['nullable', 'string', 'max:10000'],
        ]);
        $feedback = isset($validated['feedback']) ? trim((string) $validated['feedback']) : null;
        if ($feedback === '') {
            $feedback = null;
        }
        $hasScore = array_key_exists('score', $validated) && $validated['score'] !== null;
        if (! $hasScore && $feedback === null) {
            throw ValidationException::withMessages([
                'score' => ['Enter a score or feedback before saving the grade.'],
            ]);
        }

        $submission->forceFill([
            'score' => $hasScore ? $validated['score'] : null,
            'feedback' => $feedback,
            'status' => 'graded',
            'graded_by' => $user->id,
            'graded_at' => now(),
        ])->save();

        $recipients = collect([$student->user])->filter();
        $recipients = $recipients->merge($student->parents->pluck('user')->filter())->unique('id');
        Notification::send($recipients, new EmsMessageNotification(
            'assignment_graded',
            $assignment->title,
            'Your assignment has been graded.'.($submission->feedback ? ' '.$submission->feedback : ''),
            (int) $assignment->id,
        ));

        return (new AssignmentSubmissionResource($submission->fresh()->load(['studentEnrollment.student', 'assignment:id,due_at'])))->response();
    }

    /** @param array<int, int>|null $parentStudentIds */
    private function visibleTo(User $user, ?array $parentStudentIds = null): Builder
    {
        $query = Assignment::query();

        if ($user->hasRole('teacher') && $user->hasPermissionTo('assignments.manage') && $user->teacherProfile !== null) {
            $teacher = $user->teacherProfile;
            if ($teacher->status !== 'active') {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereHas('teacherAssignment', fn (Builder $assignment) => $assignment->where('teacher_id', $teacher->id))
                ->whereIn('school_id', $user->schools()->wherePivot('status', 'active')->select('schools.id'));
        }

        if ($user->hasRole('director') && $user->hasPermissionTo('assignments.view_school')) {
            return $query->whereIn('school_id', $user->schools()->wherePivot('status', 'active')->select('schools.id'));
        }

        $studentIds = collect();
        if ($user->hasRole('student') && $user->studentProfile !== null) {
            $studentIds->push($user->studentProfile->id);
        } elseif ($user->hasRole('parent') && $user->parentProfile !== null) {
            $studentIds = $parentStudentIds !== null
                ? collect($parentStudentIds)
                : $user->parentProfile->students()->whereNull('students.deleted_at')->pluck('students.id');
        }
        if ($studentIds->isNotEmpty()) {
            $activeEnrollments = DB::table('student_enrollments')
                ->join('students', 'students.id', '=', 'student_enrollments.student_id')
                ->select('student_enrollments.id')
                ->whereColumn('student_enrollments.section_id', 'assignments.section_id')
                ->whereColumn('student_enrollments.academic_year_id', 'assignments.academic_year_id')
                ->whereColumn('students.school_id', 'assignments.school_id')
                ->whereNull('students.deleted_at')
                ->whereIn('student_enrollments.student_id', $studentIds)
                ->where('student_enrollments.status', 'active');

            return $query->where('status', 'published')->whereExists($activeEnrollments);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * @param  Collection<int, StudentEnrollment>  $enrollments
     * @return list<array{id: int, registration_number: string, name: string}>
     */
    private function matchingLinkedChildren(Assignment $assignment, Collection $enrollments): array
    {
        return $enrollments
            ->filter(fn (StudentEnrollment $enrollment): bool => (int) $enrollment->section_id === (int) $assignment->section_id
                && (int) $enrollment->academic_year_id === (int) $assignment->academic_year_id
                && $enrollment->student !== null
                && (int) $enrollment->student->school_id === (int) $assignment->school_id)
            ->unique('student_id')
            ->map(fn (StudentEnrollment $enrollment): array => [
                'id' => (int) $enrollment->student->id,
                'registration_number' => (string) $enrollment->student->registration_number,
                'name' => trim($enrollment->student->first_name.' '.$enrollment->student->last_name),
            ])
            ->values()
            ->all();
    }

    private function assertCanManageAssignments(User $user): void
    {
        abort_unless(
            $user->hasRole('teacher') && $user->hasPermissionTo('assignments.manage') && $user->teacherProfile !== null,
            403,
            'Only assigned teachers can manage assignments.',
        );
    }

    /** @return array<string, mixed> */
    private function validateAssignment(Request $request, bool $allowRemoval = false): array
    {
        $rules = [
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'class_subject_id' => ['required', 'integer', 'exists:class_subjects,id'],
            'teacher_assignment_id' => ['required', 'integer', 'exists:teacher_assignments,id'],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['required', 'string', 'max:20000'],
            'due_at' => ['required', 'date', 'after:now'],
            'maximum_score' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
            'attachment' => ['nullable', 'file', 'mimes:'.self::ATTACHMENT_ALLOWED_MIMES, 'max:'.self::ATTACHMENT_MAX_KB],
        ];
        if ($allowRemoval) {
            $rules['remove_attachment'] = ['sometimes', 'boolean'];
        }

        return $request->validate($rules, [
            'attachment.mimes' => 'The attachment must be a PDF, DOC, DOCX, TXT, JPG, or PNG file.',
            'attachment.max' => 'The attachment must not be larger than 10 MB.',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function assertAcademicContextMatches(array $data, int $classAcademicYearId): void
    {
        $matches = $classAcademicYearId === (int) $data['academic_year_id'];
        if ($matches && ! empty($data['term_id'])) {
            $matches = DB::table('terms')
                ->where('id', $data['term_id'])
                ->where('academic_year_id', $data['academic_year_id'])
                ->exists();
        }

        abort_unless($matches, 422, 'The selected term and academic year must match the assigned class.');
    }

    /** @param array<string, mixed> $data */
    private function assertTeacherAssignment(User $user, array $data): void
    {
        $teacher = $user->teacherProfile;
        $assignment = TeacherAssignment::query()->with('classSubject.section.schoolClass.gradeLevel', 'teacher')
            ->whereKey($data['teacher_assignment_id'])->firstOrFail();
        $classSubject = ClassSubject::query()->with(['subject', 'section.schoolClass.gradeLevel'])->whereKey($data['class_subject_id'])->firstOrFail();
        $year = AcademicYear::query()->whereKey($data['academic_year_id'])->firstOrFail();
        $termMatches = empty($data['term_id']) || DB::table('terms')
            ->where('id', $data['term_id'])->where('academic_year_id', $year->id)->exists();
        abort_unless($teacher !== null && $teacher->status === 'active'
            && $user->hasRole('teacher') && $user->hasPermissionTo('assignments.manage')
            && (int) $assignment->teacher_id === (int) $teacher->id
            && (int) $assignment->class_subject_id === (int) $classSubject->id
            && (int) $classSubject->section->schoolClass->academic_year_id === (int) $year->id
            && (int) $classSubject->section->schoolClass->gradeLevel->school_id === (int) $teacher->school_id
            && (int) $year->school_id === (int) $teacher->school_id
            && (int) $classSubject->subject->school_id === (int) $teacher->school_id
            && $termMatches
            && $user->schools()->where('schools.id', $teacher->school_id)->wherePivot('status', 'active')->exists(), 404);
    }

    private function authorizeTeacherOwner(User $user, Assignment $assignment): void
    {
        $this->assertTeacherAssignment($user, [
            'teacher_assignment_id' => $assignment->teacher_assignment_id,
            'class_subject_id' => $assignment->class_subject_id,
            'academic_year_id' => $assignment->academic_year_id,
            'term_id' => $assignment->term_id,
        ]);

        $assignment->loadMissing('classSubject.section.schoolClass.gradeLevel', 'classSubject.subject');
        $classSubject = $assignment->classSubject;
        $teacher = $user->teacherProfile;
        abort_unless(
            $teacher !== null
            && $classSubject !== null
            && (int) $assignment->section_id === (int) $classSubject->section_id
            && (int) $assignment->school_id === (int) $classSubject->subject->school_id
            && (int) $assignment->school_id === (int) $teacher->school_id,
            404,
        );
    }

    private function canDownloadAssignmentAttachment(User $user, Assignment $assignment): bool
    {
        if ($this->isTeacherOwner($user, $assignment)) {
            return true;
        }

        if ($user->hasRole('director') && $user->hasPermissionTo('assignments.view_school')) {
            return $user->schools()
                ->where('schools.id', $assignment->school_id)
                ->wherePivot('status', 'active')
                ->exists();
        }

        if ($assignment->status !== 'published') {
            return false;
        }

        if ($user->hasRole('student') && $user->studentProfile !== null) {
            return StudentEnrollment::query()
                ->where('student_id', $user->studentProfile->id)
                ->where('section_id', $assignment->section_id)
                ->where('academic_year_id', $assignment->academic_year_id)
                ->where('status', 'active')
                ->whereHas('student', fn (Builder $query) => $query->where('school_id', $assignment->school_id)->whereNull('deleted_at'))
                ->exists();
        }

        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $linkedStudentIds = $user->parentProfile->students()
                ->where('students.school_id', $assignment->school_id)
                ->whereNull('students.deleted_at')
                ->pluck('students.id');

            if ($linkedStudentIds->isEmpty()) {
                return false;
            }

            return StudentEnrollment::query()
                ->whereIn('student_id', $linkedStudentIds)
                ->where('section_id', $assignment->section_id)
                ->where('academic_year_id', $assignment->academic_year_id)
                ->where('status', 'active')
                ->exists();
        }

        return false;
    }

    private function canDownloadSubmissionAttachment(User $user, Assignment $assignment, AssignmentSubmission $submission): bool
    {
        $assignment->loadMissing('section');
        $submission->loadMissing('studentEnrollment.student');

        if (! $this->enrollmentMatchesAssignmentScope($assignment, $submission->studentEnrollment)) {
            return false;
        }

        if ($this->isTeacherOwner($user, $assignment)) {
            return true;
        }

        if ($user->hasRole('director') && $user->hasPermissionTo('assignments.view_school')) {
            return $user->schools()
                ->where('schools.id', $assignment->school_id)
                ->wherePivot('status', 'active')
                ->exists();
        }

        if ($assignment->status !== 'published') {
            return false;
        }

        if ($user->hasRole('student') && $user->studentProfile !== null) {
            return (int) $submission->studentEnrollment->student_id === (int) $user->studentProfile->id;
        }

        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            return $user->parentProfile->students()
                ->where('students.id', $submission->studentEnrollment->student_id)
                ->where('students.school_id', $assignment->school_id)
                ->whereNull('students.deleted_at')
                ->exists();
        }

        return false;
    }

    private function isTeacherOwner(User $user, Assignment $assignment): bool
    {
        $teacher = $user->teacherProfile;
        if ($teacher === null || $teacher->status !== 'active' || ! $user->hasRole('teacher') || ! $user->hasPermissionTo('assignments.manage')) {
            return false;
        }

        $teacherAssignment = TeacherAssignment::query()
            ->with(['classSubject.section.schoolClass.gradeLevel', 'classSubject.subject'])
            ->whereKey($assignment->teacher_assignment_id)
            ->first();
        if ($teacherAssignment === null || $teacherAssignment->classSubject === null) {
            return false;
        }

        return (int) $teacherAssignment->teacher_id === (int) $teacher->id
            && (int) $teacherAssignment->class_subject_id === (int) $assignment->class_subject_id
            && (int) $assignment->section_id === (int) $teacherAssignment->classSubject->section_id
            && (int) $assignment->academic_year_id === (int) $teacherAssignment->classSubject->section->schoolClass->academic_year_id
            && (int) $teacherAssignment->classSubject->subject->school_id === (int) $teacher->school_id
            && (int) $teacherAssignment->classSubject->section->schoolClass->gradeLevel->school_id === (int) $teacher->school_id
            && (int) $assignment->school_id === (int) $teacher->school_id
            && $user->schools()->where('schools.id', $teacher->school_id)->wherePivot('status', 'active')->exists();
    }

    /**
     * @param  Builder<AssignmentSubmission>|Relation<AssignmentSubmission, Assignment, mixed>  $submissionsQuery
     * @return Builder<AssignmentSubmission>|Relation<AssignmentSubmission, Assignment, mixed>
     */
    private function applySubmissionAssignmentScope(Builder|Relation $submissionsQuery, ?Assignment $assignment = null): Builder|Relation
    {
        return $submissionsQuery->whereHas('studentEnrollment', function (Builder $enrollmentQuery) use ($assignment): void {
            $enrollmentQuery->where('status', 'active')
                ->whereHas('student', function (Builder $studentQuery) use ($assignment): void {
                    $studentQuery->whereNull('deleted_at');
                    if ($assignment !== null) {
                        $studentQuery->where('school_id', $assignment->school_id);
                    }
                });

            if ($assignment !== null) {
                $enrollmentQuery
                    ->where('section_id', $assignment->section_id)
                    ->where('academic_year_id', $assignment->academic_year_id)
                    ->where('school_class_id', $assignment->section->school_class_id);
            } else {
                $enrollmentQuery->whereExists(function ($subQuery): void {
                    $subQuery->selectRaw('1')
                        ->from('assignments')
                        ->join('sections', 'sections.id', '=', 'assignments.section_id')
                        ->join('students', 'students.id', '=', 'student_enrollments.student_id')
                        ->whereColumn('assignments.id', 'assignment_submissions.assignment_id')
                        ->whereColumn('assignments.section_id', 'student_enrollments.section_id')
                        ->whereColumn('assignments.academic_year_id', 'student_enrollments.academic_year_id')
                        ->whereColumn('sections.school_class_id', 'student_enrollments.school_class_id')
                        ->whereColumn('assignments.school_id', 'students.school_id');
                });
            }
        });
    }

    private function enrollmentMatchesAssignmentScope(Assignment $assignment, ?StudentEnrollment $enrollment): bool
    {
        if ($enrollment === null || $enrollment->status !== 'active') {
            return false;
        }

        $student = $enrollment->student;
        if ($student === null || $student->deleted_at !== null) {
            return false;
        }

        return (int) $enrollment->section_id === (int) $assignment->section_id
            && (int) $enrollment->academic_year_id === (int) $assignment->academic_year_id
            && (int) $enrollment->school_class_id === (int) $assignment->section->school_class_id
            && (int) $student->school_id === (int) $assignment->school_id;
    }

    private function safeOriginalName(string $filename, string $fallback = 'assignment-file'): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: $fallback;

        return mb_substr($name, 0, 255);
    }

    /** @return array<int, string> */
    private function resourceRelations(): array
    {
        return ['academicYear', 'term', 'section.schoolClass.gradeLevel', 'classSubject.subject', 'teacherAssignment.teacher'];
    }
}
