<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\Assessments\AssessmentResultCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentResultsController extends Controller
{
    public function mine(Request $request, AssessmentResultCalculator $calculator): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasRole('student') && $user->studentProfile !== null, 404);

        return $this->resultsResponse($request, $user->studentProfile, $calculator);
    }

    public function children(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewResultChildren', Student::class);
        $parent = $user->parentProfile;
        abort_unless($parent !== null, 404);

        return response()->json(['data' => $parent->students()
            ->select('students.id', 'students.school_id', 'students.registration_number', 'students.first_name', 'students.middle_name', 'students.last_name', 'students.status')
            ->with('school:id,name')
            ->orderBy('students.last_name')->orderBy('students.first_name')->get()]);
    }

    public function show(Request $request, Student $student, AssessmentResultCalculator $calculator): JsonResponse
    {
        Gate::authorize('viewResults', $student);

        return $this->resultsResponse($request, $student, $calculator);
    }

    public function transcript(Request $request, Student $student, AssessmentResultCalculator $calculator): JsonResponse
    {
        Gate::authorize('viewResults', $student);
        $results = $calculator->forStudent(
            $student,
            ...$this->resultFilters($request),
        );

        return response()->json(['data' => [
            'document_type' => 'unofficial_student_transcript',
            'generated_at' => now()->toIso8601String(),
            ...$results,
        ]]);
    }

    private function resultsResponse(Request $request, Student $student, AssessmentResultCalculator $calculator): JsonResponse
    {
        return response()->json(['data' => $calculator->forStudent(
            $student,
            ...$this->resultFilters($request),
        )]);
    }

    /** @return array{0: ?int, 1: ?int} */
    private function resultFilters(Request $request): array
    {
        $filters = $request->validate([
            'term_id' => ['sometimes', 'integer', 'exists:terms,id'],
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
        ]);

        return [
            isset($filters['term_id']) ? (int) $filters['term_id'] : null,
            isset($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null,
        ];
    }
}
