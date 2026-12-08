<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessments\SaveAssessmentMarksRequest;
use App\Http\Resources\Assessments\AssessmentResource;
use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AssessmentResultBatch;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Assessments\AssessmentWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssessmentMarksController extends Controller
{
    public function missing(Assessment $assessment): JsonResponse
    {
        Gate::authorize('view', $assessment);
        $missing = StudentEnrollment::query()
            ->where('academic_year_id', $assessment->academic_year_id)
            ->where('school_class_id', $assessment->school_class_id)
            ->where('section_id', $assessment->section_id)
            ->where('status', 'active')
            ->whereHas('student', fn ($query) => $query->where('school_id', $assessment->school_id))
            ->whereDoesntHave('assessmentMarks', fn ($query) => $query->where('assessment_id', $assessment->id))
            ->with('student:id,registration_number,first_name,middle_name,last_name')
            ->orderBy('id')
            ->paginate(50);

        return response()->json([
            'data' => $missing->getCollection()->map(fn (StudentEnrollment $enrollment): array => [
                'student_enrollment_id' => $enrollment->id,
                'student' => [
                    'id' => $enrollment->student->id,
                    'registration_number' => $enrollment->student->registration_number,
                    'first_name' => $enrollment->student->first_name,
                    'middle_name' => $enrollment->student->middle_name,
                    'last_name' => $enrollment->student->last_name,
                ],
            ])->values(),
            'meta' => [
                'current_page' => $missing->currentPage(),
                'last_page' => $missing->lastPage(),
                'total' => $missing->total(),
            ],
        ]);
    }

    public function roster(Assessment $assessment): JsonResponse
    {
        Gate::authorize('manageMarks', $assessment);

        $enrollments = StudentEnrollment::query()
            ->whereHas('student', fn ($query) => $query->where('school_id', $assessment->school_id))
            ->where('academic_year_id', $assessment->academic_year_id)
            ->where('school_class_id', $assessment->school_class_id)
            ->where('section_id', $assessment->section_id)
            ->where('status', 'active')
            ->with(['student', 'assessmentMarks' => fn ($query) => $query->where('assessment_id', $assessment->id)])
            ->get()
            ->sortBy(fn (StudentEnrollment $enrollment): string => mb_strtolower(
                $enrollment->student->last_name.' '.$enrollment->student->first_name,
            ))
            ->values()
            ->map(fn (StudentEnrollment $enrollment): array => [
                'student_enrollment_id' => $enrollment->id,
                'student' => [
                    'id' => $enrollment->student->id,
                    'registration_number' => $enrollment->student->registration_number,
                    'first_name' => $enrollment->student->first_name,
                    'middle_name' => $enrollment->student->middle_name,
                    'last_name' => $enrollment->student->last_name,
                ],
                'mark' => $enrollment->assessmentMarks->first() === null ? null : [
                    'id' => $enrollment->assessmentMarks->first()->id,
                    'marks_obtained' => $enrollment->assessmentMarks->first()->is_absent
                        ? null
                        : $enrollment->assessmentMarks->first()->marks_obtained,
                    'is_absent' => (bool) $enrollment->assessmentMarks->first()->is_absent,
                    'feedback' => $enrollment->assessmentMarks->first()->feedback,
                ],
            ]);

        return response()->json([
            'data' => $enrollments,
            'meta' => ['count' => $enrollments->count(), 'maximum_marks' => $assessment->maximum_marks],
        ]);
    }

    public function save(
        SaveAssessmentMarksRequest $request,
        Assessment $assessment,
        AssessmentWorkflowService $workflow,
    ): AssessmentResource {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $records = $request->validated('marks');

        DB::transaction(function () use ($assessment, $records, $user, $workflow): void {
            $locked = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('manageMarks', $locked);
            $batch = AssessmentResultBatch::query()->where('assessment_id', $locked->id)->lockForUpdate()->first();

            foreach ($records as $record) {
                $mark = AssessmentMark::query()
                    ->where('assessment_id', $locked->id)
                    ->where('student_enrollment_id', $record['student_enrollment_id'])
                    ->lockForUpdate()
                    ->first();
                $previousMarks = $mark?->marks_obtained;
                $previousAbsent = (bool) ($mark?->is_absent ?? false);
                $isAbsent = filter_var($record['is_absent'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $newMarks = $isAbsent ? null : $record['marks_obtained'];

                if ($mark === null) {
                    $mark = new AssessmentMark([
                        'assessment_id' => $locked->id,
                        'student_enrollment_id' => $record['student_enrollment_id'],
                    ]);
                }

                $hadExistingRecord = $mark->exists;
                $mark->fill([
                    'entered_by' => $user->id,
                    'marks_obtained' => $newMarks,
                    'is_absent' => $isAbsent,
                    'feedback' => $record['feedback'] ?? null,
                ])->save();

                $absentChanged = $hadExistingRecord && $previousAbsent !== $isAbsent;
                $scoreChanged = $hadExistingRecord
                    && ! $previousAbsent
                    && ! $isAbsent
                    && $previousMarks !== null
                    && $newMarks !== null
                    && round((float) $previousMarks, 2) !== round((float) $newMarks, 2);

                if ($absentChanged || $scoreChanged) {
                    $reason = $absentChanged
                        ? ($isAbsent ? 'Marked absent before submission.' : 'Cleared absent status and entered score before submission.')
                        : 'Draft mark updated before submission.';

                    $mark->changes()->create([
                        'changed_by' => $user->id,
                        'previous_marks' => $previousMarks,
                        'new_marks' => $newMarks,
                        'reason' => $reason,
                    ]);
                }
            }

            if ($batch?->status === 'rejected') {
                $batch->forceFill([
                    'status' => 'draft',
                    'review_note' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'revision' => $batch->revision + 1,
                ])->save();
                $workflow->recordEvent($locked, $batch, $user, 'results_revision_started', 'rejected', 'draft');
            }
        });

        $fresh = $assessment->fresh()->load([
            'academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher',
            'resultBatch', 'marks.studentEnrollment.student', 'marks.changes.changedBy', 'marks.corrections', 'workflowEvents.actor',
        ]);
        $workflow->attachProgress($fresh);

        return new AssessmentResource($fresh);
    }

    public function submit(Assessment $assessment, AssessmentWorkflowService $workflow): AssessmentResource
    {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        DB::transaction(function () use ($assessment, $user, $workflow): void {
            $locked = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('submitMarks', $locked);
            $enrollmentQuery = StudentEnrollment::query()
                ->where('academic_year_id', $locked->academic_year_id)
                ->where('school_class_id', $locked->school_class_id)
                ->where('section_id', $locked->section_id)
                ->where('status', 'active')
                ->whereHas('student', fn ($query) => $query->where('school_id', $locked->school_id));
            $expectedCount = (clone $enrollmentQuery)->count();
            $markedCount = $locked->marks()->whereIn('student_enrollment_id', $enrollmentQuery->select('id'))->count();

            abort_if($expectedCount === 0, 422, 'Results cannot be submitted because the section has no active student enrollments.');
            abort_if($markedCount !== $expectedCount, 422, 'Enter a mark for every active student before submitting results.');

            $batch = AssessmentResultBatch::query()->firstOrNew(['assessment_id' => $locked->id]);
            $from = $batch->exists ? $batch->status : null;
            $batch->fill([
                'status' => 'submitted',
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
                'published_by' => null,
                'published_at' => null,
                'revision' => max(1, (int) $batch->revision),
            ])->save();
            $workflow->recordEvent($locked, $batch, $user, 'results_submitted', $from, 'submitted');
        });

        $workflow->notifyApprovers($assessment, 'results_submitted', 'Results were submitted for '.$assessment->title.'.');

        $fresh = $assessment->fresh()->load([
            'academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher',
            'resultBatch', 'marks.studentEnrollment.student', 'marks.changes.changedBy', 'marks.corrections', 'workflowEvents.actor',
        ]);
        $workflow->attachProgress($fresh);

        return new AssessmentResource($fresh);
    }
}
