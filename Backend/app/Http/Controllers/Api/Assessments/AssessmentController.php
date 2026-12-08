<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessments\CreateAssessmentRequest;
use App\Http\Requests\Assessments\UpdateAssessmentRequest;
use App\Http\Resources\Assessments\AssessmentResource;
use App\Models\Assessment;
use App\Models\Section;
use App\Models\User;
use App\Services\Assessments\AssessmentWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssessmentController extends Controller
{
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

        $assessment = DB::transaction(function () use ($validated, $user, $teacher, $workflow): Assessment {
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

            $workflow->recordEvent(
                $assessment,
                null,
                $user,
                'assessment_created',
                null,
                'draft',
            );

            return $assessment;
        });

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

        $assessment = DB::transaction(function () use ($assessment, $validated, $user, $workflow): Assessment {
            $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $lockedAssessment);
            $auditKeys = array_keys($validated);
            $previous = $lockedAssessment->only($auditKeys);

            $lockedAssessment->fill($validated)->save();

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

        return new AssessmentResource($this->loadDetails($assessment, $workflow));
    }

    public function destroy(Assessment $assessment, AssessmentWorkflowService $workflow): JsonResponse
    {
        Gate::authorize('delete', $assessment);
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        DB::transaction(function () use ($assessment, $user, $workflow): void {
            $lockedAssessment = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('delete', $lockedAssessment);
            $workflow->recordEvent($lockedAssessment, null, $user, 'assessment_archived', 'draft', 'deleted');
            $lockedAssessment->delete();
        });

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
