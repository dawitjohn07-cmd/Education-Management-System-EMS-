<?php

namespace App\Services\Attendance;

use App\Models\RegionalReportingPeriod;
use App\Models\School;
use App\Models\Term;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RegionalAttendanceReportService
{
    /**
     * Return aggregate attendance counts for approved sessions in a regional reporting period.
     *
     * @param  Builder<School>  $accessibleSchools
     * @param  array{academic_year_id?: int|null, term_id?: int|null, grade?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function summarize(
        RegionalReportingPeriod $period,
        Builder $accessibleSchools,
        ?int $schoolId = null,
        array $filters = [],
    ): array {
        $academicYearId = isset($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null;
        $termId = isset($filters['term_id']) ? (int) $filters['term_id'] : null;
        $grade = isset($filters['grade']) && trim((string) $filters['grade']) !== ''
            ? trim((string) $filters['grade'])
            : null;

        $schools = (clone $accessibleSchools)
            ->where('region_id', $period->region_id)
            ->when($schoolId !== null, fn (Builder $query) => $query->whereKey($schoolId))
            ->orderBy('name')
            ->get(['id', 'name']);
        $schoolIds = $schools->modelKeys();
        $startDate = $period->starts_on->toDateString();
        $endDate = $period->ends_on->toDateString();

        $emptyDateWindow = false;
        if ($termId !== null) {
            $term = Term::query()->find($termId);
            if ($term === null) {
                $emptyDateWindow = true;
            } else {
                $academicYearId ??= (int) $term->academic_year_id;
                $termStart = $term->starts_on->toDateString();
                $termEnd = $term->ends_on->toDateString();
                if ($termStart > $startDate) {
                    $startDate = $termStart;
                }
                if ($termEnd < $endDate) {
                    $endDate = $termEnd;
                }
                if ($startDate > $endDate) {
                    $emptyDateWindow = true;
                }
            }
        }

        $statuses = ['present', 'absent', 'late', 'excused', 'other'];

        $eligibleSectionRows = ($schoolIds === [] || $emptyDateWindow)
            ? collect()
            : DB::table('sections')
                ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
                ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
                ->join('academic_years', 'academic_years.id', '=', 'school_classes.academic_year_id')
                ->whereIn('academic_years.school_id', $schoolIds)
                ->whereColumn('grade_levels.school_id', 'academic_years.school_id')
                ->whereDate('academic_years.starts_on', '<=', $endDate)
                ->whereDate('academic_years.ends_on', '>=', $startDate)
                ->when($academicYearId !== null, fn ($query) => $query->where('academic_years.id', $academicYearId))
                ->when($grade !== null, fn ($query) => $query->where('grade_levels.name', $grade))
                ->select([
                    'academic_years.school_id',
                    'grade_levels.name as grade_name',
                    'grade_levels.sequence as grade_sequence',
                    'sections.id as section_id',
                ])
                ->distinct()
                ->get();

        $eligibleSectionsBySchool = [];
        $eligibleSectionsByGrade = [];
        $allEligibleSections = [];
        $gradeSequences = [];

        foreach ($eligibleSectionRows as $row) {
            $allEligibleSections[(int) $row->section_id] = true;
            $eligibleSectionsBySchool[(int) $row->school_id][(int) $row->section_id] = true;
            $eligibleSectionsByGrade[$row->grade_name][(int) $row->section_id] = true;
            $gradeSequences[$row->grade_name] = min(
                $gradeSequences[$row->grade_name] ?? (int) $row->grade_sequence,
                (int) $row->grade_sequence,
            );
        }

        $sessionRows = ($schoolIds === [] || $emptyDateWindow)
            ? collect()
            : DB::table('attendance_sessions as sessions')
                ->join('academic_years', 'academic_years.id', '=', 'sessions.academic_year_id')
                ->join('sections', 'sections.id', '=', 'sessions.section_id')
                ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
                ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
                ->whereIn('sessions.school_id', $schoolIds)
                ->whereBetween('sessions.attendance_date', [$startDate, $endDate])
                ->whereColumn('academic_years.id', 'sessions.academic_year_id')
                ->whereColumn('academic_years.school_id', 'sessions.school_id')
                ->whereColumn('school_classes.academic_year_id', 'sessions.academic_year_id')
                ->whereColumn('sections.school_class_id', 'school_classes.id')
                ->whereColumn('grade_levels.school_id', 'sessions.school_id')
                ->when($academicYearId !== null, fn ($query) => $query->where('sessions.academic_year_id', $academicYearId))
                ->when($grade !== null, fn ($query) => $query->where('grade_levels.name', $grade))
                ->select([
                    'sessions.id',
                    'sessions.school_id',
                    'sessions.section_id',
                    'sessions.status',
                    'sessions.attendance_date',
                    'grade_levels.name as grade_name',
                    'grade_levels.sequence as grade_sequence',
                ])
                ->get();

        $approvedSessionsBySchool = [];
        $approvedSectionsBySchool = [];
        $nonApprovedBySchool = [];
        $nonApprovedTotals = ['draft' => 0, 'submitted' => 0, 'rejected' => 0, 'total' => 0];
        $approvedSessionsByGrade = [];
        $approvedSectionsByGrade = [];
        $approvedSessionsByDate = [];
        $approvedSectionsAll = [];

        foreach ($sessionRows as $session) {
            $gradeName = (string) $session->grade_name;
            $gradeSequences[$gradeName] = min(
                $gradeSequences[$gradeName] ?? (int) $session->grade_sequence,
                (int) $session->grade_sequence,
            );
            $sid = (int) $session->school_id;
            if ($session->status !== 'approved') {
                $bucket = in_array($session->status, ['draft', 'submitted', 'rejected'], true)
                    ? $session->status
                    : 'draft';
                $nonApprovedTotals[$bucket]++;
                $nonApprovedTotals['total']++;
                $nonApprovedBySchool[$sid] = ($nonApprovedBySchool[$sid] ?? 0) + 1;

                continue;
            }

            $approvedSessionsBySchool[$sid] = ($approvedSessionsBySchool[$sid] ?? 0) + 1;
            $approvedSectionsBySchool[$sid][(int) $session->section_id] = true;
            $approvedSectionsAll[(int) $session->section_id] = true;

            $approvedSessionsByGrade[$gradeName] = ($approvedSessionsByGrade[$gradeName] ?? 0) + 1;
            $approvedSectionsByGrade[$gradeName][(int) $session->section_id] = true;

            $dateKey = substr((string) $session->attendance_date, 0, 10);
            $approvedSessionsByDate[$dateKey] = ($approvedSessionsByDate[$dateKey] ?? 0) + 1;
        }

        $recordRows = ($schoolIds === [] || $emptyDateWindow)
            ? collect()
            : DB::table('attendance_records as records')
                ->join('attendance_sessions as sessions', 'sessions.id', '=', 'records.attendance_session_id')
                ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'records.student_enrollment_id')
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->join('academic_years as academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
                ->join('sections', 'sections.id', '=', 'enrollments.section_id')
                ->join('school_classes', 'school_classes.id', '=', 'enrollments.school_class_id')
                ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
                ->whereIn('sessions.school_id', $schoolIds)
                ->where('sessions.status', 'approved')
                ->whereBetween('sessions.attendance_date', [$startDate, $endDate])
                ->whereNull('students.deleted_at')
                ->whereColumn('sessions.academic_year_id', 'enrollments.academic_year_id')
                ->whereColumn('sessions.section_id', 'enrollments.section_id')
                ->whereColumn('sections.school_class_id', 'enrollments.school_class_id')
                ->whereColumn('school_classes.academic_year_id', 'enrollments.academic_year_id')
                ->whereColumn('academic_years.school_id', 'sessions.school_id')
                ->whereColumn('grade_levels.school_id', 'sessions.school_id')
                ->when($academicYearId !== null, fn ($query) => $query->where('sessions.academic_year_id', $academicYearId))
                ->when($grade !== null, fn ($query) => $query->where('grade_levels.name', $grade))
                ->select([
                    'sessions.school_id',
                    'sessions.attendance_date',
                    'grade_levels.name as grade_name',
                    'records.status',
                ])
                ->selectRaw('COUNT(*) as record_count')
                ->groupBy('sessions.school_id', 'sessions.attendance_date', 'grade_levels.name', 'records.status')
                ->get();

        $countsBySchool = [];
        $countsByGrade = [];
        $countsByDate = [];

        foreach ($recordRows as $row) {
            $status = in_array($row->status, $statuses, true) ? $row->status : 'other';
            $count = (int) $row->record_count;
            $sid = (int) $row->school_id;
            $gradeName = (string) $row->grade_name;
            $dateKey = substr((string) $row->attendance_date, 0, 10);

            $countsBySchool[$sid][$status] = ($countsBySchool[$sid][$status] ?? 0) + $count;
            $countsByGrade[$gradeName][$status] = ($countsByGrade[$gradeName][$status] ?? 0) + $count;
            $countsByDate[$dateKey][$status] = ($countsByDate[$dateKey][$status] ?? 0) + $count;
        }

        $schoolSummaries = [];
        $regionalStatuses = array_fill_keys($statuses, 0);
        $regionalSessionCount = 0;
        $schoolsWithApprovedSessions = 0;

        foreach ($schools as $school) {
            $statusCounts = array_replace(array_fill_keys($statuses, 0), $countsBySchool[$school->id] ?? []);
            $sessionCount = (int) ($approvedSessionsBySchool[$school->id] ?? 0);
            $recordTotal = array_sum($statusCounts);
            $regionalSessionCount += $sessionCount;
            if ($sessionCount > 0) {
                $schoolsWithApprovedSessions++;
            }

            foreach ($statuses as $status) {
                $regionalStatuses[$status] += $statusCounts[$status];
            }

            $schoolSummaries[] = [
                'school_id' => (int) $school->id,
                'school_name' => $school->name,
                'approved_session_count' => $sessionCount,
                'attendance_record_count' => $recordTotal,
                'eligible_section_count' => count($eligibleSectionsBySchool[$school->id] ?? []),
                'sections_with_approved_sessions' => count($approvedSectionsBySchool[$school->id] ?? []),
                'non_approved_session_count' => (int) ($nonApprovedBySchool[$school->id] ?? 0),
                'present_share_percent' => $recordTotal > 0 ? round($statusCounts['present'] / $recordTotal * 100, 2, PHP_ROUND_HALF_UP) : null,
                'records_by_status' => $statusCounts,
            ];
        }

        $allGradeNames = array_unique(array_merge(
            array_keys($eligibleSectionsByGrade),
            array_keys($approvedSessionsByGrade),
            array_keys($countsByGrade),
        ));
        usort($allGradeNames, fn (string $a, string $b): int => [
            $gradeSequences[$a] ?? 999,
            $a,
        ] <=> [
            $gradeSequences[$b] ?? 999,
            $b,
        ]);

        $byGrade = [];
        foreach ($allGradeNames as $gradeName) {
            $statusCounts = array_replace(array_fill_keys($statuses, 0), $countsByGrade[$gradeName] ?? []);
            $recordTotal = array_sum($statusCounts);
            $byGrade[] = [
                'grade_name' => $gradeName,
                'sequence' => (int) ($gradeSequences[$gradeName] ?? 0),
                'approved_session_count' => (int) ($approvedSessionsByGrade[$gradeName] ?? 0),
                'attendance_record_count' => $recordTotal,
                'eligible_section_count' => count($eligibleSectionsByGrade[$gradeName] ?? []),
                'sections_with_approved_sessions' => count($approvedSectionsByGrade[$gradeName] ?? []),
                'present_share_percent' => $recordTotal > 0 ? round($statusCounts['present'] / $recordTotal * 100, 2, PHP_ROUND_HALF_UP) : null,
                'records_by_status' => $statusCounts,
            ];
        }

        $allDates = array_unique(array_merge(array_keys($approvedSessionsByDate), array_keys($countsByDate)));
        sort($allDates);
        $trendByDate = [];
        foreach ($allDates as $dateKey) {
            $statusCounts = array_replace(array_fill_keys($statuses, 0), $countsByDate[$dateKey] ?? []);
            $recordTotal = array_sum($statusCounts);
            $trendByDate[] = [
                'date' => $dateKey,
                'approved_session_count' => (int) ($approvedSessionsByDate[$dateKey] ?? 0),
                'attendance_record_count' => $recordTotal,
                'present' => $statusCounts['present'],
                'absent' => $statusCounts['absent'],
                'late' => $statusCounts['late'],
                'excused' => $statusCounts['excused'],
                'other' => $statusCounts['other'],
                'present_share_percent' => $recordTotal > 0 ? round($statusCounts['present'] / $recordTotal * 100, 2, PHP_ROUND_HALF_UP) : null,
            ];
        }

        $eligibleCount = count($allEligibleSections);
        $coveredSectionsCount = count($approvedSectionsAll);

        return [
            'period' => [
                'id' => (int) $period->id,
                'label' => $period->label,
                'starts_on' => $period->starts_on->toDateString(),
                'ends_on' => $period->ends_on->toDateString(),
            ],
            'effective_window' => [
                'starts_on' => $emptyDateWindow ? null : $startDate,
                'ends_on' => $emptyDateWindow ? null : $endDate,
            ],
            'scope' => $schoolId === null ? 'region' : 'school',
            'aggregation' => 'approved sessions only; counts are attendance records, not distinct students or attendance rates',
            'coverage' => [
                'total_schools_in_scope' => $schools->count(),
                'schools_with_approved_sessions' => $schoolsWithApprovedSessions,
                'eligible_section_count' => $eligibleCount,
                'sections_with_approved_sessions' => $coveredSectionsCount,
                'section_coverage_percent' => $eligibleCount > 0 ? round($coveredSectionsCount / $eligibleCount * 100, 2, PHP_ROUND_HALF_UP) : null,
                'non_approved_sessions' => $nonApprovedTotals,
                'coverage_note' => 'Only Director-approved sessions are included. Sections without approved sessions or with draft, submitted, or rejected sessions are shown separately so missing attendance is never mistaken for 100% attendance.',
            ],
            'totals' => [
                'approved_session_count' => $regionalSessionCount,
                'attendance_record_count' => array_sum($regionalStatuses),
                'present_share_percent' => array_sum($regionalStatuses) > 0
                    ? round($regionalStatuses['present'] / array_sum($regionalStatuses) * 100, 2, PHP_ROUND_HALF_UP)
                    : null,
                'records_by_status' => $regionalStatuses,
            ],
            'schools' => $schoolSummaries,
            'by_grade' => $byGrade,
            'trend_by_date' => $trendByDate,
        ];
    }
}
