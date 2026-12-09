<?php

namespace App\Services\Assessments;

use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;

class StudentRankingService
{
    /**
     * Compute deterministic student rankings from published assessments within a school and academic year.
     *
     * @return array<string, mixed>
     */
    public function calculate(
        int $schoolId,
        int $academicYearId,
        string $scope,
        ?int $termId = null,
        ?int $schoolClassId = null,
        ?int $sectionId = null,
        ?int $gradeLevelId = null,
    ): array {
        $enrollments = StudentEnrollment::query()
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->join('school_classes', 'school_classes.id', '=', 'student_enrollments.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->join('sections', 'sections.id', '=', 'student_enrollments.section_id')
            ->join('academic_years', 'academic_years.id', '=', 'student_enrollments.academic_year_id')
            ->where('academic_years.id', $academicYearId)
            ->where('academic_years.school_id', $schoolId)
            ->where('grade_levels.school_id', $schoolId)
            ->whereNull('students.deleted_at')
            ->whereIn('student_enrollments.status', ['active', 'completed', 'transferred'])
            ->when($scope === 'section' && $sectionId !== null, fn ($query) => $query->where('student_enrollments.section_id', $sectionId))
            ->when($scope === 'class' && $schoolClassId !== null, fn ($query) => $query->where('student_enrollments.school_class_id', $schoolClassId))
            ->when($scope === 'grade_level' && $gradeLevelId !== null, fn ($query) => $query->where('school_classes.grade_level_id', $gradeLevelId))
            ->select([
                'student_enrollments.id as enrollment_id',
                'students.id as student_id',
                'students.registration_number',
                'students.first_name',
                'students.middle_name',
                'students.last_name',
                'grade_levels.id as grade_level_id',
                'grade_levels.name as grade_level_name',
                'school_classes.id as school_class_id',
                'school_classes.name as school_class_name',
                'sections.id as section_id',
                'sections.name as section_name',
            ])
            ->get();

        if ($enrollments->isEmpty()) {
            return [
                'scope' => $scope,
                'school_id' => $schoolId,
                'academic_year_id' => $academicYearId,
                'term_id' => $termId,
                'policy' => $this->policyMetadata($scope),
                'ranked_students' => [],
                'unranked_students' => [],
            ];
        }

        $enrollmentIds = $enrollments->pluck('enrollment_id')->all();

        $requiredAssessmentCounts = DB::table('assessments')
            ->join('assessment_result_batches as batches', 'batches.assessment_id', '=', 'assessments.id')
            ->join('school_classes as classes', 'classes.id', '=', 'assessments.school_class_id')
            ->where('assessments.school_id', $schoolId)
            ->where('assessments.academic_year_id', $academicYearId)
            ->whereIn('batches.status', ['submitted', 'approved', 'published'])
            ->whereNull('assessments.deleted_at')
            ->where('assessments.maximum_marks', '>', 0)
            ->when($termId !== null, fn ($query) => $query->where('assessments.term_id', $termId))
            ->when($scope === 'section' && $sectionId !== null, fn ($query) => $query->where('assessments.section_id', $sectionId))
            ->when($scope === 'class' && $schoolClassId !== null, fn ($query) => $query->where('assessments.school_class_id', $schoolClassId))
            ->when($scope === 'grade_level' && $gradeLevelId !== null, fn ($query) => $query->where('classes.grade_level_id', $gradeLevelId))
            ->select('assessments.section_id')
            ->selectRaw('COUNT(assessments.id) as assessment_count')
            ->groupBy('assessments.section_id')
            ->pluck('assessment_count', 'section_id');

        $markRows = DB::table('assessment_marks as marks')
            ->join('assessments', 'assessments.id', '=', 'marks.assessment_id')
            ->join('assessment_result_batches as batches', 'batches.assessment_id', '=', 'assessments.id')
            ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'marks.student_enrollment_id')
            ->whereIn('marks.student_enrollment_id', $enrollmentIds)
            ->where('assessments.school_id', $schoolId)
            ->where('assessments.academic_year_id', $academicYearId)
            ->whereColumn('assessments.academic_year_id', 'enrollments.academic_year_id')
            ->whereColumn('assessments.school_class_id', 'enrollments.school_class_id')
            ->whereColumn('assessments.section_id', 'enrollments.section_id')
            ->where('batches.status', 'published')
            ->where('marks.is_absent', false)
            ->whereNotNull('marks.marks_obtained')
            ->whereNull('assessments.deleted_at')
            ->where('assessments.maximum_marks', '>', 0)
            ->when($termId !== null, fn ($query) => $query->where('assessments.term_id', $termId))
            ->select([
                'marks.student_enrollment_id',
            ])
            ->selectRaw('SUM(marks.marks_obtained) as total_marks')
            ->selectRaw('SUM(assessments.maximum_marks) as total_maximum')
            ->selectRaw('COUNT(DISTINCT assessments.subject_id) as subject_count')
            ->selectRaw('COUNT(assessments.id) as assessment_count')
            ->groupBy('marks.student_enrollment_id')
            ->get()
            ->keyBy('student_enrollment_id');

        $eligible = [];
        $unranked = [];

        foreach ($enrollments as $enrollment) {
            $stats = $markRows->get($enrollment->enrollment_id);
            $requiredCount = (int) $requiredAssessmentCounts->get($enrollment->section_id, 0);
            if ($stats === null || (float) $stats->total_maximum <= 0 || (int) $stats->assessment_count < $requiredCount) {
                $unranked[] = [
                    'student_id' => (int) $enrollment->student_id,
                    'student_enrollment_id' => (int) $enrollment->enrollment_id,
                    'registration_number' => $enrollment->registration_number,
                    'student_name' => trim($enrollment->first_name.' '.($enrollment->middle_name ? $enrollment->middle_name.' ' : '').$enrollment->last_name),
                    'grade_level_name' => $enrollment->grade_level_name,
                    'school_class_name' => $enrollment->school_class_name,
                    'section_name' => $enrollment->section_name,
                    'reason' => $requiredCount > 0 && ($stats === null || (int) $stats->assessment_count < $requiredCount)
                        ? 'not ranked: published results are incomplete for the selected assessment set'
                        : 'not ranked: no published marks',
                ];

                continue;
            }

            $marksObtained = (float) $stats->total_marks;
            $maximumMarks = (float) $stats->total_maximum;
            $percentage = round(($marksObtained / $maximumMarks) * 100, 2, PHP_ROUND_HALF_UP);

            $eligible[] = [
                'student_id' => (int) $enrollment->student_id,
                'student_enrollment_id' => (int) $enrollment->enrollment_id,
                'registration_number' => $enrollment->registration_number,
                'student_name' => trim($enrollment->first_name.' '.($enrollment->middle_name ? $enrollment->middle_name.' ' : '').$enrollment->last_name),
                'last_name' => $enrollment->last_name,
                'first_name' => $enrollment->first_name,
                'grade_level_id' => (int) $enrollment->grade_level_id,
                'grade_level_name' => $enrollment->grade_level_name,
                'school_class_id' => (int) $enrollment->school_class_id,
                'school_class_name' => $enrollment->school_class_name,
                'section_id' => (int) $enrollment->section_id,
                'section_name' => $enrollment->section_name,
                'marks_obtained' => number_format($marksObtained, 2, '.', ''),
                'maximum_marks' => number_format($maximumMarks, 2, '.', ''),
                'percentage' => $percentage,
                'subject_count' => (int) $stats->subject_count,
                'assessment_count' => (int) $stats->assessment_count,
            ];
        }

        usort($eligible, function (array $a, array $b): int {
            if ($a['percentage'] !== $b['percentage']) {
                return $b['percentage'] <=> $a['percentage'];
            }
            $lastCmp = strcmp(mb_strtolower($a['last_name']), mb_strtolower($b['last_name']));
            if ($lastCmp !== 0) {
                return $lastCmp;
            }
            $firstCmp = strcmp(mb_strtolower($a['first_name']), mb_strtolower($b['first_name']));
            if ($firstCmp !== 0) {
                return $firstCmp;
            }

            return $a['student_id'] <=> $b['student_id'];
        });

        $ranked = [];

        foreach ($eligible as $row) {
            unset($row['last_name'], $row['first_name']);
            $ranked[] = $row;
        }

        usort($unranked, fn (array $a, array $b): int => strcmp($a['student_name'], $b['student_name']));

        return [
            'scope' => $scope,
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'policy' => $this->policyMetadata($scope),
            'ranked_students' => $ranked,
            'unranked_students' => $unranked,
        ];
    }

    /** @return array<string, string> */
    private function policyMetadata(string $scope): array
    {
        return [
            'status' => 'provisional',
            'published_only' => 'true',
            'completeness_policy' => 'students missing marks for any submitted, approved, or published assessment in their section are excluded',
            'score_policy' => 'provisional total marks divided by total maximum marks; weighting and cohort rules are not institutionally approved',
            'cohort_policy' => $scope === 'school'
                ? 'school academic year; cross-grade comparability is not institutionally approved'
                : $scope.'_cohort within the selected school, academic year, and optional term',
        ];
    }
}
