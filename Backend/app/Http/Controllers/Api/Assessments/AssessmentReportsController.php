<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\GradeLevel;
use App\Models\GradingScale;
use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssessmentReportsController extends Controller
{
    public function regionalOptions(Request $request): JsonResponse
    {
        return response()->json(['message' => 'Regional reporting now requires an explicit shared reporting period.'], 410);
    }

    public function classResults(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('education_officer'), 403, 'Individual student exports are not available to education officers.');

        $isRecordOfficer = $user->hasRole('record_officer');
        $filters = $request->validate([
            'school_id' => $isRecordOfficer
                ? ['nullable', 'integer', 'exists:schools,id']
                : ['required', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'grade_level_id' => ['nullable', 'integer', 'exists:grade_levels,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        if ($isRecordOfficer) {
            $schoolId = $this->recordOfficerSchoolId($user);
            if (isset($filters['school_id']) && (int) $filters['school_id'] !== $schoolId) {
                abort(404);
            }
        } else {
            $schoolId = (int) $filters['school_id'];
        }

        Gate::authorize('viewReports', [Assessment::class, $schoolId]);

        abort_unless(
            AcademicYear::query()
                ->whereKey($filters['academic_year_id'])
                ->where('school_id', $schoolId)
                ->exists(),
            404,
        );

        if (isset($filters['term_id'])) {
            abort_unless(
                Term::query()
                    ->whereKey($filters['term_id'])
                    ->where('academic_year_id', $filters['academic_year_id'])
                    ->exists(),
                404,
            );
        }

        if (isset($filters['grade_level_id'])) {
            abort_unless(
                GradeLevel::query()
                    ->whereKey($filters['grade_level_id'])
                    ->where('school_id', $schoolId)
                    ->exists(),
                404,
            );
        }

        if (isset($filters['section_id'])) {
            $section = Section::query()
                ->with('schoolClass.gradeLevel')
                ->find($filters['section_id']);

            $sectionInSchoolAndYear = $section !== null
                && $section->schoolClass !== null
                && $section->schoolClass->gradeLevel !== null
                && (int) $section->schoolClass->gradeLevel->school_id === $schoolId
                && (int) $section->schoolClass->academic_year_id === (int) $filters['academic_year_id'];

            abort_unless($sectionInSchoolAndYear, 404);

            if (
                isset($filters['grade_level_id'])
                && (int) $section->schoolClass->grade_level_id !== (int) $filters['grade_level_id']
            ) {
                throw ValidationException::withMessages([
                    'section_id' => 'The selected section does not belong to the selected grade level.',
                ]);
            }
        }

        $rows = DB::table('assessment_marks as marks')
            ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'marks.student_enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('school_classes', 'school_classes.id', '=', 'enrollments.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->join('assessments', 'assessments.id', '=', 'marks.assessment_id')
            ->join('assessment_result_batches as batches', 'batches.assessment_id', '=', 'assessments.id')
            ->join('academic_years', 'academic_years.id', '=', 'assessments.academic_year_id')
            ->join('subjects', 'subjects.id', '=', 'assessments.subject_id')
            ->where('enrollments.academic_year_id', $filters['academic_year_id'])
            ->where('assessments.school_id', $schoolId)
            ->where('grade_levels.school_id', $schoolId)
            ->where('assessments.academic_year_id', $filters['academic_year_id'])
            ->whereColumn('academic_years.school_id', 'assessments.school_id')
            ->whereColumn('enrollments.academic_year_id', 'assessments.academic_year_id')
            ->whereColumn('enrollments.school_class_id', 'assessments.school_class_id')
            ->whereColumn('enrollments.section_id', 'assessments.section_id')
            ->where('batches.status', 'published')
            ->where('marks.is_absent', false)
            ->whereNotNull('marks.marks_obtained')
            ->whereNull('assessments.deleted_at')
            ->whereNull('students.deleted_at')
            ->when(isset($filters['term_id']), fn ($query) => $query->where('assessments.term_id', $filters['term_id']))
            ->when(isset($filters['grade_level_id']), fn ($query) => $query->where('school_classes.grade_level_id', $filters['grade_level_id']))
            ->when(isset($filters['section_id']), fn ($query) => $query->where('enrollments.section_id', $filters['section_id']))
            ->select([
                'students.id as student_id', 'students.registration_number', 'students.first_name',
                'students.middle_name', 'students.last_name', 'subjects.id as subject_id', 'subjects.name as subject_name',
            ])
            ->selectRaw('SUM(marks.marks_obtained) as marks_obtained')
            ->selectRaw('SUM(assessments.maximum_marks) as maximum_marks')
            ->groupBy('students.id', 'students.registration_number', 'students.first_name', 'students.middle_name', 'students.last_name', 'subjects.id', 'subjects.name')
            ->orderBy('students.last_name')->orderBy('students.first_name')->orderBy('subjects.name')->get();
        $scale = GradingScale::query()
            ->where('school_id', $schoolId)
            ->where('is_active', true)
            ->with('items')
            ->first();

        return response()->streamDownload(function () use ($rows, $scale): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Registration number', 'Student', 'Subject', 'Marks', 'Maximum', 'Percentage', 'Grade']);
            foreach ($rows as $row) {
                $maximum = (float) $row->maximum_marks;
                $percentage = $maximum > 0 ? round(((float) $row->marks_obtained / $maximum) * 100, 2, PHP_ROUND_HALF_UP) : null;
                $grade = $percentage === null ? null : $scale?->items->first(fn ($item): bool => $percentage >= (float) $item->minimum_percent && $percentage <= (float) $item->maximum_percent,
                )?->grade;
                fputcsv($output, [
                    $row->registration_number,
                    trim($row->first_name.' '.$row->middle_name.' '.$row->last_name),
                    $row->subject_name,
                    number_format((float) $row->marks_obtained, 2, '.', ''),
                    number_format($maximum, 2, '.', ''),
                    $percentage === null ? null : number_format($percentage, 2, '.', ''),
                    $grade,
                ]);
            }
            fclose($output);
        }, 'ems-class-results.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Export-Row-Count' => (string) $rows->count(),
            'Access-Control-Expose-Headers' => 'Content-Disposition, X-Export-Row-Count',
        ]);
    }

    public function regionalSummary(Request $request): JsonResponse
    {
        return response()->json(['message' => 'Regional reporting now requires an explicit shared reporting period.'], 410);
    }

    private function recordOfficerSchoolId(User $user): int
    {
        abort_unless($user->hasRole('record_officer'), 403);
        $schoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($schoolIds->count() === 1, 403, 'Your account must have exactly one active school assignment.');

        return (int) $schoolIds->first();
    }
}
