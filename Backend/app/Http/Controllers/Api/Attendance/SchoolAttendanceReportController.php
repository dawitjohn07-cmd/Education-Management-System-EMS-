<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\User;
use App\Services\Attendance\SchoolAttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchoolAttendanceReportController extends Controller
{
    public function summary(Request $request, SchoolAttendanceReportService $reportService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Attendance reports are not available to record officers.');
        $filters = $this->validatedFilters($request);
        Gate::authorize('viewReports', [Assessment::class, (int) $filters['school_id']]);

        return response()->json(['data' => $reportService->summarize(
            (int) $filters['school_id'],
            $filters['from_date'],
            $filters['to_date'],
        )]);
    }

    public function export(Request $request, SchoolAttendanceReportService $reportService): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Attendance reports are not available to record officers.');
        $filters = $this->validatedFilters($request);
        Gate::authorize('viewReports', [Assessment::class, (int) $filters['school_id']]);
        $report = $reportService->summarize(
            (int) $filters['school_id'],
            $filters['from_date'],
            $filters['to_date'],
        );

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Scope', 'From date', 'To date', 'Grade', 'Class', 'Section', 'Session type', 'Approved sessions', 'Attendance records', 'Present', 'Absent', 'Late', 'Excused', 'Other']);
            fputcsv($output, [
                'School total', $report['from_date'], $report['to_date'], '', '', '', '',
                $report['totals']['approved_session_count'], $report['totals']['attendance_record_count'], $report['totals']['present'],
                $report['totals']['absent'], $report['totals']['late'], $report['totals']['excused'], $report['totals']['other'],
            ]);
            fputcsv($output, ['Current enrollment total', '', '', '', '', '', '', '', $report['current_enrollment']['student_count'], '', '', '', '', '']);
            foreach ($report['current_enrollment']['sections'] as $enrollment) {
                fputcsv($output, [
                    'Current enrollment', '', '', $enrollment['grade'], $enrollment['class'], $enrollment['section'], '', '',
                    $enrollment['student_count'], '', '', '', '', '',
                ]);
            }
            foreach ($report['sections'] as $section) {
                fputcsv($output, [
                    'Section', $report['from_date'], $report['to_date'], $section['grade'], $section['class'], $section['section'], $section['session_type'],
                    $section['approved_session_count'], $section['attendance_record_count'],
                    $section['records_by_status']['present'], $section['records_by_status']['absent'],
                    $section['records_by_status']['late'], $section['records_by_status']['excused'],
                    $section['records_by_status']['other'],
                ]);
            }
            fclose($output);
        }, 'ems-school-attendance-summary.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{school_id: string, from_date: string, to_date: string} */
    private function validatedFilters(Request $request): array
    {
        $today = CarbonImmutable::now((string) config('app.timezone', 'Africa/Addis_Ababa'))->toDateString();

        return $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'from_date' => ['required', 'date_format:Y-m-d', "before_or_equal:{$today}"],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date', "before_or_equal:{$today}"],
        ]);
    }
}
