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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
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
            'search' => ['sometimes', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = $this->visibleTo($user)
            ->when(isset($filters['school_id']), fn (Builder $query) => $query->where('school_id', $filters['school_id']))
            ->when(isset($filters['academic_year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']))
            ->when(isset($filters['search']), fn (Builder $query) => $query->where('title', 'ilike', '%'.$filters['search'].'%'))
            ->with(['academicYear', 'term', 'section.schoolClass', 'classSubject.subject', 'teacherAssignment.teacher']);

        if ($user->hasRole('student') && $user->studentProfile !== null) {
            $enrollmentIds = $user->studentProfile->enrollments()->where('status', 'active')->select('id');
            $query->with(['submissions' => fn ($submissions) => $submissions->whereIn('student_enrollment_id', $enrollmentIds)->with('studentEnrollment.student')]);
        } elseif ($user->hasRole('parent') && $user->parentProfile !== null) {
            $enrollmentIds = StudentEnrollment::query()->whereIn('student_id', $user->parentProfile->students()->select('students.id'))
                ->where('status', 'active')->select('id');
            $query->with(['submissions' => fn ($submissions) => $submissions->whereIn('student_enrollment_id', $enrollmentIds)->with('studentEnrollment.student')]);
        } else {
            $query->with('submissions.studentEnrollment.student');
        }

        $assignments = $query->orderByDesc('due_at')->paginate($filters['per_page'] ?? 25);

        return AssignmentResource::collection($assignments);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $data = $this->validateAssignment($request);
        $this->assertTeacherAssignment($user, $data);
        $classSubject = ClassSubject::query()->with(['section.schoolClass.gradeLevel', 'subject'])->findOrFail($data['class_subject_id']);
        $this->assertAcademicContextMatches($data, (int) $classSubject->section->schoolClass->academic_year_id);
        $assignment = Assignment::query()->create([
            ...$data,
            'school_id' => $classSubject->subject->school_id,
            'section_id' => $classSubject->section_id,
            'created_by' => $user->id,
            'status' => 'draft',
        ]);

        return (new AssignmentResource($assignment->load($this->resourceRelations())))->response()->setStatusCode(201);
    }

    public function update(Request $request, Assignment $assignment): AssignmentResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless($assignment->status === 'draft' && ! $assignment->submissions()->exists(), 409);
        $data = $this->validateAssignment($request);
        $this->assertTeacherAssignment($user, $data);
        $classSubject = ClassSubject::query()->with(['section.schoolClass.gradeLevel', 'subject'])->findOrFail($data['class_subject_id']);
        $this->assertAcademicContextMatches($data, (int) $classSubject->section->schoolClass->academic_year_id);

        $assignment->fill([
            ...$data,
            'school_id' => $classSubject->subject->school_id,
            'section_id' => $classSubject->section_id,
        ])->save();

        return new AssignmentResource($assignment->fresh()->load($this->resourceRelations()));
    }

    public function destroy(Request $request, Assignment $assignment): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless($assignment->status === 'draft' && ! $assignment->submissions()->exists(), 409);
        $assignment->delete();

        return response()->json(['message' => 'Draft assignment deleted.']);
    }

    public function publish(Request $request, Assignment $assignment): AssignmentResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless($assignment->status === 'draft', 409);
        $assignment->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $studentIds = DB::table('student_enrollments')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.section_id', $assignment->section_id)
            ->where('student_enrollments.academic_year_id', $assignment->academic_year_id)
            ->where('student_enrollments.status', 'active')
            ->where('students.school_id', $assignment->school_id)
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
                        'attachment_original_name' => $this->safeOriginalName($uploadedFile->getClientOriginalName()),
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

        return (new AssignmentSubmissionResource($submission->load('studentEnrollment.student')))
            ->response()
            ->setStatusCode(201);
    }

    public function downloadAttachment(Request $request, Assignment $assignment, AssignmentSubmission $submission): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        abort_unless((int) $submission->assignment_id === (int) $assignment->id, 404);
        $submission->loadMissing('studentEnrollment');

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

        return Storage::disk('local')->download(
            $submission->attachment_storage_path,
            $submission->attachment_original_name ?: 'assignment-submission',
            [
                'Content-Type' => $submission->attachment_mime_type ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function submissions(Request $request, Assignment $assignment): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->authorizeTeacherOwner($user, $assignment);
        $submissions = $assignment->submissions()->with('studentEnrollment.student')->orderBy('submitted_at')->paginate(50);

        return AssignmentSubmissionResource::collection($submissions);
    }

    public function grade(Request $request, Assignment $assignment, AssignmentSubmission $submission): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Assignments are not available to record officers.');
        $this->authorizeTeacherOwner($user, $assignment);
        abort_unless((int) $submission->assignment_id === (int) $assignment->id, 404);
        $scoreRules = ['nullable', 'numeric', 'min:0'];
        if ($assignment->maximum_score !== null) {
            $scoreRules[] = 'max:'.$assignment->maximum_score;
        }
        $validated = $request->validate([
            'score' => $scoreRules,
            'feedback' => ['nullable', 'string', 'max:10000'],
        ]);
        $submission->forceFill([
            'score' => $validated['score'] ?? null,
            'feedback' => $validated['feedback'] ?? null,
            'status' => 'graded',
            'graded_by' => $user->id,
            'graded_at' => now(),
        ])->save();
        $student = $submission->studentEnrollment()->with(['student.user', 'student.parents.user'])->firstOrFail()->student;
        $recipients = collect([$student->user])->filter();
        $recipients = $recipients->merge($student->parents->pluck('user')->filter())->unique('id');
        Notification::send($recipients, new EmsMessageNotification(
            'assignment_graded',
            $assignment->title,
            'Your assignment has been graded.'.($submission->feedback ? ' '.$submission->feedback : ''),
            (int) $assignment->id,
        ));

        return (new AssignmentSubmissionResource($submission->fresh()->load('studentEnrollment.student')))->response();
    }

    private function visibleTo(User $user): Builder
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
            $studentIds = $user->parentProfile->students()->pluck('students.id');
        }
        if ($studentIds->isNotEmpty()) {
            $activeEnrollments = DB::table('student_enrollments')
                ->select('student_enrollments.id')
                ->whereColumn('student_enrollments.section_id', 'assignments.section_id')
                ->whereColumn('student_enrollments.academic_year_id', 'assignments.academic_year_id')
                ->whereIn('student_enrollments.student_id', $studentIds)
                ->where('student_enrollments.status', 'active');

            return $query->where('status', 'published')->whereExists($activeEnrollments);
        }

        return $query->whereRaw('1 = 0');
    }

    /** @return array<string, mixed> */
    private function validateAssignment(Request $request): array
    {
        return $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'class_subject_id' => ['required', 'integer', 'exists:class_subjects,id'],
            'teacher_assignment_id' => ['required', 'integer', 'exists:teacher_assignments,id'],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['required', 'string', 'max:20000'],
            'due_at' => ['required', 'date', 'after:now'],
            'maximum_score' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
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
        $assignment = TeacherAssignment::query()->with('classSubject.section.schoolClass', 'teacher')
            ->whereKey($data['teacher_assignment_id'])->firstOrFail();
        $classSubject = ClassSubject::query()->with('subject')->whereKey($data['class_subject_id'])->firstOrFail();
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
    }

    private function canDownloadSubmissionAttachment(User $user, Assignment $assignment, AssignmentSubmission $submission): bool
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

        if ($user->hasRole('student') && $user->studentProfile !== null && $assignment->status === 'published') {
            return (int) $submission->studentEnrollment->student_id === (int) $user->studentProfile->id;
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
        if ($teacherAssignment === null) {
            return false;
        }

        return (int) $teacherAssignment->teacher_id === (int) $teacher->id
            && (int) $teacherAssignment->class_subject_id === (int) $assignment->class_subject_id
            && (int) $assignment->school_id === (int) $teacher->school_id
            && $user->schools()->where('schools.id', $teacher->school_id)->wherePivot('status', 'active')->exists();
    }

    private function safeOriginalName(string $filename): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'assignment-submission';

        return mb_substr($name, 0, 255);
    }

    /** @return array<int, string> */
    private function resourceRelations(): array
    {
        return ['academicYear', 'term', 'section.schoolClass', 'classSubject.subject', 'teacherAssignment.teacher'];
    }
}
