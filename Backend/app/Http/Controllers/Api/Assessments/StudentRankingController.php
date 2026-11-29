<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use App\Services\Assessments\StudentRankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentRankingController extends Controller
{
    public function __construct(private readonly StudentRankingService $rankingService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $filters = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'scope' => ['required', Rule::in(['section', 'class', 'grade_level', 'school'])],
            'term_id' => ['nullable', 'integer', Rule::exists('terms', 'id')->where('academic_year_id', $request->integer('academic_year_id'))],
            'section_id' => ['nullable', 'integer', 'required_if:scope,section', 'prohibited_unless:scope,section', 'exists:sections,id'],
            'school_class_id' => ['nullable', 'integer', 'required_if:scope,class', 'prohibited_unless:scope,class', 'exists:school_classes,id'],
            'grade_level_id' => ['nullable', 'integer', 'required_if:scope,grade_level', 'prohibited_unless:scope,grade_level', 'exists:grade_levels,id'],
        ]);

        $schoolId = (int) $filters['school_id'];
        abort_unless(AcademicYear::query()->whereKey($filters['academic_year_id'])->where('school_id', $schoolId)->exists(), 404);
        if (isset($filters['section_id'])) {
            abort_unless(Section::query()->whereKey($filters['section_id'])
                ->whereHas('schoolClass', fn ($query) => $query->where('academic_year_id', $filters['academic_year_id'])
                    ->whereHas('gradeLevel', fn ($gradeQuery) => $gradeQuery->where('school_id', $schoolId)))
                ->exists(), 404);
        }
        if (isset($filters['school_class_id'])) {
            abort_unless(SchoolClass::query()->whereKey($filters['school_class_id'])
                ->where('academic_year_id', $filters['academic_year_id'])
                ->whereHas('gradeLevel', fn ($query) => $query->where('school_id', $schoolId))
                ->exists(), 404);
        }
        if (isset($filters['grade_level_id'])) {
            abort_unless(GradeLevel::query()->whereKey($filters['grade_level_id'])->where('school_id', $schoolId)->exists(), 404);
        }
        $this->authorizeRankingAccess($user, $schoolId);

        $result = $this->rankingService->calculate(
            schoolId: $schoolId,
            academicYearId: (int) $filters['academic_year_id'],
            scope: $filters['scope'],
            termId: isset($filters['term_id']) ? (int) $filters['term_id'] : null,
            schoolClassId: isset($filters['school_class_id']) ? (int) $filters['school_class_id'] : null,
            sectionId: isset($filters['section_id']) ? (int) $filters['section_id'] : null,
            gradeLevelId: isset($filters['grade_level_id']) ? (int) $filters['grade_level_id'] : null,
        );

        return response()->json($result);
    }

    private function authorizeRankingAccess(User $user, int $schoolId): void
    {
        if ($user->hasRole('education_officer') && $user->hasPermissionTo('reports.view_region')) {
            $officer = $user->educationOfficerProfile;
            if ($officer?->access_level === 'global') {
                return;
            }
            if ($officer?->access_level === 'regional' && $officer->region_id !== null) {
                abort_unless(
                    School::query()->where('id', $schoolId)->where('region_id', $officer->region_id)->exists(),
                    403
                );

                return;
            }
            if ($officer?->access_level === 'school' && $officer->school_id !== null) {
                abort_unless($officer->school_id === $schoolId, 403);

                return;
            }
            abort(403);
        }

        abort_unless(
            ($user->hasRole('record_officer') || $user->hasRole('director')) && $user->hasPermissionTo('results.view'),
            403
        );
        abort_unless(
            $user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists(),
            403
        );
    }
}
