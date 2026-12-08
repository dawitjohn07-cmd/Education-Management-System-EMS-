<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessments\CreateAssessmentRequest;
use App\Http\Requests\Assessments\UpdateAssessmentRequest;
use App\Http\Resources\Assessments\AssessmentResource;
use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Assessments\AssessmentWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AssessmentController extends Controller
{
    public const ATTACHMENT_MAX_KB = 10240;

    public const ATTACHMENT_ALLOWED_MIMES = 'pdf,doc,docx,txt,jpg,jpeg,png';

    public function index(Request $request, AssessmentWorkflowService $workflow): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewAny', Assessment::class);

        $filters = $request->validate([
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'term_id' => ['sometimes', 'integer', 'exists:terms,id'],
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'subject_id' => ['sometimes', 'integer', 'exists:subjects,id'],
            'teacher_id' => ['sometimes', 'integer', 'exists:teachers,id'],
            'status' => ['sometimes', 'in:draft,open,closed'],
            'result_status' => ['sometimes', 'in:draft,submitted,rejected,approved,published'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $assessments = Assessment::query()
            ->visibleTo($user)
            ->with(['academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher'])
            ->with('resultBatch')
            ->when(isset($filters['academic_year_id']), fn (Builder $query) => $query
                ->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['term_id']), fn (Builder $query) => $query
                ->where('term_id', $filters['term_id']))
            ->when(isset($filters['section_id']), fn (Builder $query) => $query
                ->where('section_id', $filters['section_id']))
            ->when(isset($filters['subject_id']), fn (Builder $query) => $query
                ->where('subject_id', $filters['subject_id']))
            ->when(isset($filters['teacher_id']), fn (Builder $query) => $query
                ->where('teacher_id', $filters['teacher_id']))
            ->when(isset($filters['status']), fn (Builder $query) => $query
                ->where('status', $filters['status']))
            ->when(isset($filters['result_status']), fn (Builder $query) => $query
                ->whereHas('resultBatch', fn (Builder $batchQuery) => $batchQuery
                    ->where('status', $filters['result_status'])))
            ->latest('assessment_date')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        $workflow->attachProgress($assessments->getCollection());

        return AssessmentResource::collection($assessments);
    }

    public function store(CreateAssessmentRequest $request, AssessmentWorkflowService $workflow): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $teacher = $user->teacherProfile;
        abort_unless($teacher !== null, 403);

        $uploadedFile = $request->file('attachment');
        $newStoragePath = null;

        try {
            $assessment = DB::transaction(function () use ($validated, $user, $teacher, $workflow, $uploadedFile, &$newStoragePath): Assessment {
                $section = Section::query()
                    ->with(['schoolClass.gradeLevel', 'schoolClass.academicYear'])
                    ->findOrFail($validated['section_id']);
                $schoolClass = $section->schoolClass;
                $assessment = Assessment::query()->create([
                    'school_id' => $schoolClass->gradeLevel->school_id,
                    'academic_year_id' => $schoolClass->academic_year_id,
                    'term_id' => $validated['term_id'] ?? null,
                    'school_class_id' => $schoolClass->id,
                    'section_id' => $section->id,
                    'subject_id' => $validated['subject_id'],
                    'teacher_id' => $teacher->id,
                    'created_by' => $user->id,
                    'title' => $validated['title'],
                    'type' => $validated['type'],
                    'description' => $validated['description'] ?? null,
                    'instructions' => $validated['instructions'] ?? null,
                    'maximum_marks' => $validated['maximum_marks'],
                    'assessment_date' => $validated['assessment_date'] ?? null,
                    'submission_deadline' => $validated['submission_deadline'] ?? null,
                    'status' => 'draft',
                ]);

                if ($uploadedFile instanceof UploadedFile) {
                    $storedPath = $uploadedFile->store(
                        'assessments/'.$assessment->school_id.'/'.$assessment->id,
                        'local',
                    );
                    abort_unless(is_string($storedPath) && $storedPath !== '', 500, 'The assessment file could not be stored.');
                    $newStoragePath = $storedPath;

                    $assessment->forceFill([
                        'attachment_original_name' => $this->safeOriginalName($uploadedFile->getClientOriginalName(), 'assessment-file'),
                        'attachment_storage_path' => $storedPath,
                        'attachment_mime_type' => $uploadedFile->getMimeType() ?? 'application/octet-stream',
                        'attachment_size_bytes' => (int) $uploadedFile->getSize(),
                    ])->save();
                }

                $workflow->recordEvent(
                    $assessment,
                    null,
                    $user,
                    'assessment_created',
                    null,
                    'draft',
                    null,
                    $assessment->attachment_original_name !== null
                        ? ['attachment_original_name' => $assessment->attachment_original_name]
                        : [],
                );

                return $assessment;
            });
        } catch (Throwable $exception) {
            if (is_string($newStoragePath) && $newStoragePath !== '') {
                Storage::disk('local')->delete($newStoragePath);
            }
            throw $exception;
        }

        return (new AssessmentResource($this->loadDetails($assessment, $workflow)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Assessment $assessment, AssessmentWorkflowService $workflow): AssessmentResource
    {
        Gate::authorize('view', $assessment);

        return new AssessmentResource($this->loadDetails($assessment, $workflow));
    }

    public function update(
        UpdateAssessmentRequest $request,
        Assessment $assessment,
        AssessmentWorkflowService $workflow,
    ): AssessmentResource {
        $validated = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $uploadedFile = $request->file('attachment');
        $removeAttachment = $request->boolean('remove_attachment');
        $attributes = Arr::except($validated, ['attachment', 'remove_attachment']);
        $newStoragePath = null;
        $previousStoragePath = null;

        try {
            $assessment = DB::transaction(function () use (
                $assessment,
                $attributes,
                $user,
                $workflow,
                $uploadedFile,
                $removeAttachment,
                &$newStoragePath,
                &$previousStoragePath,
            ): Assessment {
                $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('update', $lockedAssessment);
                $auditKeys = array_keys($attributes);
                $previous = $lockedAssessment->only($auditKeys);

                $attachmentAttributes = [];
                if ($uploadedFile instanceof UploadedFile) {
                    $storedPath = $uploadedFile->store(
                        'assessments/'.$lockedAssessment->school_id.'/'.$lockedAssessment->id,
                        'local',
                    );
                    abort_unless(is_string($storedPath) && $storedPath !== '', 500, 'The assessment file could not be stored.');
                    $newStoragePath = $storedPath;
                    $previousStoragePath = $lockedAssessment->attachment_storage_path;
                    $attachmentAttributes = [
                        'attachment_original_name' => $this->safeOriginalName($uploadedFile->getClientOriginalName(), 'assessment-file'),
                        'attachment_storage_path' => $storedPath,
                        'attachment_mime_type' => $uploadedFile->getMimeType() ?? 'application/octet-stream',
                        'attachment_size_bytes' => (int) $uploadedFile->getSize(),
                    ];
                    $previous['attachment_original_name'] = $lockedAssessment->attachment_original_name;
                    $auditKeys[] = 'attachment_original_name';
                } elseif ($removeAttachment && $lockedAssessment->attachment_storage_path !== null) {
                    $previousStoragePath = $lockedAssessment->attachment_storage_path;
                    $attachmentAttributes = [
                        'attachment_original_name' => null,
                        'attachment_storage_path' => null,
                        'attachment_mime_type' => null,
                        'attachment_size_bytes' => null,
                    ];
                    $previous['attachment_original_name'] = $lockedAssessment->attachment_original_name;
                    $auditKeys[] = 'attachment_original_name';
                }

                $lockedAssessment->fill([...$attributes, ...$attachmentAttributes])->save();

                $workflow->recordEvent(
                    $lockedAssessment,
                    $lockedAssessment->resultBatch,
                    $user,
                    'assessment_updated',
                    'draft',
                    'draft',
                    null,
                    ['previous' => $previous, 'new' => $lockedAssessment->only(array_values(array_unique($auditKeys)))],
                );

                return $lockedAssessment;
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

        return new AssessmentResource($this->loadDetails($assessment, $workflow));
    }

    public function destroy(Assessment $assessment, AssessmentWorkflowService $workflow): JsonResponse
    {
        Gate::authorize('delete', $assessment);
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        $attachmentPath = null;

        DB::transaction(function () use ($assessment, $user, $workflow, &$attachmentPath): void {
            $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('delete', $lockedAssessment);
            $attachmentPath = $lockedAssessment->attachment_storage_path;
            $workflow->recordEvent($lockedAssessment, null, $user, 'assessment_archived', 'draft', 'deleted');
            $lockedAssessment->delete();
        });

        if (is_string($attachmentPath) && $attachmentPath !== '') {
            Storage::disk('local')->delete($attachmentPath);
        }

        return response()->json(['message' => 'Draft assessment archived.']);
    }

    public function activate(Assessment $assessment, AssessmentWorkflowService $workflow): AssessmentResource
    {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        $assessment = DB::transaction(function () use ($assessment, $user, $workflow): Assessment {
            $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('activate', $lockedAssessment);
            $lockedAssessment->forceFill(['status' => 'open'])->save();
            $workflow->recordEvent($lockedAssessment, null, $user, 'assessment_activated', 'draft', 'open');

            return $lockedAssessment;
        });

        return new AssessmentResource($this->loadDetails($assessment, $workflow));
    }

    public function close(Assessment $assessment, AssessmentWorkflowService $workflow): AssessmentResource
    {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        $assessment = DB::transaction(function () use ($assessment, $user, $workflow): Assessment {
            $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('close', $lockedAssessment);
            $lockedAssessment->forceFill(['status' => 'closed'])->save();
            $workflow->recordEvent($lockedAssessment, $lockedAssessment->resultBatch, $user, 'assessment_closed', 'open', 'closed');

            return $lockedAssessment;
        });

        return new AssessmentResource($this->loadDetails($assessment, $workflow));
    }

    public function downloadAttachment(Request $request, Assessment $assessment): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            $this->canDownloadAttachment($user, $assessment),
            403,
            'You are not authorized to access this assessment attachment.',
        );

        abort_unless(
            is_string($assessment->attachment_storage_path)
            && $assessment->attachment_storage_path !== ''
            && Storage::disk('local')->exists($assessment->attachment_storage_path),
            404,
            'Assessment attachment not found.',
        );

        return Storage::disk('local')->download(
            $assessment->attachment_storage_path,
            $assessment->attachment_original_name ?: 'assessment-file',
            [
                'Content-Type' => $assessment->attachment_mime_type ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    private function canDownloadAttachment(User $user, Assessment $assessment): bool
    {
        if (Gate::forUser($user)->allows('view', $assessment)) {
            return true;
        }

        if ($assessment->status === 'draft') {
            return false;
        }

        $assessment->loadMissing('resultBatch');
        $isPublished = $assessment->resultBatch?->status === 'published';

        if ($user->hasRole('student') && $user->studentProfile !== null) {
            return $this->studentCanAccessAttachment((int) $user->studentProfile->id, $assessment, $isPublished);
        }

        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $linkedStudentIds = $user->parentProfile->students()
                ->whereNull('students.deleted_at')
                ->pluck('students.id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            if ($linkedStudentIds === []) {
                return false;
            }

            return $this->studentsCanAccessAttachment($linkedStudentIds, $assessment, $isPublished);
        }

        return false;
    }

    private function studentCanAccessAttachment(int $studentId, Assessment $assessment, bool $isPublished): bool
    {
        return $this->studentsCanAccessAttachment([$studentId], $assessment, $isPublished);
    }

    /** @param list<int> $studentIds */
    private function studentsCanAccessAttachment(array $studentIds, Assessment $assessment, bool $isPublished): bool
    {
        $hasActiveEnrollment = StudentEnrollment::query()
            ->whereIn('student_id', $studentIds)
            ->where('academic_year_id', $assessment->academic_year_id)
            ->where('school_class_id', $assessment->school_class_id)
            ->where('section_id', $assessment->section_id)
            ->where('status', 'active')
            ->whereHas('student', fn (Builder $query) => $query
                ->where('school_id', $assessment->school_id)
                ->whereNull('deleted_at'))
            ->exists();

        if ($hasActiveEnrollment) {
            return true;
        }

        if (! $isPublished) {
            return false;
        }

        return AssessmentMark::query()
            ->where('assessment_id', $assessment->id)
            ->whereHas('studentEnrollment', function (Builder $query) use ($studentIds, $assessment): void {
                $query->whereIn('student_id', $studentIds)
                    ->where('academic_year_id', $assessment->academic_year_id)
                    ->where('school_class_id', $assessment->school_class_id)
                    ->where('section_id', $assessment->section_id)
                    ->whereHas('student', fn (Builder $studentQuery) => $studentQuery->whereNull('deleted_at'));
            })
            ->exists();
    }

    private function safeOriginalName(?string $name, string $fallback): string
    {
        $clean = trim(basename(str_replace('\\', '/', (string) $name)));
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean) ?? '';

        return $clean !== '' ? mb_substr($clean, 0, 255) : $fallback;
    }

    private function loadDetails(Assessment $assessment, AssessmentWorkflowService $workflow): Assessment
    {
        $assessment->load([
            'academicYear',
            'term',
            'schoolClass.gradeLevel',
            'section',
            'subject',
            'teacher',
            'resultBatch',
            'marks.studentEnrollment.student',
            'marks.changes.changedBy',
            'marks.corrections',
            'workflowEvents.actor',
        ]);

        $workflow->attachProgress($assessment);

        return $assessment;
    }
}
