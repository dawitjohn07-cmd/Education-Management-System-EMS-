<?php

namespace App\Services\Attendance;

use App\Models\RegionalReportingPeriod;
use App\Models\School;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RegionalAttendanceReportService
{
    /**
     * Return aggregate attendance counts for approved sessions in a regional reporting period.
     *
     * @param  Builder<School>  $accessibleSchools
     * @return array<string, mixed>
     */
    public function summarize(RegionalReportingPeriod $period, Builder $accessibleSchools, ?int $schoolId = null): array
    {
        $schools = (clone $accessibleSchools)
            ->where('region_id', $period->region_id)
            ->when($schoolId !== null, fn (Builder $query) => $query->whereKey($schoolId))
            ->orderBy('name')
            ->get(['id', 'name']);
        $schoolIds = $schools->modelKeys();
        $startDate = $period->starts_on->toDateString();
        $endDate = $period->ends_on->toDateString();

        $sessionCounts = DB::table('attendance_sessions as sessions')
            ->join('academic_years', 'academic_years.id', '=', 'sessions.academic_year_id')
            ->join('sections', 'sections.id', '=', 'sessions.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->whereIn('sessions.school_id', $schoolIds)
            ->where('sessions.status', 'approved')
            ->whereBetween('sessions.attendance_date', [$startDate, $endDate])
            ->whereColumn('academic_years.id', 'sessions.academic_year_id')
            ->whereColumn('academic_years.school_id', 'sessions.school_id')
            ->whereColumn('school_classes.academic_year_id', 'sessions.academic_year_id')
            ->whereColumn('sections.school_class_id', 'school_classes.id')
            ->whereColumn('grade_levels.school_id', 'sessions.school_id')
            ->select('sessions.school_id')
            ->selectRaw('COUNT(*) as approved_session_count')
            ->groupBy('sessions.school_id')
            ->get()
            ->keyBy('school_id');

        $recordCounts = DB::table('attendance_records as records')
            ->join('attendance_sessions as sessions', 'sessions.id', '=', 'records.attendance_session_id')
            ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'records.student_enrollment_id')
            ->join('academic_years as academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'enrollments.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->whereIn('sessions.school_id', $schoolIds)
            ->where('sessions.status', 'approved')
            ->whereBetween('sessions.attendance_date', [$startDate, $endDate])
            ->whereColumn('sessions.academic_year_id', 'enrollments.academic_year_id')
            ->whereColumn('sessions.section_id', 'enrollments.section_id')
            ->whereColumn('sections.school_class_id', 'enrollments.school_class_id')
            ->whereColumn('school_classes.academic_year_id', 'enrollments.academic_year_id')
            ->whereColumn('academic_years.school_id', 'sessions.school_id')
            ->whereColumn('grade_levels.school_id', 'sessions.school_id')
            ->select(['sessions.school_id', 'records.status'])
            ->selectRaw('COUNT(*) as record_count')
            ->groupBy('sessions.school_id', 'records.status')
            ->get();

        $statuses = ['present', 'absent', 'late', 'excused', 'other'];
        $countsBySchool = [];
        foreach ($recordCounts as $row) {
            $status = in_array($row->status, $statuses, true) ? $row->status : 'other';
            $countsBySchool[$row->school_id][$status] = (int) $row->record_count;
        }

        $schoolSummaries = [];
        $regionalStatuses = array_fill_keys($statuses, 0);
        $regionalSessionCount = 0;

        foreach ($schools as $school) {
            $statusCounts = array_replace(array_fill_keys($statuses, 0), $countsBySchool[$school->id] ?? []);
            $sessionCount = (int) ($sessionCounts->get($school->id)?->approved_session_count ?? 0);
            $regionalSessionCount += $sessionCount;

            foreach ($statuses as $status) {
                $regionalStatuses[$status] += $statusCounts[$status];
            }

            $schoolSummaries[] = [
                'school_id' => (int) $school->id,
                'school_name' => $school->name,
                'approved_session_count' => $sessionCount,
                'attendance_record_count' => array_sum($statusCounts),
                'records_by_status' => $statusCounts,
            ];
        }

        return [
            'period' => [
                'id' => (int) $period->id,
                'label' => $period->label,
                'starts_on' => $startDate,
                'ends_on' => $endDate,
            ],
            'scope' => $schoolId === null ? 'region' : 'school',
            'aggregation' => 'approved sessions only; counts are attendance records, not distinct students or attendance rates',
            'totals' => [
                'approved_session_count' => $regionalSessionCount,
                'attendance_record_count' => array_sum($regionalStatuses),
                'records_by_status' => $regionalStatuses,
            ],
            'schools' => $schoolSummaries,
        ];
    }
}
