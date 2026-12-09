<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\ClassSubject;
use App\Models\FinalSubjectResult;
use App\Models\FinalSubjectResultEntry;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Notifications\AssessmentWorkflowNotification;
use App\Services\Assessments\FinalSubjectResultCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinalSubjectResultController extends Controller
{
    public function preview(Request $request, FinalSubjectResultCalculator $calculator): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
        ]);

        [$section, $subject, $term] = $this->authorizeTeacherScope(
            $user,
            (int) $validated['section_id'],
            (int) $validated['subject_id'],
            (int) $validated['term_id'],
            requireResultsManage: false,
        );

        return response()->json(['data' => $calculator->evaluate($section, $subject, $term)]);
    }

    public function submit(Request $request, FinalSubjectResultCalculator $calculator): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'correction_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        [$section, $subject, $term] = $this->authorizeTeacherScope(
            $user,
            (int) $validated['section_id'],
            (int) $validated['subject_id'],
            (int) $validated['term_id'],
            requireResultsManage: true,
        );
        $teacher = $user->teacherProfile;
        abort_unless($teacher !== null, 403);

        $reason = isset($validated['correction_reason']) ? trim((string) $validated['correction_reason']) : '';

        $resultModel = DB::transaction(function () use ($section, $subject, $term, $teacher, $user, $reason, $calculator): array {
            // Lock the parent ClassSubject row so concurrent first-time submissions serialize cleanly.
            ClassSubject::query()
                ->where('section_id', $section->id)
                ->where('subject_id', $subject->id)
                ->lockForUpdate()
                ->firstOrFail();

            $evaluation = $calculator->evaluate($section, $subject, $term);
            if ($evaluation['counts']['blocked']) {
                abort(422, $evaluation['blockers'][0] ?? 'Final results cannot be submitted until incomplete work is resolved.');
            }

            $scope = $evaluation['scope'];
            $finalResult = FinalSubjectResult::query()
                ->where('school_id', $scope['school_id'])
                ->where('academic_year_id', $scope['academic_year_id'])
                ->where('term_id', $scope['term_id'])
                ->where('section_id', $scope['section_id'])
                ->where('subject_id', $scope['subject_id'])
                ->lockForUpdate()
                ->first();

            if ($finalResult !== null && in_array($finalResult->status, ['submitted', 'approved'], true)) {
                abort(409, 'Final results are locked while awaiting Director review or publication.');
            }

            $isRevision = $finalResult !== null && $finalResult->published_revision > 0;
            if ($isRevision) {
                if (mb_strlen($reason) < 10) {
                    throw ValidationException::withMessages([
                        'correction_reason' => ['Enter a correction reason of at least 10 characters before submitting a revision of published final results.'],
                    ]);
                }
                if (! $evaluation['has_source_changes'] && $finalResult->status !== 'rejected') {
                    abort(422, 'No source assessment mark or assignment grade changes have occurred since the last published revision.');
                }
                $nextRevision = $finalResult->status === 'rejected'
                    ? (int) $finalResult->current_revision
                    : ((int) $finalResult->published_revision + 1);
            } else {
                $nextRevision = $finalResult !== null ? max(1, (int) $finalResult->current_revision) : 1;
            }

            $fromStatus = $finalResult?->status;

            $wasNew = $finalResult === null;
            if ($finalResult === null) {
                $finalResult = new FinalSubjectResult([
                    'school_id' => $scope['school_id'],
                    'academic_year_id' => $scope['academic_year_id'],
                    'term_id' => $scope['term_id'],
                    'school_class_id' => $scope['school_class_id'],
                    'section_id' => $scope['section_id'],
                    'subject_id' => $scope['subject_id'],
                    'teacher_id' => $teacher->id,
                    'published_revision' => 0,
                ]);
            }

            $finalResult->forceFill([
                'teacher_id' => $teacher->id,
                'school_class_id' => $scope['school_class_id'],
                'status' => 'submitted',
                'current_revision' => $nextRevision,
                'correction_reason' => $isRevision ? $reason : null,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
                'active_grading_scale_id' => $evaluation['grading_scale']['id'] ?? null,
                'active_grading_scale_name' => $evaluation['grading_scale']['name'] ?? null,
                'source_summary' => $evaluation['sources'],
            ])->save();

            $activeEnrollmentIds = [];
            foreach ($evaluation['rows'] as $row) {
                $enrollmentId = (int) $row['student_enrollment_id'];
                $activeEnrollmentIds[] = $enrollmentId;

                FinalSubjectResultEntry::query()->updateOrCreate(
                    [
                        'final_subject_result_id' => $finalResult->id,
                        'revision' => $nextRevision,
                        'student_enrollment_id' => $enrollmentId,
                    ],
                    [
                        'student_id' => $row['student']['id'],
                        'earned_marks' => $row['earned_marks'],
                        'maximum_marks' => $row['maximum_marks'],
                        'percentage' => $row['percentage'],
                        'grade' => $row['grade'],
                        'grade_point' => $row['grade_point'],
                        'grading_scale_id' => $evaluation['grading_scale']['id'] ?? null,
                        'grading_scale_name' => $evaluation['grading_scale']['name'] ?? null,
                        'assessment_count' => $row['assessment_count'],
                        'absent_assessment_count' => $row['absent_assessment_count'],
                        'assignment_count' => $row['assignment_count'],
                        'has_no_graded_marks' => $row['has_no_graded_marks'],
                        'breakdown' => [
                            'assessments' => $row['assessments'],
                            'assignments' => $row['assignments'],
                        ],
                    ],
                );
            }

            FinalSubjectResultEntry::query()
                ->where('final_subject_result_id', $finalResult->id)
                ->where('revision', $nextRevision)
                ->when(
                    $activeEnrollmentIds !== [],
                    fn (Builder $query) => $query->whereNotIn('student_enrollment_id', $activeEnrollmentIds),
                )
                ->delete();

            $finalResult->events()->create([
                'revision' => $nextRevision,
                'actor_id' => $user->id,
                'event' => $isRevision ? 'final_result_revision_submitted' : 'final_results_submitted',
                'from_status' => $fromStatus,
                'to_status' => 'submitted',
                'note' => $isRevision ? $reason : null,
                'metadata' => [
                    'student_count' => count($evaluation['rows']),
                    'assessment_count' => count($evaluation['sources']['assessments']),
                    'assignment_count' => count($evaluation['sources']['assignments']),
                ],
                'occurred_at' => now(),
            ]);

            return [$finalResult, $wasNew];
        });

        [$resultModel, $wasNew] = $resultModel;
        $resultModel->load(['school:id,name', 'academicYear:id,name', 'term:id,name', 'schoolClass.gradeLevel', 'section:id,name', 'subject:id,name,code', 'teacher:id,user_id,first_name,last_name', 'entries.student:id,registration_number,first_name,middle_name,last_name', 'events.actor:id,name']);
        $this->notifyDirectors(
            $resultModel,
            $resultModel->published_revision > 0 ? 'final_result_revision_submitted' : 'final_results_submitted',
            ($resultModel->published_revision > 0 ? 'Final subject result revision submitted for ' : 'Final subject results submitted for ')
            .$this->resultLabel($resultModel).'.',
        );

        return response()->json([
            'data' => $this->serializeFinalResult($resultModel),
            'message' => $resultModel->published_revision > 0
                ? 'Final subject result revision submitted for Director approval.'
                : 'Final subject results submitted for Director review.',
        ], $wasNew ? 201 : 200);
    }

    public function reviewIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $isDirector = $user->hasRole('director') && ($user->hasPermissionTo('results.approve') || $user->hasPermissionTo('results.view'));
        $isTeacher = $user->hasRole('teacher') && $user->hasPermissionTo('assessments.manage') && $user->teacherProfile !== null;
        abort_unless($isDirector || $isTeacher, 403);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['draft', 'submitted', 'rejected', 'approved', 'published'])],
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'term_id' => ['sometimes', 'integer', 'exists:terms,id'],
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'subject_id' => ['sometimes', 'integer', 'exists:subjects,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $activeSchoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id');
        if ($activeSchoolIds->isEmpty()) {
            return response()->json(['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0]]);
        }

        $query = FinalSubjectResult::query()
            ->whereIn('school_id', $activeSchoolIds)
            ->when(! $isDirector && $isTeacher, fn (Builder $q) => $q->where('teacher_id', $user->teacherProfile->id))
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(isset($filters['academic_year_id']), fn (Builder $q) => $q->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['term_id']), fn (Builder $q) => $q->where('term_id', $filters['term_id']))
            ->when(isset($filters['section_id']), fn (Builder $q) => $q->where('section_id', $filters['section_id']))
            ->when(isset($filters['subject_id']), fn (Builder $q) => $q->where('subject_id', $filters['subject_id']))
            ->with([
                'school:id,name',
                'academicYear:id,name',
                'term:id,name',
                'schoolClass.gradeLevel',
                'section:id,name',
                'subject:id,name,code',
                'teacher:id,first_name,last_name',
                'entries.student:id,registration_number,first_name,middle_name,last_name',
                'events.actor:id,name',
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        $page = $query->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (FinalSubjectResult $item): array => $this->serializeFinalResult($item))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, FinalSubjectResult $finalSubjectResult): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeReadAccess($user, $finalSubjectResult);

        $finalSubjectResult->load([
            'school:id,name',
            'academicYear:id,name',
            'term:id,name',
            'schoolClass.gradeLevel',
            'section:id,name',
            'subject:id,name,code',
            'teacher:id,first_name,last_name',
            'entries.student:id,registration_number,first_name,middle_name,last_name',
            'events.actor:id,name',
        ]);

        return response()->json(['data' => $this->serializeFinalResult($finalSubjectResult)]);
    }

    public function decide(Request $request, FinalSubjectResult $finalSubjectResult): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ], [
            'review_note.required_if' => 'Enter a comment explaining why these final results are being returned for revision.',
        ]);

        if ($validated['decision'] === 'rejected' && trim((string) ($validated['review_note'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'review_note' => ['Enter a comment explaining why these final results are being returned for revision.'],
            ]);
        }

        $decision = $validated['decision'];
        $reviewNote = isset($validated['review_note']) ? trim((string) $validated['review_note']) : null;
        if ($reviewNote === '') {
            $reviewNote = null;
        }

        DB::transaction(function () use ($finalSubjectResult, $user, $decision, $reviewNote): void {
            abort_unless($user->hasRole('director') && $user->hasPermissionTo('results.approve'), 403);
            $locked = FinalSubjectResult::query()->whereKey($finalSubjectResult->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->belongsToActiveSchool($user, (int) $locked->school_id), 404);
            abort_unless($locked->status === 'submitted', 409, 'Only submitted final results can be reviewed.');

            $fromStatus = $locked->status;
            $locked->forceFill([
                'status' => $decision,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $reviewNote,
            ])->save();

            $isRevision = $locked->published_revision > 0;
            $eventName = $isRevision
                ? 'final_result_revision_'.$decision
                : 'final_results_'.$decision;

            $locked->events()->create([
                'revision' => (int) $locked->current_revision,
                'actor_id' => $user->id,
                'event' => $eventName,
                'from_status' => $fromStatus,
                'to_status' => $decision,
                'note' => $reviewNote,
                'occurred_at' => now(),
            ]);
        });

        $fresh = $finalSubjectResult->fresh()->load([
            'school:id,name',
            'academicYear:id,name',
            'term:id,name',
            'schoolClass.gradeLevel',
            'section:id,name',
            'subject:id,name,code',
            'teacher.user',
            'entries.student:id,registration_number,first_name,middle_name,last_name',
            'events.actor:id,name',
        ]);

        if ($fresh->teacher?->user !== null) {
            $label = $this->resultLabel($fresh);
            $event = $fresh->published_revision > 0 ? 'final_result_revision_'.$decision : 'final_results_'.$decision;
            $message = $decision === 'approved'
                ? "Your final subject results for {$label} were approved."
                : "Your final subject results for {$label} were returned: {$reviewNote}";
            Notification::send(
                collect([$fresh->teacher->user]),
                new AssessmentWorkflowNotification($event, (int) $fresh->id, $label, $message),
            );
        }

        return response()->json([
            'data' => $this->serializeFinalResult($fresh),
            'message' => $decision === 'approved' ? 'Final subject results approved.' : 'Final subject results returned for revision.',
        ]);
    }

    public function publish(Request $request, FinalSubjectResult $finalSubjectResult): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $notificationPlan = DB::transaction(function () use ($finalSubjectResult, $user): array {
            abort_unless($user->hasRole('director') && $user->hasPermissionTo('results.publish'), 403);
            $locked = FinalSubjectResult::query()->whereKey($finalSubjectResult->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->belongsToActiveSchool($user, (int) $locked->school_id), 404);
            abort_unless($locked->status === 'approved', 409, 'Only Director-approved final results can be published.');

            $previousRevision = (int) $locked->published_revision;
            $newRevision = (int) $locked->current_revision;
            $isRevision = $previousRevision > 0;

            $locked->forceFill([
                'status' => 'published',
                'published_revision' => $newRevision,
                'published_by' => $user->id,
                'published_at' => now(),
            ])->save();

            $newEntries = FinalSubjectResultEntry::query()
                ->where('final_subject_result_id', $locked->id)
                ->where('revision', $newRevision)
                ->with('studentEnrollment.student.user', 'studentEnrollment.student.parents.user')
                ->get();

            $affectedEntries = $newEntries;
            if ($isRevision) {
                $oldByEnrollment = FinalSubjectResultEntry::query()
                    ->where('final_subject_result_id', $locked->id)
                    ->where('revision', $previousRevision)
                    ->get()
                    ->keyBy('student_enrollment_id');

                $affectedEntries = $newEntries->filter(function (FinalSubjectResultEntry $new) use ($oldByEnrollment): bool {
                    /** @var FinalSubjectResultEntry|null $old */
                    $old = $oldByEnrollment->get($new->student_enrollment_id);
                    if ($old === null) {
                        return true;
                    }

                    return (bool) $old->has_no_graded_marks !== (bool) $new->has_no_graded_marks
                        || (string) ($old->earned_marks ?? '') !== (string) ($new->earned_marks ?? '')
                        || (string) ($old->maximum_marks ?? '') !== (string) ($new->maximum_marks ?? '')
                        || (string) ($old->percentage ?? '') !== (string) ($new->percentage ?? '')
                        || (string) ($old->grade ?? '') !== (string) ($new->grade ?? '');
                })->values();
            }

            $locked->events()->create([
                'revision' => $newRevision,
                'actor_id' => $user->id,
                'event' => $isRevision ? 'final_result_revision_published' : 'final_results_published',
                'from_status' => 'approved',
                'to_status' => 'published',
                'note' => $isRevision ? $locked->correction_reason : null,
                'metadata' => [
                    'previous_published_revision' => $previousRevision,
                    'published_revision' => $newRevision,
                    'affected_student_count' => $affectedEntries->count(),
                ],
                'occurred_at' => now(),
            ]);

            $recipients = collect();
            foreach ($affectedEntries as $entry) {
                $student = $entry->studentEnrollment?->student;
                if ($student === null) {
                    continue;
                }
                if ($student->user !== null) {
                    $recipients->push($student->user);
                }
                foreach ($student->parents as $parent) {
                    if ($parent->user !== null) {
                        $recipients->push($parent->user);
                    }
                }
            }

            return [
                'is_revision' => $isRevision,
                'recipients' => $recipients->unique('id')->values(),
            ];
        });

        $fresh = $finalSubjectResult->fresh()->load([
            'school:id,name',
            'academicYear:id,name',
            'term:id,name',
            'schoolClass.gradeLevel',
            'section:id,name',
            'subject:id,name,code',
            'teacher:id,first_name,last_name',
            'entries.student:id,registration_number,first_name,middle_name,last_name',
            'events.actor:id,name',
        ]);

        if ($notificationPlan['recipients']->isNotEmpty()) {
            $label = $this->resultLabel($fresh);
            $event = $notificationPlan['is_revision'] ? 'final_results_corrected' : 'results_published';
            $message = $notificationPlan['is_revision']
                ? "A revised official final subject result has been published for {$label}."
                : "Official final subject results have been published for {$label}.";
            Notification::send(
                $notificationPlan['recipients'],
                new AssessmentWorkflowNotification($event, (int) $fresh->id, $label, $message),
            );
        }

        return response()->json([
            'data' => $this->serializeFinalResult($fresh),
            'message' => $notificationPlan['is_revision']
                ? 'Revised final subject results published.'
                : 'Final subject results published.',
        ]);
    }

    /** @return array{0: Section, 1: Subject, 2: Term} */
    private function authorizeTeacherScope(
        User $user,
        int $sectionId,
        int $subjectId,
        int $termId,
        bool $requireResultsManage,
    ): array {
        $section = Section::query()->with(['schoolClass.gradeLevel', 'schoolClass.academicYear'])->findOrFail($sectionId);
        $subject = Subject::query()->findOrFail($subjectId);
        $term = Term::query()->findOrFail($termId);

        Gate::authorize('create', [Assessment::class, $section, $subject]);
        if ($requireResultsManage) {
            abort_unless($user->hasPermissionTo('results.manage'), 403);
        }

        abort_unless(
            (int) $term->academic_year_id === (int) $section->schoolClass->academic_year_id,
            422,
            'The selected term must belong to the class academic year.',
        );

        return [$section, $subject, $term];
    }

    private function authorizeReadAccess(User $user, FinalSubjectResult $finalSubjectResult): void
    {
        if (! $this->belongsToActiveSchool($user, (int) $finalSubjectResult->school_id)) {
            abort(404);
        }

        if ($user->hasRole('director') && ($user->hasPermissionTo('results.approve') || $user->hasPermissionTo('results.view'))) {
            return;
        }

        $teacher = $user->teacherProfile;
        if (
            $user->hasRole('teacher')
            && $user->hasPermissionTo('assessments.manage')
            && $teacher !== null
            && $teacher->status === 'active'
            && (int) $teacher->school_id === (int) $finalSubjectResult->school_id
            && (int) $teacher->id === (int) $finalSubjectResult->teacher_id
            && $teacher->assignments()
                ->whereHas('classSubject', fn (Builder $query) => $query
                    ->where('section_id', $finalSubjectResult->section_id)
                    ->where('subject_id', $finalSubjectResult->subject_id))
                ->exists()
        ) {
            return;
        }

        abort(404);
    }

    private function belongsToActiveSchool(User $user, int $schoolId): bool
    {
        return $user->schools()
            ->where('schools.id', $schoolId)
            ->wherePivot('status', 'active')
            ->exists();
    }

    private function notifyDirectors(FinalSubjectResult $finalResult, string $event, string $message): void
    {
        $recipients = User::query()
            ->whereHas('roles', function (Builder $query): void {
                $query->where('name', 'director')
                    ->whereHas('permissions', fn (Builder $permissionQuery) => $permissionQuery
                        ->where('name', 'results.approve'));
            })
            ->whereHas('schools', function (Builder $query) use ($finalResult): void {
                $query->where('schools.id', $finalResult->school_id)
                    ->where('school_user.status', 'active');
            })
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send(
            $recipients,
            new AssessmentWorkflowNotification($event, (int) $finalResult->id, $this->resultLabel($finalResult), $message),
        );
    }

    private function resultLabel(FinalSubjectResult $finalResult): string
    {
        $subject = $finalResult->subject?->name ?? 'Subject';
        $section = $finalResult->section?->name ?? '';
        $class = $finalResult->schoolClass?->name ?? '';
        $term = $finalResult->term?->name ?? '';

        return trim("{$subject} · {$class} / {$section} · {$term}");
    }

    /** @return array<string, mixed> */
    private function serializeFinalResult(FinalSubjectResult $item): array
    {
        $currentEntries = $item->entries
            ->where('revision', (int) $item->current_revision)
            ->sortBy(fn (FinalSubjectResultEntry $entry): string => mb_strtolower(
                ($entry->student?->last_name ?? '').' '.($entry->student?->first_name ?? ''),
            ))
            ->values();

        $publishedEntries = $item->published_revision > 0
            ? $item->entries->where('revision', (int) $item->published_revision)->keyBy('student_enrollment_id')
            : collect();

        return [
            'id' => (int) $item->id,
            'school_id' => (int) $item->school_id,
            'school_name' => $item->school?->name,
            'academic_year_id' => (int) $item->academic_year_id,
            'academic_year' => $item->academicYear?->name,
            'term_id' => (int) $item->term_id,
            'term' => $item->term?->name,
            'school_class_id' => (int) $item->school_class_id,
            'school_class' => $item->schoolClass?->name,
            'grade' => $item->schoolClass?->gradeLevel?->name,
            'section_id' => (int) $item->section_id,
            'section' => $item->section?->name,
            'subject_id' => (int) $item->subject_id,
            'subject' => $item->subject?->name,
            'subject_code' => $item->subject?->code,
            'teacher' => $item->teacher === null ? null : [
                'id' => (int) $item->teacher->id,
                'first_name' => $item->teacher->first_name,
                'last_name' => $item->teacher->last_name,
            ],
            'status' => $item->status,
            'current_revision' => (int) $item->current_revision,
            'published_revision' => (int) $item->published_revision,
            'is_revision' => (int) $item->published_revision > 0 && (int) $item->current_revision > (int) $item->published_revision,
            'correction_reason' => $item->correction_reason,
            'submitted_at' => $item->submitted_at?->toIso8601String(),
            'reviewed_at' => $item->reviewed_at?->toIso8601String(),
            'review_note' => $item->review_note,
            'published_at' => $item->published_at?->toIso8601String(),
            'grading_scale' => $item->active_grading_scale_id === null ? null : [
                'id' => (int) $item->active_grading_scale_id,
                'name' => $item->active_grading_scale_name,
            ],
            'source_summary' => $item->source_summary ?? ['assessments' => [], 'assignments' => []],
            'incomplete_student_count' => $currentEntries->filter(function (FinalSubjectResultEntry $entry): bool {
                $assignments = is_array($entry->breakdown) ? ($entry->breakdown['assignments'] ?? []) : [];

                return $entry->grade === 'I'
                    || collect($assignments)->contains(fn (mixed $a): bool => is_array($a) && ($a['incomplete'] ?? null) !== null);
            })->count(),
            'entries' => $currentEntries->map(function (FinalSubjectResultEntry $entry) use ($publishedEntries, $item): array {
                /** @var FinalSubjectResultEntry|null $published */
                $published = $publishedEntries->get($entry->student_enrollment_id);
                $breakdown = is_array($entry->breakdown) ? $entry->breakdown : ['assessments' => [], 'assignments' => []];
                $incompleteAssignments = collect($breakdown['assignments'] ?? [])
                    ->filter(fn (mixed $a): bool => is_array($a) && ($a['incomplete'] ?? null) !== null)
                    ->map(fn (array $a): array => [
                        'assignment_id' => (int) ($a['assignment_id'] ?? 0),
                        'title' => (string) ($a['title'] ?? ''),
                        'submission_status' => (string) ($a['submission_status'] ?? 'missing'),
                        'incomplete' => (string) $a['incomplete'],
                    ])
                    ->values()
                    ->all();
                $isIncomplete = $entry->grade === 'I' || $incompleteAssignments !== [];
                $hasNoGradedMarks = (bool) $entry->has_no_graded_marks;

                return [
                    'id' => (int) $entry->id,
                    'revision' => (int) $entry->revision,
                    'student_enrollment_id' => (int) $entry->student_enrollment_id,
                    'student' => [
                        'id' => (int) ($entry->student?->id ?? $entry->student_id),
                        'registration_number' => $entry->student?->registration_number ?? '',
                        'first_name' => $entry->student?->first_name ?? '',
                        'middle_name' => $entry->student?->middle_name,
                        'last_name' => $entry->student?->last_name ?? '',
                    ],
                    'earned_marks' => $entry->earned_marks,
                    'maximum_marks' => $entry->maximum_marks,
                    'percentage' => $entry->percentage === null ? null : (float) $entry->percentage,
                    'grade' => $isIncomplete ? 'I' : $entry->grade,
                    'grade_point' => $isIncomplete ? null : $entry->grade_point,
                    'grade_label' => $isIncomplete ? 'I — Incomplete' : $entry->grade,
                    'is_incomplete' => $isIncomplete,
                    'is_provisional' => $isIncomplete && ! $hasNoGradedMarks,
                    'incomplete_assignments' => $incompleteAssignments,
                    'assessment_count' => (int) $entry->assessment_count,
                    'absent_assessment_count' => (int) $entry->absent_assessment_count,
                    'assignment_count' => (int) $entry->assignment_count,
                    'has_no_graded_marks' => $hasNoGradedMarks,
                    'breakdown' => $breakdown,
                    'published_snapshot' => ($item->published_revision > 0 && $published !== null && (int) $published->revision !== (int) $entry->revision)
                        ? [
                            'revision' => (int) $published->revision,
                            'earned_marks' => $published->earned_marks,
                            'maximum_marks' => $published->maximum_marks,
                            'percentage' => $published->percentage === null ? null : (float) $published->percentage,
                            'grade' => $published->grade,
                            'has_no_graded_marks' => (bool) $published->has_no_graded_marks,
                        ]
                        : null,
                ];
            })->values()->all(),
            'workflow_history' => $item->events->map(fn ($event): array => [
                'id' => (int) $event->id,
                'revision' => (int) $event->revision,
                'event' => $event->event,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'note' => $event->note,
                'actor' => $event->actor?->name ?? 'System',
                'occurred_at' => $event->occurred_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
