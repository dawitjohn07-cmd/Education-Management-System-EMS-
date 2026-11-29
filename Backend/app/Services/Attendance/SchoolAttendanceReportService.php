<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\DB;

class SchoolAttendanceReportService
{
    /**
     * @return array<string, mixed>
     */
    public function summarize(int $schoolId, string $fromDate, string $toDate): array
    {
        $sessions = DB::table('attendance_sessions as sessions')
            ->join('academic_years', 'academic_years.id', '=', 'sessions.academic_year_id')
            ->join('sections', 'sections.id', '=', 'sessions.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->where('sessions.school_id', $schoolId)
            ->where('sessions.status', 'approved')
            ->whereBetween('sessions.attendance_date', [$fromDate, $toDate])
            ->whereColumn('academic_years.school_id', 'sessions.school_id')
            ->whereColumn('school_classes.academic_year_id', 'sessions.academic_year_id')
            ->whereColumn('grade_levels.school_id', 'sessions.school_id')
            ->select([
                'grade_levels.id as grade_id', 'grade_levels.name as grade_name',
                'school_classes.id as class_id', 'school_classes.name as class_name',
                'sections.id as section_id', 'sections.name as section_name', 'sessions.session_type',
            ])
            ->selectRaw('COUNT(DISTINCT sessions.id) as approved_session_count')
            ->groupBy('grade_levels.id', 'grade_levels.name', 'school_classes.id', 'school_classes.name', 'sections.id', 'sections.name', 'sessions.session_type')
            ->get();

        $records = DB::table('attendance_records as records')
            ->join('attendance_sessions as sessions', 'sessions.id', '=', 'records.attendance_session_id')
            ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'records.student_enrollment_id')
            ->join('academic_years', 'academic_years.id', '=', 'sessions.academic_year_id')
            ->join('sections', 'sections.id', '=', 'sessions.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->where('sessions.school_id', $schoolId)
            ->where('sessions.status', 'approved')
            ->whereBetween('sessions.attendance_date', [$fromDate, $toDate])
            ->whereColumn('academic_years.school_id', 'sessions.school_id')
            ->whereColumn('school_classes.academic_year_id', 'sessions.academic_year_id')
            ->whereColumn('enrollments.academic_year_id', 'sessions.academic_year_id')
            ->whereColumn('enrollments.school_class_id', 'school_classes.id')
            ->whereColumn('enrollments.section_id', 'sessions.section_id')
            ->whereColumn('grade_levels.school_id', 'sessions.school_id')
            ->select([
                'grade_levels.id as grade_id', 'grade_levels.name as grade_name',
                'school_classes.id as class_id', 'school_classes.name as class_name',
                'sections.id as section_id', 'sections.name as section_name', 'sessions.session_type', 'records.status',
            ])
            ->selectRaw('COUNT(DISTINCT records.id) as attendance_record_count')
            ->groupBy('grade_levels.id', 'grade_levels.name', 'school_classes.id', 'school_classes.name', 'sections.id', 'sections.name', 'sessions.session_type', 'records.status')
            ->get();

        $statusNames = ['present', 'absent', 'late', 'excused', 'other'];
        $sections = [];
        foreach ($sessions as $session) {
            $key = implode(':', [$session->section_id, $session->session_type]);
            $sections[$key] = [
                'grade' => $session->grade_name,
                'class' => $session->class_name,
                'section' => $session->section_name,
                'session_type' => $session->session_type,
                'approved_session_count' => (int) $session->approved_session_count,
                'attendance_record_count' => 0,
                'records_by_status' => array_fill_keys($statusNames, 0),
            ];
        }

        $currentEnrollments = DB::table('student_enrollments as enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
            ->join('school_classes', 'school_classes.id', '=', 'enrollments.school_class_id')
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->where('academic_years.school_id', $schoolId)
            ->where('academic_years.is_current', true)
            ->where('academic_years.status', 'active')
            ->where('enrollments.status', 'active')
            ->where('students.school_id', $schoolId)
            ->whereColumn('school_classes.academic_year_id', 'academic_years.id')
            ->whereColumn('sections.school_class_id', 'school_classes.id')
            ->whereColumn('grade_levels.school_id', 'academic_years.school_id')
            ->select([
                'grade_levels.id as grade_id', 'grade_levels.name as grade_name',
                'school_classes.id as class_id', 'school_classes.name as class_name',
                'sections.id as section_id', 'sections.name as section_name',
            ])
            ->selectRaw('COUNT(DISTINCT students.id) as student_count')
            ->groupBy('grade_levels.id', 'grade_levels.name', 'school_classes.id', 'school_classes.name', 'sections.id', 'sections.name')
            ->orderBy('grade_levels.name')->orderBy('school_classes.name')->orderBy('sections.name')
            ->get();

        $activeStudentCount = DB::table('student_enrollments as enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
            ->join('school_classes', 'school_classes.id', '=', 'enrollments.school_class_id')
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->where('academic_years.school_id', $schoolId)
            ->where('academic_years.is_current', true)
            ->where('academic_years.status', 'active')
            ->where('enrollments.status', 'active')
            ->where('students.school_id', $schoolId)
            ->where('students.status', 'active')
            ->whereColumn('school_classes.academic_year_id', 'academic_years.id')
            ->whereColumn('sections.school_class_id', 'school_classes.id')
            ->whereColumn('grade_levels.school_id', 'academic_years.school_id')
            ->selectRaw('COUNT(DISTINCT students.id) as student_count')
            ->value('student_count');

        $totals = [
            'approved_session_count' => 0,
            'attendance_record_count' => 0,
        ] + array_fill_keys($statusNames, 0);

        foreach ($records as $record) {
            $key = implode(':', [$record->section_id, $record->session_type]);
            if (! isset($sections[$key])) {
                continue;
            }
            $status = in_array($record->status, $statusNames, true) ? $record->status : 'other';
            $count = (int) $record->attendance_record_count;
            $sections[$key]['attendance_record_count'] += $count;
            $sections[$key]['records_by_status'][$status] += $count;
            $totals['attendance_record_count'] += $count;
            $totals[$status] += $count;
        }

        foreach ($sections as $section) {
            $totals['approved_session_count'] += $section['approved_session_count'];
        }

        return [
            'school_id' => $schoolId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'aggregation' => 'approved attendance sessions and records only; current enrollment is reported separately and is not an attendance rate denominator',
            'current_enrollment' => [
                'student_count' => (int) $activeStudentCount,
                'basis' => 'distinct students with active enrollment in a current active academic year at this school; this is a current snapshot, not an as-of report-date population',
                'sections' => $currentEnrollments->map(fn ($row): array => [
                    'grade' => $row->grade_name,
                    'class' => $row->class_name,
                    'section' => $row->section_name,
                    'student_count' => (int) $row->student_count,
                ])->all(),
            ],
            'totals' => $totals,
            'sections' => array_values($sections),
        ];
    }
}
