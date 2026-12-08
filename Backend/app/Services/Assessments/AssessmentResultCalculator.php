<?php

namespace App\Services\Assessments;

use App\Models\AssessmentMark;
use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use App\Models\Student;
use Illuminate\Support\Collection;

class AssessmentResultCalculator
{
    /** @return array<string, mixed> */
    public function forStudent(Student $student, ?int $termId = null, ?int $academicYearId = null): array
    {
        $marks = AssessmentMark::query()
            ->select('assessment_marks.*')
            ->join('student_enrollments as result_enrollments', 'result_enrollments.id', '=', 'assessment_marks.student_enrollment_id')
            ->where('result_enrollments.student_id', $student->id)
            ->whereHas('assessment', function ($query) use ($termId, $academicYearId): void {
                $query->whereColumn('assessments.academic_year_id', 'result_enrollments.academic_year_id')
                    ->whereColumn('assessments.school_class_id', 'result_enrollments.school_class_id')
                    ->whereColumn('assessments.section_id', 'result_enrollments.section_id')
                    ->whereHas('academicYear', fn ($yearQuery) => $yearQuery->whereColumn('academic_years.school_id', 'assessments.school_id'))
                    ->whereHas('resultBatch', fn ($batchQuery) => $batchQuery->where('status', 'published'))
                    ->when($termId !== null, fn ($assessmentQuery) => $assessmentQuery->where('term_id', $termId))
                    ->when($academicYearId !== null, fn ($assessmentQuery) => $assessmentQuery
                        ->where('academic_year_id', $academicYearId));
            })
            ->with([
                'assessment.subject',
                'assessment.school:id,name',
                'assessment.term.academicYear',
                'assessment.academicYear',
                'assessment.resultBatch',
            ])
            ->get();

        $resultMarks = $marks
            ->filter(fn (AssessmentMark $mark): bool => (float) $mark->assessment->maximum_marks > 0)
            ->values();
        $resultSchoolIds = $resultMarks
            ->toBase()
            ->map(fn (AssessmentMark $mark): int => (int) $mark->assessment->school_id)
            ->unique()
            ->values();
        $scaleSchoolIds = $resultSchoolIds->concat([(int) $student->school_id])->unique()->values();
        $scalesBySchool = GradingScale::query()
            ->whereIn('school_id', $scaleSchoolIds)
            ->where('is_active', true)
            ->with('items')
            ->orderByDesc('id')
            ->get()
            ->unique('school_id')
            ->keyBy('school_id');
        $scale = $resultSchoolIds->count() === 1
            ? $scalesBySchool->get($resultSchoolIds->first())
            : ($resultSchoolIds->isEmpty() ? $scalesBySchool->get((int) $student->school_id) : null);
        $overallScale = $resultSchoolIds->count() === 1 ? $scale : null;

        $scoredMarks = $resultMarks
            ->filter(fn (AssessmentMark $mark): bool => ! $mark->is_absent && $mark->marks_obtained !== null)
            ->values();

        $assessmentRows = $resultMarks
            ->map(fn (AssessmentMark $mark): array => $this->assessmentRow($mark))
            ->values();

        $subjectResults = $this->groupSubjectResults($scoredMarks, $scalesBySchool);
        $termSummaries = $this->groupTermSummaries($subjectResults, $scalesBySchool);
        $overall = $this->totalSummary($subjectResults, $overallScale);

        return [
            'student' => [
                'id' => $student->id,
                'registration_number' => $student->registration_number,
                'first_name' => $student->first_name,
                'middle_name' => $student->middle_name,
                'last_name' => $student->last_name,
                'school_id' => $student->school_id,
            ],
            'grading_scale' => $scale === null ? null : [
                'id' => $scale->id,
                'name' => $scale->name,
            ],
            'assessment_results' => $assessmentRows,
            'subject_results' => $subjectResults,
            'term_summaries' => $termSummaries,
            'overall' => $overall,
        ];
    }

