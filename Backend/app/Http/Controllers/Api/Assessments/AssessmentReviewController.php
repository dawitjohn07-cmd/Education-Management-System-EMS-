<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessments\RequestMarkCorrectionRequest;
use App\Http\Requests\Assessments\ReviewAssessmentResultsRequest;
use App\Http\Resources\Assessments\AssessmentResource;
use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AssessmentMarkCorrection;
use App\Models\AssessmentResultBatch;
use App\Models\User;
use App\Services\Assessments\AssessmentWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssessmentReviewController extends Controller
{
    public function requestCorrection(
        RequestMarkCorrectionRequest $request,
        Assessment $assessment,
        AssessmentWorkflowService $workflow,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $request->validated();

        $correction = DB::transaction(function () use ($assessment, $validated, $user, $workflow): AssessmentMarkCorrection {
            $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('requestCorrection', $lockedAssessment);
            $mark = AssessmentMark::query()
                ->where('assessment_id', $lockedAssessment->id)
                ->whereKey($validated['assessment_mark_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $correction = $mark->corrections()->create([
                'requested_by' => $user->id,
                'previous_marks' => $mark->marks_obtained,
                'requested_marks' => $validated['requested_marks'],
                'reason' => $validated['reason'],
                'status' => 'pending',
            ]);
            $workflow->recordEvent(
                $lockedAssessment,
                $lockedAssessment->resultBatch,
                $user,
                'mark_correction_requested',
                $lockedAssessment->resultBatch?->status,
                'correction_pending',
                $validated['reason'],
                ['mark_id' => $mark->id, 'correction_id' => $correction->id],
            );

            return $correction;
        });

        $workflow->notifyApprovers($assessment, 'mark_correction_requested', 'A mark correction is requested for '.$assessment->title.'.');

        return response()->json(['data' => $correction, 'message' => 'Correction request submitted.'], 201);
    }

    public function index(Request $request, AssessmentWorkflowService $workflow): JsonResponse
    {
        Gate::authorize('viewAny', Assessment::class);
        $filters = $request->validate([
            'academic_year_id' => ['sometimes', 'integer'],
            'term_id' => ['sometimes', 'integer'],
            'school_class_id' => ['sometimes', 'integer'],
            'section_id' => ['sometimes', 'integer'],
            'subject_id' => ['sometimes', 'integer'],
            'teacher_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'in:submitted,approved,rejected,published'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();

        $assessments = Assessment::query()
            ->visibleTo($user)
            ->whereHas('resultBatch', fn ($query) => $query->where('status', $filters['status'] ?? 'submitted'))
            ->when(isset($filters['academic_year_id']), fn ($query) => $query->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['term_id']), fn ($query) => $query->where('term_id', $filters['term_id']))
            ->when(isset($filters['school_class_id']), fn ($query) => $query->where('school_class_id', $filters['school_class_id']))
            ->when(isset($filters['section_id']), fn ($query) => $query->where('section_id', $filters['section_id']))
            ->when(isset($filters['subject_id']), fn ($query) => $query->where('subject_id', $filters['subject_id']))
            ->when(isset($filters['teacher_id']), fn ($query) => $query->where('teacher_id', $filters['teacher_id']))
            ->with(['academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher', 'resultBatch', 'marks.studentEnrollment.student'])
            ->latest('assessment_date')
            ->paginate($filters['per_page'] ?? 25);

        $workflow->attachProgress($assessments->getCollection());

        return AssessmentResource::collection($assessments)->response();
    }

    public function decide(
        ReviewAssessmentResultsRequest $request,
        Assessment $assessment,
        AssessmentWorkflowService $workflow,
    ): AssessmentResource {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        DB::transaction(function () use ($request, $assessment, $user, $workflow): void {
            $locked = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('reviewResults', $locked);
            $batch = AssessmentResultBatch::query()->where('assessment_id', $locked->id)->lockForUpdate()->firstOrFail();
            $decision = $request->validated('decision');
            $from = $batch->status;
            $batch->forceFill([
                'status' => $decision,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $request->validated('review_note'),
            ])->save();
            $workflow->recordEvent($locked, $batch, $user, 'results_'.$decision, $from, $decision, $batch->review_note);
        });

        $decision = $request->validated('decision');
        $workflow->notifyTeacher(
            $assessment,
            'results_'.$decision,
            $decision === 'approved'
                ? 'Your results for '.$assessment->title.' were approved.'
                : 'Your results for '.$assessment->title.' were rejected: '.$request->validated('review_note'),
        );

        $fresh = $assessment->fresh()->load([
            'academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher',
            'resultBatch', 'marks.studentEnrollment.student', 'marks.changes.changedBy', 'marks.corrections', 'workflowEvents.actor',
        ]);
        $workflow->attachProgress($fresh);

        return new AssessmentResource($fresh);
    }

    public function publish(Assessment $assessment, AssessmentWorkflowService $workflow): AssessmentResource
    {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        DB::transaction(function () use ($assessment, $user, $workflow): void {
            $locked = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('publishResults', $locked);
            $batch = AssessmentResultBatch::query()->where('assessment_id', $locked->id)->lockForUpdate()->firstOrFail();
            $batch->forceFill([
                'status' => 'published',
                'published_by' => $user->id,
                'published_at' => now(),
            ])->save();
            $workflow->recordEvent($locked, $batch, $user, 'results_published', 'approved', 'published');
        });

        $workflow->notifyPublishedStudentsAndParents($assessment);

        $fresh = $assessment->fresh()->load([
            'academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher',
            'resultBatch', 'marks.studentEnrollment.student', 'marks.changes.changedBy', 'marks.corrections', 'workflowEvents.actor',
        ]);
        $workflow->attachProgress($fresh);

        return new AssessmentResource($fresh);
    }

    public function reviewCorrection(Request $request, AssessmentMarkCorrection $correction, AssessmentWorkflowService $workflow): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $assessmentId = $correction->assessmentMark()->value('assessment_id');
        $assessment = DB::transaction(function () use ($assessmentId, $correction, $validated, $user, $workflow): Assessment {
            $assessment = Assessment::query()->whereKey($assessmentId)->lockForUpdate()->firstOrFail();
            $lockedCorrection = AssessmentMarkCorrection::query()
                ->whereKey($correction->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedCorrection->load('assessmentMark');
            $lockedCorrection->assessmentMark->setRelation('assessment', $assessment);
            Gate::authorize('reviewCorrection', [Assessment::class, $lockedCorrection]);
            $mark = $lockedCorrection->assessmentMark()->lockForUpdate()->firstOrFail();
            $from = $lockedCorrection->status;
            $lockedCorrection->forceFill([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ])->save();

            if ($validated['decision'] === 'approved') {
                $oldMarks = $mark->is_absent ? null : $mark->marks_obtained;
                $mark->forceFill([
                    'marks_obtained' => $lockedCorrection->requested_marks,
                    'is_absent' => false,
                ])->save();
                $mark->changes()->create([
                    'changed_by' => $user->id,
                    'correction_id' => $lockedCorrection->id,
                    'previous_marks' => $oldMarks,
                    'new_marks' => $lockedCorrection->requested_marks,
                    'reason' => $lockedCorrection->reason,
                ]);
            }

            $workflow->recordEvent(
                $assessment,
                $assessment->resultBatch,
                $user,
                'mark_correction_'.$validated['decision'],
                $from,
                $validated['decision'],
                $validated['review_note'] ?? $lockedCorrection->reason,
                ['mark_id' => $mark->id, 'correction_id' => $lockedCorrection->id],
            );

            return $assessment;
        });

        $workflow->notifyTeacher(
            $assessment,
            'mark_correction_'.$validated['decision'],
            'A mark correction request for '.$assessment->title.' was '.$validated['decision'].'.',
        );

        return response()->json(['message' => 'Correction request reviewed.', 'status' => $validated['decision']]);
    }
}
