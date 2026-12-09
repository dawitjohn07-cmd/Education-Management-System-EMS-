<?php

namespace App\Services\Assessments;

use App\Models\AssessmentMark;
use App\Models\FinalSubjectResultEntry;
use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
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

        $finalEntries = FinalSubjectResultEntry::query()
            ->select('final_subject_result_entries.*')
            ->join('final_subject_results as fsr', 'fsr.id', '=', 'final_subject_result_entries.final_subject_result_id')
            ->where('final_subject_result_entries.student_id', $student->id)
            ->where('fsr.published_revision', '>', 0)
            ->whereColumn('final_subject_result_entries.revision', 'fsr.published_revision')
            ->when($termId !== null, fn (Builder $query) => $query->where('fsr.term_id', $termId))
            ->when($academicYearId !== null, fn (Builder $query) => $query->where('fsr.academic_year_id', $academicYearId))
            ->with([
                'finalSubjectResult.school:id,name',
                'finalSubjectResult.academicYear:id,name',
                'finalSubjectResult.term:id,name',
                'finalSubjectResult.section:id,name',
                'finalSubjectResult.subject:id,name,code',
            ])
            ->get();

        $finalSchoolIds = $finalEntries
            ->toBase()
            ->map(fn (FinalSubjectResultEntry $entry): int => (int) $entry->finalSubjectResult->school_id)
            ->unique()
            ->values();
        $assessmentSchoolIds = $resultMarks
            ->toBase()
            ->map(fn (AssessmentMark $mark): int => (int) $mark->assessment->school_id)
            ->unique()
            ->values();
        $resultSchoolIds = $finalSchoolIds->isNotEmpty() ? $finalSchoolIds : $assessmentSchoolIds;
        $scaleSchoolIds = $finalSchoolIds->concat($assessmentSchoolIds)->concat([(int) $student->school_id])->unique()->values();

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
        $overallScale = $finalSchoolIds->count() === 1
            ? $scalesBySchool->get($finalSchoolIds->first())
            : ($finalSchoolIds->isEmpty() ? $scale : null);

        $assessmentRows = $resultMarks
            ->map(fn (AssessmentMark $mark): array => $this->assessmentRow($mark))
            ->values();

        // Published results come strictly from Director-published final subject results (never directly from individual assessments or assignments).
        $subjectResults = $this->formatPublishedSubjectResults($finalEntries, $scalesBySchool);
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

    /**
     * @param  Collection<int, FinalSubjectResultEntry>  $entries
     * @param  Collection<int, GradingScale>  $scalesBySchool
     * @return list<array<string, mixed>>
     */
    private function formatPublishedSubjectResults(Collection $entries, Collection $scalesBySchool): array
    {
        return $entries
            ->groupBy(function (FinalSubjectResultEntry $entry): string {
                $final = $entry->finalSubjectResult;

                return implode(':', [
                    $final->school_id,
                    $final->academic_year_id,
                    $final->term_id,
                    $final->subject_id,
                ]);
            })
            ->map(function (Collection $groupedEntries) use ($scalesBySchool): array {
                /** @var FinalSubjectResultEntry $entry */
                $entry = $groupedEntries
                    ->sortByDesc(fn (FinalSubjectResultEntry $item): int => (int) ($item->finalSubjectResult->published_at?->getTimestamp() ?? $item->id))
                    ->first();
                $final = $entry->finalSubjectResult;
                $hasNoGradedMarks = (bool) $entry->has_no_graded_marks || $entry->maximum_marks === null || (float) $entry->maximum_marks <= 0;

                $earnedHundredths = $hasNoGradedMarks ? 0 : $this->hundredths($entry->earned_marks ?? 0);
                $maximumHundredths = $hasNoGradedMarks ? 0 : $this->hundredths($entry->maximum_marks ?? 0);
                $percent = $hasNoGradedMarks ? null : $this->percentage($earnedHundredths, $maximumHundredths);

                $breakdown = is_array($entry->breakdown) ? $entry->breakdown : [];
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
                $isProvisional = $isIncomplete && ! $hasNoGradedMarks;

                $schoolScale = $scalesBySchool->get((int) $final->school_id);
                if ($isIncomplete) {
                    $grade = 'I';
                    $gradePoint = null;
                    $gradeLabel = 'I — Incomplete';
                } elseif ($entry->grading_scale_id !== null) {
                    $grade = $entry->grade;
                    $gradePoint = $entry->grade_point;
                    $gradeLabel = $grade;
                } else {
                    $scaleItem = $this->gradeFor($schoolScale, $percent);
                    $grade = $scaleItem?->grade;
                    $gradePoint = $scaleItem?->grade_point;
                    $gradeLabel = $grade;
                }

                return [
                    'final_subject_result_id' => (int) $final->id,
                    'published_revision' => (int) $final->published_revision,
                    'school_id' => (int) $final->school_id,
                    'school_name' => $final->school->name,
                    'academic_year_id' => (int) $final->academic_year_id,
                    'academic_year' => $final->academicYear->name,
                    'term_id' => (int) $final->term_id,
                    'term' => $final->term->name,
                    'section_id' => (int) $final->section_id,
                    'section' => $final->section?->name,
                    'subject_id' => (int) $final->subject_id,
                    'subject' => $final->subject->name,
                    'marks_obtained' => $hasNoGradedMarks ? null : $this->asDecimal($earnedHundredths),
                    'maximum_marks' => $hasNoGradedMarks ? null : $this->asDecimal($maximumHundredths),
                    'percentage' => $percent,
                    'grade' => $grade,
                    'grade_point' => $gradePoint,
                    'grade_label' => $gradeLabel,
                    'is_incomplete' => $isIncomplete,
                    'is_provisional' => $isProvisional,
                    'incomplete_assignments' => $incompleteAssignments,
                    'has_no_graded_marks' => $hasNoGradedMarks,
                    'assessment_count' => (int) $entry->assessment_count,
                    'absent_assessment_count' => (int) $entry->absent_assessment_count,
                    'assignment_count' => (int) $entry->assignment_count,
                    'published_at' => $final->published_at?->toIso8601String(),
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
        $incompleteKeys = [];

        foreach ($subjectResults as $subjectResult) {
            $key = implode(':', [
                $subjectResult['school_id'],
                $subjectResult['academic_year_id'],
                $subjectResult['term_id'] ?? 'none',
            ]);

            if ($subjectResult['is_incomplete'] ?? false) {
                $incompleteKeys[$key] = true;
            }

            if (($subjectResult['has_no_graded_marks'] ?? false) || $subjectResult['maximum_marks'] === null) {
                continue;
            }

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
                'has_incomplete' => false,
            ];

            $groups[$key]['marks_hundredths'] += $this->hundredths($subjectResult['marks_obtained']);
            $groups[$key]['maximum_hundredths'] += $this->hundredths($subjectResult['maximum_marks']);
            $groups[$key]['subject_count']++;
            $groups[$key]['has_incomplete'] = $groups[$key]['has_incomplete'] || ($incompleteKeys[$key] ?? false);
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
        $gradedSubjectCount = 0;
        $hasIncomplete = false;

        foreach ($subjectResults as $subjectResult) {
            if ($subjectResult['is_incomplete'] ?? false) {
                $hasIncomplete = true;
            }
            if (($subjectResult['has_no_graded_marks'] ?? false) || $subjectResult['maximum_marks'] === null) {
                continue;
            }
            $marksHundredths += $this->hundredths($subjectResult['marks_obtained']);
            $maximumHundredths += $this->hundredths($subjectResult['maximum_marks']);
            $gradedSubjectCount++;
        }

        return $this->summaryRow([
            'marks_hundredths' => $marksHundredths,
            'maximum_hundredths' => $maximumHundredths,
            'subject_count' => $gradedSubjectCount,
            'has_incomplete' => $hasIncomplete,
        ], $scale) + [
            'subject_count' => $gradedSubjectCount,
        ];
    }

    /** @param array<string, mixed> $group */
    private function summaryRow(array $group, ?GradingScale $scale): array
    {
        $percent = $this->percentage($group['marks_hundredths'], $group['maximum_hundredths']);
        $hasIncomplete = (bool) ($group['has_incomplete'] ?? false);
        $grade = $hasIncomplete ? null : $this->gradeFor($scale, $percent);

        return [
            'marks_obtained' => $this->asDecimal($group['marks_hundredths']),
            'maximum_marks' => $this->asDecimal($group['maximum_hundredths']),
            'percentage' => $percent,
            'grade' => $grade?->grade,
            'grade_point' => $grade?->grade_point,
            'is_provisional' => $hasIncomplete && $percent !== null,
            'has_incomplete' => $hasIncomplete,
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

        if ($marksHundredths <= 0) {
            return 0.0;
        }

        if ($marksHundredths >= $maximumHundredths) {
            return 100.0;
        }

        $basisPoints = intdiv($marksHundredths * 20000 + $maximumHundredths, 2 * $maximumHundredths);

        return min(100.0, $basisPoints / 100);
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