    /** @return array<string, mixed> */
    private function assessmentRow(AssessmentMark $mark): array
    {
        $assessment = $mark->assessment;
        $maximumHundredths = $this->hundredths($assessment->maximum_marks);
        $isAbsent = (bool) $mark->is_absent || $mark->marks_obtained === null;
        $markHundredths = $isAbsent ? 0 : $this->hundredths($mark->marks_obtained);

        return [
            'id' => $assessment->id,
            'school_id' => (int) $assessment->school_id,
            'school_name' => $assessment->school->name,
            'title' => $assessment->title,
            'type' => $assessment->type,
            'assessment_date' => $assessment->assessment_date?->toDateString(),
            'subject' => [
                'id' => $assessment->subject->id,
                'name' => $assessment->subject->name,
                'code' => $assessment->subject->code,
            ],
            'term' => $assessment->term === null ? null : [
                'id' => $assessment->term->id,
                'name' => $assessment->term->name,
                'academic_year_id' => $assessment->academic_year_id,
                'academic_year' => $assessment->academicYear->name,
            ],
            'is_absent' => $isAbsent,
            'marks_obtained' => $isAbsent ? null : $this->asDecimal($markHundredths),
            'maximum_marks' => $this->asDecimal($maximumHundredths),
            'percentage' => $isAbsent ? null : $this->percentage($markHundredths, $maximumHundredths),
            'feedback' => $mark->feedback,
            'published_at' => $assessment->resultBatch->published_at?->toIso8601String(),
        ];
    }

    /** @param Collection<int, AssessmentMark> $marks */
    private function groupSubjectResults(Collection $marks, Collection $scalesBySchool): array
    {
        $groups = [];

        foreach ($marks as $mark) {
            $assessment = $mark->assessment;
            $maximumHundredths = $this->hundredths($assessment->maximum_marks);

            if ($maximumHundredths <= 0) {
                continue;
            }

            $key = implode(':', [
                $assessment->school_id,
                $assessment->academic_year_id,
                $assessment->term_id ?? 'none',
                $assessment->subject_id,
            ]);

            $groups[$key] ??= [
                'school_id' => (int) $assessment->school_id,
                'school_name' => $assessment->school->name,
                'academic_year_id' => (int) $assessment->academic_year_id,
                'academic_year' => $assessment->academicYear->name,
                'term_id' => $assessment->term_id === null ? null : (int) $assessment->term_id,
                'term' => $assessment->term?->name,
                'subject_id' => (int) $assessment->subject_id,
                'subject' => $assessment->subject->name,
                'marks_hundredths' => 0,
                'maximum_hundredths' => 0,
                'assessment_count' => 0,
            ];

            $groups[$key]['marks_hundredths'] += $this->hundredths($mark->marks_obtained);
            $groups[$key]['maximum_hundredths'] += $maximumHundredths;
            $groups[$key]['assessment_count']++;
        }

        return collect($groups)
            ->map(function (array $group) use ($scalesBySchool): array {
                $percent = $this->percentage($group['marks_hundredths'], $group['maximum_hundredths']);
                $grade = $this->gradeFor($scalesBySchool->get($group['school_id']), $percent);

                return [
                    'school_id' => $group['school_id'],
                    'school_name' => $group['school_name'],
                    'academic_year_id' => $group['academic_year_id'],
                    'academic_year' => $group['academic_year'],
                    'term_id' => $group['term_id'],
                    'term' => $group['term'],
                    'subject_id' => $group['subject_id'],
                    'subject' => $group['subject'],
                    'marks_obtained' => $this->asDecimal($group['marks_hundredths']),
                    'maximum_marks' => $this->asDecimal($group['maximum_hundredths']),
                    'percentage' => $percent,
                    'grade' => $grade?->grade,
                    'grade_point' => $grade?->grade_point,
                    'assessment_count' => $group['assessment_count'],
                ];
            })
            ->sortBy(fn (array $result): string => sprintf(
                '%010d:%010d:%010d:%s',
                $result['academic_year_id'],
                $result['term_id'] ?? 0,
                $result['subject_id'],
                mb_strtolower($result['subject']),
            ))
            ->values()
            ->all();
    }

    /** @param list<array<string, mixed>> $subjectResults */
    private function groupTermSummaries(array $subjectResults, Collection $scalesBySchool): array
    {
        $groups = [];

        foreach ($subjectResults as $subjectResult) {
            $key = implode(':', [
                $subjectResult['school_id'],
                $subjectResult['academic_year_id'],
                $subjectResult['term_id'] ?? 'none',
            ]);

            $groups[$key] ??= [
                'school_id' => $subjectResult['school_id'],
                'school_name' => $subjectResult['school_name'],
                'academic_year_id' => $subjectResult['academic_year_id'],
                'academic_year' => $subjectResult['academic_year'],
                'term_id' => $subjectResult['term_id'],
                'term' => $subjectResult['term'],
                'marks_hundredths' => 0,
                'maximum_hundredths' => 0,
                'subject_count' => 0,
            ];

            $groups[$key]['marks_hundredths'] += $this->hundredths($subjectResult['marks_obtained']);
            $groups[$key]['maximum_hundredths'] += $this->hundredths($subjectResult['maximum_marks']);
            $groups[$key]['subject_count']++;
        }

        return collect($groups)
            ->map(fn (array $group): array => $this->summaryRow($group, $scalesBySchool->get($group['school_id'])) + [
                'school_id' => $group['school_id'],
                'school_name' => $group['school_name'],
                'academic_year_id' => $group['academic_year_id'],
                'academic_year' => $group['academic_year'],
                'term_id' => $group['term_id'],
                'term' => $group['term'],
            ])
            ->sortBy(fn (array $summary): string => sprintf(
                '%010d:%010d',
                $summary['academic_year_id'],
                $summary['term_id'] ?? 0,
            ))
            ->values()
            ->all();
    }

    /** @param list<array<string, mixed>> $subjectResults */
    private function totalSummary(array $subjectResults, ?GradingScale $scale): array
    {
        $marksHundredths = 0;
        $maximumHundredths = 0;

        foreach ($subjectResults as $subjectResult) {
            $marksHundredths += $this->hundredths($subjectResult['marks_obtained']);
            $maximumHundredths += $this->hundredths($subjectResult['maximum_marks']);
        }

        return $this->summaryRow([
            'marks_hundredths' => $marksHundredths,
            'maximum_hundredths' => $maximumHundredths,
            'subject_count' => count($subjectResults),
        ], $scale) + [
            'subject_count' => count($subjectResults),
        ];
    }

    /** @param array<string, mixed> $group */
    private function summaryRow(array $group, ?GradingScale $scale): array
    {
        $percent = $this->percentage($group['marks_hundredths'], $group['maximum_hundredths']);
        $grade = $this->gradeFor($scale, $percent);

        return [
            'marks_obtained' => $this->asDecimal($group['marks_hundredths']),
            'maximum_marks' => $this->asDecimal($group['maximum_hundredths']),
            'percentage' => $percent,
            'grade' => $grade?->grade,
            'grade_point' => $grade?->grade_point,
            'subject_count' => $group['subject_count'],
        ];
    }

    private function gradeFor(?GradingScale $scale, ?float $percentage): ?GradingScaleItem
    {
        if ($scale === null || $percentage === null) {
            return null;
        }

        return $scale->items->first(function (GradingScaleItem $item) use ($percentage): bool {
            return $percentage >= (float) $item->minimum_percent
                && $percentage <= (float) $item->maximum_percent;
        });
    }

    private function percentage(int $marksHundredths, int $maximumHundredths): ?float
    {
        if ($maximumHundredths <= 0) {
            return null;
        }

        return round(($marksHundredths / $maximumHundredths) * 100, 2, PHP_ROUND_HALF_UP);
    }

    private function hundredths(int|float|string $value): int
    {
        return (int) round((float) $value * 100);
    }

    private function asDecimal(int $hundredths): string
    {
        return number_format($hundredths / 100, 2, '.', '');
    }
}
