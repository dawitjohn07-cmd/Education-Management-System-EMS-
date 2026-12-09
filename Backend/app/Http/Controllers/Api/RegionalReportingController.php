<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\EducationOfficer;
use App\Models\RegionalReportingAuditEvent;
use App\Models\RegionalReportingPeriod;
use App\Models\RegionalSubject;
use App\Models\School;
use App\Models\SchoolTermReportingPeriod;
use App\Models\StudentEnrollment;
use App\Models\StudentMobilityRequest;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\Attendance\RegionalAttendanceReportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegionalReportingController extends Controller
{
    public function periods(Request $request): JsonResponse
    {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewAny', RegionalReportingPeriod::class);
        $regions = $this->accessibleRegionIds($user);
        $periods = RegionalReportingPeriod::query()
            ->whereIn('region_id', $regions)
            ->with('region:id,name')
            ->orderByDesc('starts_on')
            ->get();

        $regionRows = DB::table('regions')->whereIn('id', $regions)->orderBy('name')->get(['id', 'name']);
        $schools = $this->accessibleSchools($user)
            ->orderBy('name')
            ->get(['id', 'name', 'region_id'])
            ->map(fn (School $school): array => [
                'id' => (int) $school->id,
                'name' => $school->name,
                'region_id' => (int) $school->region_id,
            ])
            ->values();
        $officer = $user->educationOfficerProfile;
        $accessLevel = $user->hasRole('director') && ! $user->hasRole('education_officer')
            ? 'director'
            : (string) ($officer?->access_level ?? 'school');

        return response()->json(['data' => [
            'periods' => $periods->map(fn (RegionalReportingPeriod $period): array => $this->periodPayload($period)),
            'regions' => $regionRows,
            'schools' => $schools,
            'access_level' => $accessLevel,
            'can_manage' => $user->hasRole('education_officer')
                && $user->hasPermissionTo('regional_periods.manage')
                && $officer instanceof EducationOfficer
                && in_array($officer->access_level, ['regional', 'global'], true),
        ]]);
    }

    public function storePeriod(Request $request): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user(), manage: true);
        $validated = $request->validate([
            'region_id' => ['required', 'integer', 'exists:regions,id'],
            'label' => ['required', 'string', 'max:120', Rule::unique('regional_reporting_periods')->where(fn ($query) => $query
                ->where('region_id', $request->integer('region_id'))
                ->where('starts_on', $request->input('starts_on'))
                ->where('ends_on', $request->input('ends_on')))],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ]);
        Gate::authorize('create', [RegionalReportingPeriod::class, (int) $validated['region_id']]);
        $officer = $user->educationOfficerProfile;
        abort_unless($this->accessibleRegionIds($user)->contains((int) $validated['region_id']), 404);

        $period = DB::transaction(function () use ($validated, $user): RegionalReportingPeriod {
            $period = RegionalReportingPeriod::query()->create($validated + [
                'created_by' => $user->id,
                'status' => 'active',
            ]);
            $this->audit($user, (int) $period->region_id, 'period.created', null, $this->periodSnapshot($period), $period);

            return $period;
        });

        return response()->json(['data' => $this->periodPayload($period->load('region:id,name'))], 201);
    }

    public function updatePeriod(Request $request, RegionalReportingPeriod $period): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user(), manage: true);
        Gate::authorize('update', $period);
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:120', Rule::unique('regional_reporting_periods')->ignore($period->id)->where(fn ($query) => $query
                ->where('region_id', $period->region_id)
                ->where('starts_on', $request->input('starts_on'))
                ->where('ends_on', $request->input('ends_on')))],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ]);

        DB::transaction(function () use ($user, $period, $validated): void {
            $lockedPeriod = RegionalReportingPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedPeriod->status === 'archived', 409, 'Archived reporting periods are immutable.');
            $old = $this->periodSnapshot($lockedPeriod);
            $lockedPeriod->update($validated);
            $this->audit($user, (int) $lockedPeriod->region_id, $validated['status'] === 'archived' ? 'period.archived' : 'period.updated', $old, $this->periodSnapshot($lockedPeriod), $lockedPeriod);
        });

        return response()->json(['data' => $this->periodPayload($period->fresh()->load('region:id,name'))]);
    }

    public function mappingOptions(Request $request, School $school): JsonResponse
    {
        $user = $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolTerms', [RegionalReportingPeriod::class, $school]);
        $years = AcademicYear::query()->where('school_id', $school->id)->with(['terms.reportingPeriodMapping.regionalPeriod'])
            ->orderByDesc('starts_on')->get();
        $periods = RegionalReportingPeriod::query()->where('region_id', $school->region_id)->where('status', 'active')->with('region:id,name')
            ->orderByDesc('starts_on')->get()->map(fn (RegionalReportingPeriod $period): array => $this->periodPayload($period));

        return response()->json(['data' => ['school' => $school->only(['id', 'name', 'region_id']), 'academic_years' => $years, 'regional_periods' => $periods]]);
    }

    public function mapTerm(Request $request, School $school, Term $term): JsonResponse
    {
        $user = $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolTerms', [RegionalReportingPeriod::class, $school]);
        $year = AcademicYear::query()->whereKey($term->academic_year_id)->where('school_id', $school->id)->firstOrFail();
        $requestedPeriodId = $request->integer('regional_reporting_period_id');
        $requestedPeriod = $requestedPeriodId > 0 ? RegionalReportingPeriod::query()->find($requestedPeriodId) : null;
        if ($requestedPeriod !== null) {
            Gate::authorize('mapSchoolTerms', [RegionalReportingPeriod::class, $school, $requestedPeriod]);
        }
        $validated = $request->validate(['regional_reporting_period_id' => ['required', 'integer', Rule::exists('regional_reporting_periods', 'id')->where('status', 'active')]]);
        $period = RegionalReportingPeriod::query()->whereKey($validated['regional_reporting_period_id'])->where('region_id', $school->region_id)->where('status', 'active')->firstOrFail();

        $mapping = DB::transaction(function () use ($user, $school, $term, $year, $period): SchoolTermReportingPeriod {
            Term::query()->whereKey($term->id)->lockForUpdate()->firstOrFail();
            $mapping = SchoolTermReportingPeriod::query()->where('term_id', $term->id)->lockForUpdate()->first();
            if ($mapping !== null) {
                abort_if($mapping->regionalPeriod()->where('status', 'archived')->exists(), 409, 'School terms mapped to archived reporting periods cannot be changed.');
            }
            $old = $mapping === null ? null : $this->mappingSnapshot($mapping);
            $mapping ??= new SchoolTermReportingPeriod;
            $mapping->fill([
                'term_id' => $term->id,
                'academic_year_id' => $year->id,
                'school_id' => $school->id,
                'region_id' => $school->region_id,
                'regional_reporting_period_id' => $period->id,
                'mapped_by' => $user->id,
            ])->save();
            $this->audit($user, (int) $school->region_id, $old === null ? 'school_term.mapped' : 'school_term.remapped', $old, $this->mappingSnapshot($mapping), $period, $school, $year, $term);

            return $mapping;
        });

        return response()->json(['data' => $mapping->load(['term', 'regionalPeriod'])]);
    }

    public function removeTermMapping(Request $request, School $school, Term $term): JsonResponse
    {
        $user = $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolTerms', [RegionalReportingPeriod::class, $school]);
        AcademicYear::query()->whereKey($term->academic_year_id)->where('school_id', $school->id)->firstOrFail();
        $mapping = SchoolTermReportingPeriod::query()->where('term_id', $term->id)->where('school_id', $school->id)->firstOrFail();
        abort_if($mapping->regionalPeriod()->where('status', 'archived')->exists(), 409, 'Mappings for archived reporting periods cannot be removed.');

        DB::transaction(function () use ($user, $school, $term, $mapping): void {
            $old = $this->mappingSnapshot($mapping);
            $this->audit($user, (int) $school->region_id, 'school_term.unmapped', $old, null, $mapping->regionalPeriod, $school, $term->academicYear, $term);
            $mapping->delete();
        });

        return response()->json(['message' => 'School term mapping removed.']);
    }

    public function unmappedTerms(Request $request, RegionalReportingPeriod $period): JsonResponse
    {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewRegionalReport', $period);
        $schoolIds = $this->accessibleSchools($user)
            ->where('region_id', $period->region_id)
            ->select('id');
        $terms = Term::query()->whereHas('academicYear', fn (Builder $query) => $query->whereIn('school_id', $schoolIds))
            ->whereDoesntHave('reportingPeriodMapping')
            ->with('academicYear.school:id,name,region_id')
            ->orderBy('academic_year_id')->orderBy('sequence')->get()
            ->map(fn (Term $term): array => ['id' => $term->id, 'name' => $term->name, 'sequence' => $term->sequence,
                'academic_year' => ['id' => $term->academicYear->id, 'name' => $term->academicYear->name],
                'school' => ['id' => $term->academicYear->school->id, 'name' => $term->academicYear->school->name],
                'exclusion_reason' => 'not included: period not mapped']);

        return response()->json(['data' => $terms]);
    }

    public function mappingStatus(Request $request, School $school): JsonResponse
    {
        $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolTerms', [RegionalReportingPeriod::class, $school]);
        $terms = Term::query()->whereHas('academicYear', fn (Builder $query) => $query->where('school_id', $school->id))
            ->with(['academicYear:id,school_id,name', 'reportingPeriodMapping.regionalPeriod:id,region_id,label,starts_on,ends_on,status'])
            ->orderBy('academic_year_id')->orderBy('sequence')->get();

        return response()->json(['data' => $terms->map(fn (Term $term): array => [
            'term_id' => $term->id, 'term' => $term->name, 'academic_year' => $term->academicYear->name,
            'regional_period' => $term->reportingPeriodMapping?->regionalPeriod,
            'status' => $term->reportingPeriodMapping === null ? 'unmapped' : 'mapped',
        ])]);
    }

    public function trends(Request $request, RegionalAttendanceReportService $attendanceReportService): JsonResponse
    {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewAny', RegionalReportingPeriod::class);

        $accessibleRegionIds = $this->accessibleRegionIds($user);
        $regionId = $request->filled('region_id') ? $request->integer('region_id') : null;
        if ($regionId !== null) {
            abort_unless($accessibleRegionIds->contains($regionId), 404);
        }

        $schoolId = $request->filled('school_id') ? $request->integer('school_id') : null;
        if ($schoolId !== null) {
            $school = $this->accessibleSchools($user)
                ->when($regionId !== null, fn (Builder $query) => $query->where('region_id', $regionId))
                ->whereKey($schoolId)
                ->first();
            abort_unless($school !== null, 404);
            $regionId ??= (int) $school->region_id;
        }

        $grade = $request->filled('grade') ? trim((string) $request->input('grade')) : null;
        if ($grade === '') {
            $grade = null;
        }

        $regionalSubjectId = $request->filled('regional_subject_id') ? $request->integer('regional_subject_id') : null;
        if ($regionalSubjectId !== null) {
            $subjectRegions = $regionId !== null ? collect([$regionId]) : $accessibleRegionIds;
            abort_unless(
                RegionalSubject::query()->whereKey($regionalSubjectId)->whereIn('region_id', $subjectRegions)->exists(),
                404,
            );
        }

        $periods = RegionalReportingPeriod::query()
            ->whereIn('region_id', $regionId !== null ? [$regionId] : $accessibleRegionIds)
            ->with('region:id,name')
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        $series = $periods->map(function (RegionalReportingPeriod $period) use (
            $user,
            $schoolId,
            $grade,
            $regionalSubjectId,
            $attendanceReportService,
        ): array {
            $report = $this->reportData($period, $user, $schoolId, [
                'grade' => $grade,
                'regional_subject_id' => $regionalSubjectId,
            ]);
            $attendance = $attendanceReportService->summarize(
                $period,
                $this->accessibleSchools($user)->where('region_id', $period->region_id),
                $schoolId,
                ['grade' => $grade],
            );

            $totalStudents = collect($report['regional_subjects'])->sum('student_count');
            $academicAverage = $totalStudents > 0
                ? round(
                    collect($report['regional_subjects'])->sum(
                        fn (array $item): float => (float) $item['average_percent'] * (int) $item['student_count'],
                    ) / $totalStudents,
                    2,
                    PHP_ROUND_HALF_UP,
                )
                : null;

            return [
                'period' => [
                    'id' => (int) $period->id,
                    'region_id' => (int) $period->region_id,
                    'region_name' => $period->region?->name,
                    'label' => $period->label,
                    'starts_on' => $period->starts_on->toDateString(),
                    'ends_on' => $period->ends_on->toDateString(),
                    'status' => $period->status,
                ],
                'enrollment_total' => (int) $report['enrollment']['total'],
                'unresolved_transfer_student_count' => (int) $report['enrollment']['unresolved_transfer_student_count'],
                'academic_average_percent' => $academicAverage,
                'represented_student_count' => (int) $totalStudents,
                'mapped_term_school_count' => (int) $report['coverage']['mapped_term_school_count'],
                'schools_with_published_results' => (int) $report['coverage']['schools_with_published_results'],
                'approved_session_count' => (int) $attendance['totals']['approved_session_count'],
                'attendance_record_count' => (int) $attendance['totals']['attendance_record_count'],
                'present_share_percent' => $attendance['totals']['present_share_percent'],
                'section_coverage_percent' => $attendance['coverage']['section_coverage_percent'],
                'records_by_status' => $attendance['totals']['records_by_status'],
            ];
        })->values()->all();

        return response()->json([
            'data' => [
                'periods' => $series,
                'applied_filters' => [
                    'region_id' => $regionId,
                    'school_id' => $schoolId,
                    'grade' => $grade,
                    'regional_subject_id' => $regionalSubjectId,
                ],
            ],
        ]);
    }

    public function summary(Request $request, RegionalReportingPeriod $period): JsonResponse
    {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewRegionalReport', $period);
        $filters = $this->resolvePeriodFilters($request, $user, $period);

        return response()->json([
            'data' => $this->reportData($period, $user, $filters['school_id'], $filters),
        ]);
    }

    public function attendanceSummary(
        Request $request,
        RegionalReportingPeriod $period,
        RegionalAttendanceReportService $attendanceReportService,
    ): JsonResponse {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewRegionalReport', $period);
        $filters = $this->resolvePeriodFilters($request, $user, $period);
        $scopedSchools = $this->accessibleSchools($user)->where('region_id', $period->region_id);

        return response()->json([
            'data' => $attendanceReportService->summarize($period, $scopedSchools, $filters['school_id'], $filters),
        ]);
    }

    public function schoolSummary(Request $request, RegionalReportingPeriod $period, School $school): JsonResponse
    {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewSchoolReport', [$period, $school]);
        abort_unless($this->accessibleSchools($user)
            ->where('region_id', $period->region_id)
            ->whereKey($school->id)
            ->exists(), 404);
        abort_unless((int) $school->region_id === (int) $period->region_id, 404);

        return response()->json(['data' => $this->reportData($period, $user, (int) $school->id)]);
    }

    public function export(
        Request $request,
        RegionalReportingPeriod $period,
        RegionalAttendanceReportService $attendanceReportService,
    ): StreamedResponse {
        $user = $this->authorizeReportViewer($request->user());
        Gate::authorize('viewRegionalReport', $period);
        $filters = $this->resolvePeriodFilters($request, $user, $period);
        $reportType = (string) ($request->input('report_type') ?: 'summary');
        abort_unless(in_array($reportType, ['summary', 'overview', 'enrollment', 'academic', 'attendance'], true), 422);

        $schoolId = $filters['school_id'];
        $report = $this->reportData($period, $user, $schoolId, $filters);
        $attendance = in_array($reportType, ['overview', 'attendance'], true)
            ? $attendanceReportService->summarize(
                $period,
                $this->accessibleSchools($user)->where('region_id', $period->region_id),
                $schoolId,
                $filters,
            )
            : null;
        $generatedAt = now()->toIso8601String();
        $scopeLabel = $report['scope_label'];
        $appliedFilterText = $this->formatFilterSummary($report['applied_filters'], $report['filter_options'], $report['schools'], $this->accessibleSchools($user)->where('region_id', $period->region_id)->get(['id', 'name']));

        $filenamePrefix = match ($reportType) {
            'attendance' => 'ems-regional-attendance',
            'enrollment' => 'ems-regional-enrollment',
            'academic' => 'ems-regional-academic',
            'overview' => 'ems-regional-overview',
            default => 'ems-regional-results',
        };
        $filename = $schoolId !== null
            ? "{$filenamePrefix}-{$period->id}-school-{$schoolId}.csv"
            : "{$filenamePrefix}-{$period->id}.csv";

        return response()->streamDownload(function () use (
            $reportType,
            $report,
            $attendance,
            $period,
            $scopeLabel,
            $appliedFilterText,
            $generatedAt,
        ): void {
            $output = fopen('php://output', 'w');

            if ($reportType === 'summary') {
                fputcsv($output, ['Scope', 'School', 'Subject', 'Represented students with published marks', 'Represented schools', 'Average percentage']);
                foreach ($report['regional_subjects'] as $subject) {
                    fputcsv($output, ['Region', '', $subject['subject_name'], $subject['student_count'], $subject['represented_school_count'], number_format((float) $subject['average_percent'], 2, '.', '')]);
                }
                fputcsv($output, ['Region', '', 'Enrollment snapshot at period end', $report['enrollment']['total'], '', '']);
                foreach ($report['enrollment']['schools'] as $school) {
                    fputcsv($output, ['School', $school['school_name'], 'Enrollment snapshot at period end', $school['student_count'], '', '']);
                }
                foreach ($report['enrollment']['by_grade'] as $gradeRow) {
                    fputcsv($output, ['Grade', '', 'Enrollment · '.$gradeRow['grade_name'], $gradeRow['student_count'], '', '']);
                }
                foreach ($report['schools'] as $school) {
                    foreach ($school['subjects'] as $subject) {
                        fputcsv($output, ['School', $school['school_name'], $subject['subject_name'], $subject['student_count'], 1, number_format((float) $subject['average_percent'], 2, '.', '')]);
                    }
                }
                fputcsv($output, ['Metadata', 'Access scope', $scopeLabel, '', '', '']);
                fputcsv($output, ['Metadata', 'Reporting period', $period->label.' ('.$period->starts_on->toDateString().' to '.$period->ends_on->toDateString().')', '', '', '']);
                fputcsv($output, ['Metadata', 'Filters', $appliedFilterText, '', '', '']);
                fputcsv($output, ['Metadata', 'Generated at', $generatedAt, '', '', '']);
                fclose($output);

                return;
            }

            fputcsv($output, ['Report type', strtoupper($reportType)]);
            fputcsv($output, ['Access scope', $scopeLabel]);
            fputcsv($output, ['Reporting period', $period->label.' ('.$period->starts_on->toDateString().' to '.$period->ends_on->toDateString().')']);
            fputcsv($output, ['Filters', $appliedFilterText]);
            fputcsv($output, ['Generated at', $generatedAt]);
            fputcsv($output, []);

            if ($reportType === 'enrollment' || $reportType === 'overview') {
                fputcsv($output, ['Section', 'Dimension', 'School', 'Grade', 'Distinct students (period end)', 'Notes']);
                fputcsv($output, ['Enrollment', 'Total snapshot', '', '', $report['enrollment']['total'], $report['enrollment']['snapshot_note']]);
                foreach ($report['enrollment']['schools'] as $school) {
                    fputcsv($output, ['Enrollment', 'By school', $school['school_name'], '', $school['student_count'], '']);
                }
                foreach ($report['enrollment']['by_grade'] as $gradeRow) {
                    fputcsv($output, ['Enrollment', 'By grade', '', $gradeRow['grade_name'], $gradeRow['student_count'], '']);
                }
                foreach ($report['enrollment']['school_grades'] as $sgRow) {
                    fputcsv($output, ['Enrollment', 'School & grade', $sgRow['school_name'], $sgRow['grade_name'], $sgRow['student_count'], '']);
                }
                if ($report['enrollment']['unresolved_transfer_student_count'] > 0) {
                    fputcsv($output, ['Enrollment', 'Unresolved transfers', '', '', $report['enrollment']['unresolved_transfer_student_count'], 'Excluded from school attribution pending effective date resolution']);
                }
                fputcsv($output, []);
            }

            if ($reportType === 'academic' || $reportType === 'overview') {
                fputcsv($output, ['Section', 'Scope', 'School', 'Subject', 'Subject code', 'Represented students', 'Represented schools', 'Average percentage']);
                foreach ($report['regional_subjects'] as $subject) {
                    fputcsv($output, ['Academic performance', 'Region', '', $subject['subject_name'], $subject['subject_code'], $subject['student_count'], $subject['represented_school_count'], number_format((float) $subject['average_percent'], 2, '.', '')]);
                }
                foreach ($report['schools'] as $school) {
                    foreach ($school['subjects'] as $subject) {
                        fputcsv($output, ['Academic performance', 'School', $school['school_name'], $subject['subject_name'], $subject['subject_code'], $subject['student_count'], 1, number_format((float) $subject['average_percent'], 2, '.', '')]);
                    }
                }
                fputcsv($output, []);
            }

            if ($reportType === 'attendance' || $reportType === 'overview') {
                if ($attendance !== null) {
                    fputcsv($output, ['Section', 'Group', 'Label', 'Approved sessions', 'Eligible sections', 'Sections covered', 'Records', 'Present', 'Absent', 'Late', 'Excused', 'Other', 'Present share (%)']);
                    fputcsv($output, [
                        'Attendance analytics',
                        'Totals',
                        $attendance['period']['label'],
                        $attendance['totals']['approved_session_count'],
                        $attendance['coverage']['eligible_section_count'],
                        $attendance['coverage']['sections_with_approved_sessions'],
                        $attendance['totals']['attendance_record_count'],
                        $attendance['totals']['records_by_status']['present'],
                        $attendance['totals']['records_by_status']['absent'],
                        $attendance['totals']['records_by_status']['late'],
                        $attendance['totals']['records_by_status']['excused'],
                        $attendance['totals']['records_by_status']['other'],
                        $attendance['totals']['present_share_percent'] !== null ? number_format((float) $attendance['totals']['present_share_percent'], 2, '.', '') : 'N/A',
                    ]);
                    foreach ($attendance['schools'] as $school) {
                        fputcsv($output, [
                            'Attendance analytics',
                            'School',
                            $school['school_name'],
                            $school['approved_session_count'],
                            $school['eligible_section_count'],
                            $school['sections_with_approved_sessions'],
                            $school['attendance_record_count'],
                            $school['records_by_status']['present'],
                            $school['records_by_status']['absent'],
                            $school['records_by_status']['late'],
                            $school['records_by_status']['excused'],
                            $school['records_by_status']['other'],
                            $school['present_share_percent'] !== null ? number_format((float) $school['present_share_percent'], 2, '.', '') : 'N/A',
                        ]);
                    }
                    foreach ($attendance['by_grade'] as $gradeRow) {
                        fputcsv($output, [
                            'Attendance analytics',
                            'Grade',
                            $gradeRow['grade_name'],
                            $gradeRow['approved_session_count'],
                            $gradeRow['eligible_section_count'],
                            $gradeRow['sections_with_approved_sessions'],
                            $gradeRow['attendance_record_count'],
                            $gradeRow['records_by_status']['present'],
                            $gradeRow['records_by_status']['absent'],
                            $gradeRow['records_by_status']['late'],
                            $gradeRow['records_by_status']['excused'],
                            $gradeRow['records_by_status']['other'],
                            $gradeRow['present_share_percent'] !== null ? number_format((float) $gradeRow['present_share_percent'], 2, '.', '') : 'N/A',
                        ]);
                    }
                    foreach ($attendance['trend_by_date'] as $day) {
                        fputcsv($output, [
                            'Attendance analytics',
                            'Date',
                            $day['date'],
                            $day['approved_session_count'],
                            '',
                            '',
                            $day['attendance_record_count'],
                            $day['present'],
                            $day['absent'],
                            $day['late'],
                            $day['excused'],
                            $day['other'],
                            $day['present_share_percent'] !== null ? number_format((float) $day['present_share_percent'], 2, '.', '') : 'N/A',
                        ]);
                    }
                }
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array{academic_year_id?: int|null, term_id?: int|null, grade?: string|null, regional_subject_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    private function reportData(RegionalReportingPeriod $period, User $viewer, ?int $schoolId, array $filters = []): array
    {
        $academicYearId = isset($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null;
        $termId = isset($filters['term_id']) ? (int) $filters['term_id'] : null;
        $grade = isset($filters['grade']) && trim((string) $filters['grade']) !== ''
            ? trim((string) $filters['grade'])
            : null;
        $regionalSubjectId = isset($filters['regional_subject_id']) ? (int) $filters['regional_subject_id'] : null;

        $periodSchools = $this->accessibleSchools($viewer)->where('region_id', $period->region_id);
        $mappings = SchoolTermReportingPeriod::query()->where('regional_reporting_period_id', $period->id)
            ->whereIn('school_id', $periodSchools->select('id'))
            ->when($schoolId !== null, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->with('school:id,name')->get();
        $rows = DB::table('assessment_marks as marks')
            ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'marks.student_enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('assessments', 'assessments.id', '=', 'marks.assessment_id')
            ->join('school_classes', 'school_classes.id', '=', 'assessments.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->join('assessment_result_batches as batches', 'batches.assessment_id', '=', 'assessments.id')
            ->join('school_term_reporting_periods as mappings', function ($join): void {
                $join->on('mappings.term_id', '=', 'assessments.term_id')
                    ->on('mappings.academic_year_id', '=', 'assessments.academic_year_id')
                    ->on('mappings.school_id', '=', 'assessments.school_id');
            })
            ->join('subjects', 'subjects.id', '=', 'assessments.subject_id')
            ->join('school_subject_regional_subjects as subject_mappings', 'subject_mappings.subject_id', '=', 'subjects.id')
            ->join('regional_subjects', function ($join): void {
                $join->on('regional_subjects.id', '=', 'subject_mappings.regional_subject_id')
                    ->on('regional_subjects.region_id', '=', 'mappings.region_id');
            })
            ->where('mappings.regional_reporting_period_id', $period->id)
            ->whereIn('mappings.school_id', $periodSchools->select('id'))
            ->whereNull('students.deleted_at')
            ->whereColumn('grade_levels.school_id', 'assessments.school_id')
            ->whereColumn('subject_mappings.school_id', 'assessments.school_id')
            ->whereColumn('subject_mappings.region_id', 'mappings.region_id')
            ->when($schoolId !== null, fn ($query) => $query->where('mappings.school_id', $schoolId))
            ->when($academicYearId !== null, fn ($query) => $query->where('assessments.academic_year_id', $academicYearId))
            ->when($termId !== null, fn ($query) => $query->where('assessments.term_id', $termId))
            ->when($grade !== null, fn ($query) => $query->where('grade_levels.name', $grade))
            ->when($regionalSubjectId !== null, fn ($query) => $query->where('regional_subjects.id', $regionalSubjectId))
            ->whereColumn('enrollments.academic_year_id', 'assessments.academic_year_id')
            ->whereColumn('enrollments.school_class_id', 'assessments.school_class_id')
            ->whereColumn('enrollments.section_id', 'assessments.section_id')
            ->where('regional_subjects.status', 'active')
            ->where('batches.status', 'published')
            ->where('marks.is_absent', false)
            ->whereNotNull('marks.marks_obtained')
            ->where('assessments.maximum_marks', '>', 0)
            ->whereNull('assessments.deleted_at')
            ->select(['enrollments.student_id', 'mappings.school_id', 'regional_subjects.id as regional_subject_id',
                'regional_subjects.name as subject_name', 'regional_subjects.code as subject_code'])
            ->selectRaw('SUM(marks.marks_obtained) as points, SUM(assessments.maximum_marks) as maximum_points')
            ->groupBy('enrollments.student_id', 'mappings.school_id', 'regional_subjects.id', 'regional_subjects.name', 'regional_subjects.code')->get();

        $bySchool = [];
        $bySchoolOverall = [];
        $byStudentSubject = [];
        foreach ($rows as $row) {
            $maximum = (float) $row->maximum_points;
            if ($maximum <= 0) {
                continue;
            }
            $schoolKey = $row->school_id.'-'.$row->regional_subject_id;
            $studentKey = $row->student_id.'-'.$row->regional_subject_id;
            $percent = (float) $row->points / $maximum * 100;
            $bySchool[$schoolKey] ??= ['school_id' => (int) $row->school_id, 'regional_subject_id' => (int) $row->regional_subject_id,
                'subject_name' => $row->subject_name, 'subject_code' => $row->subject_code, 'students' => []];
            $bySchool[$schoolKey]['students'][] = $percent;

            $bySchoolOverall[(int) $row->school_id][$row->student_id] ??= ['points' => 0.0, 'maximum' => 0.0];
            $bySchoolOverall[(int) $row->school_id][$row->student_id]['points'] += (float) $row->points;
            $bySchoolOverall[(int) $row->school_id][$row->student_id]['maximum'] += $maximum;

            $byStudentSubject[$studentKey] ??= ['regional_subject_id' => (int) $row->regional_subject_id,
                'subject_name' => $row->subject_name, 'subject_code' => $row->subject_code, 'points' => 0.0, 'maximum' => 0.0];
            $byStudentSubject[$studentKey]['points'] += (float) $row->points;
            $byStudentSubject[$studentKey]['maximum'] += $maximum;
        }
        $schools = [];
        $schoolComparison = [];
        $representedSchoolsBySubject = [];
        $mappedSchoolIds = $mappings->pluck('school_id')->unique()->all();
        foreach ($mappings->unique('school_id') as $mapping) {
            $subjects = [];
            foreach ($bySchool as $item) {
                if ($item['school_id'] !== (int) $mapping->school_id) {
                    continue;
                }
                $representedSchoolsBySubject[$item['regional_subject_id']][$item['school_id']] = true;
                $subjects[] = ['regional_subject_id' => $item['regional_subject_id'], 'subject_name' => $item['subject_name'],
                    'subject_code' => $item['subject_code'], 'student_count' => count($item['students']),
                    'average_percent' => round(array_sum($item['students']) / count($item['students']), 2, PHP_ROUND_HALF_UP)];
            }
            $schools[] = ['school_id' => (int) $mapping->school_id, 'school_name' => $mapping->school->name, 'subjects' => $subjects];

            $studentPercents = collect($bySchoolOverall[(int) $mapping->school_id] ?? [])
                ->map(fn (array $totals): float => $totals['maximum'] > 0 ? $totals['points'] / $totals['maximum'] * 100 : 0.0)
                ->values();
            $schoolComparison[] = [
                'school_id' => (int) $mapping->school_id,
                'school_name' => $mapping->school->name,
                'represented_students' => $studentPercents->count(),
                'subject_count' => count($subjects),
                'average_percent' => $studentPercents->isNotEmpty() ? round($studentPercents->avg(), 2, PHP_ROUND_HALF_UP) : null,
                'has_mapped_term' => true,
            ];
        }
        $regionalSubjects = [];
        foreach ($byStudentSubject as $item) {
            $subjectId = $item['regional_subject_id'];
            $regionalSubjects[$subjectId] ??= ['regional_subject_id' => (int) $subjectId, 'subject_name' => $item['subject_name'],
                'subject_code' => $item['subject_code'], 'percentages' => []];
            $regionalSubjects[$subjectId]['percentages'][] = $item['maximum'] > 0 ? $item['points'] / $item['maximum'] * 100 : 0;
        }
        $regional = [];
        foreach ($regionalSubjects as $subject) {
            $regional[] = ['regional_subject_id' => $subject['regional_subject_id'], 'subject_name' => $subject['subject_name'],
                'subject_code' => $subject['subject_code'], 'student_count' => count($subject['percentages']),
                'represented_school_count' => count($representedSchoolsBySubject[$subject['regional_subject_id']] ?? []),
                'average_percent' => round(array_sum($subject['percentages']) / count($subject['percentages']), 2, PHP_ROUND_HALF_UP)];
        }

        $unmappedSubjects = Subject::query()->whereIn('school_id', $mappedSchoolIds)
            ->with(['school:id,name', 'regionalMapping.regionalSubject:id,status'])
            ->whereDoesntHave('regionalMapping.regionalSubject', fn (Builder $query) => $query->where('status', 'active'))
            ->orderBy('school_id')->orderBy('name')->get()->map(fn (Subject $subject): array => [
                'subject_id' => (int) $subject->id,
                'subject_name' => $subject->name,
                'subject_code' => $subject->code,
                'school_id' => (int) $subject->school_id,
                'school_name' => $subject->school->name,
                'exclusion_reason' => $subject->regionalMapping === null
                    ? 'not included: subject not mapped to regional subject'
                    : 'not included: regional subject inactive',
            ])->all();

        $enrollmentSnapshot = $this->enrollmentCounts($period, $viewer, $schoolId, $academicYearId, $grade);
        $filterOptions = $this->buildFilterOptions($period, $viewer, $schoolId, $academicYearId);

        return [
            'period' => ['id' => $period->id, 'label' => $period->label, 'starts_on' => $period->starts_on->toDateString(), 'ends_on' => $period->ends_on->toDateString()],
            'scope_label' => $this->viewerScopeLabel($viewer, $period),
            'generated_at' => now()->toIso8601String(),
            'applied_filters' => [
                'school_id' => $schoolId,
                'academic_year_id' => $academicYearId,
                'term_id' => $termId,
                'grade' => $grade,
                'regional_subject_id' => $regionalSubjectId,
            ],
            'filter_options' => $filterOptions,
            'regional_subjects' => $regional,
            'schools' => $schools,
            'school_comparison' => $schoolComparison,
            'coverage' => [
                'interpretation' => 'Subject averages represent distinct students with published marks for explicitly mapped subjects and terms. Missing, unpublished, absent, or unmapped results are excluded, not treated as zero. Enrollment is a separate period-end snapshot and is not the subject-average denominator.',
                'mapped_term_school_count' => $mappings->pluck('school_id')->unique()->count(),
                'schools_with_published_results' => collect($bySchool)->pluck('school_id')->unique()->count(),
                'unresolved_transfer_student_count' => $enrollmentSnapshot['unresolved_transfer_student_count'],
            ],
            'enrollment' => $enrollmentSnapshot,
            'unmapped_terms' => $this->unmappedTermsData($viewer, $schoolId, (int) $period->region_id),
            'unmapped_subjects' => $unmappedSubjects,
        ];
    }

    /** @return array{total: int, unresolved_transfer_student_count: int, snapshot_note: string, schools: list<array{school_id: int, school_name: string, student_count: int}>, by_grade: list<array{grade_name: string, sequence: int, student_count: int}>, school_grades: list<array{school_id: int, school_name: string, grade_name: string, sequence: int, student_count: int}>} */
    private function enrollmentCounts(
        RegionalReportingPeriod $period,
        User $viewer,
        ?int $schoolId,
        ?int $academicYearId = null,
        ?string $grade = null,
    ): array {
        $rows = StudentEnrollment::query()
            ->join('academic_years', 'academic_years.id', '=', 'student_enrollments.academic_year_id')
            ->join('schools', 'schools.id', '=', 'academic_years.school_id')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->join('school_classes', 'school_classes.id', '=', 'student_enrollments.school_class_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->whereIn('schools.id', $this->accessibleSchools($viewer)->select('id'))
            ->where('schools.region_id', $period->region_id)
            ->whereNull('students.deleted_at')
            ->whereColumn('grade_levels.school_id', 'schools.id')
            ->when($schoolId !== null, fn (Builder $query) => $query->where('schools.id', $schoolId))
            ->when($academicYearId !== null, fn (Builder $query) => $query->where('academic_years.id', $academicYearId))
            ->when($grade !== null, fn (Builder $query) => $query->where('grade_levels.name', $grade))
            ->whereDate('student_enrollments.enrolled_on', '<=', $period->ends_on->toDateString())
            ->whereDate('academic_years.starts_on', '<=', $period->ends_on->toDateString())
            ->whereDate('academic_years.ends_on', '>=', $period->ends_on->toDateString())
            ->whereIn('student_enrollments.status', ['active', 'transferred', 'completed'])
            ->get([
                'student_enrollments.id',
                'student_enrollments.student_id',
                'student_enrollments.enrolled_on',
                'student_enrollments.status',
                'schools.id as school_id',
                'schools.name as school_name',
                'grade_levels.name as grade_name',
                'grade_levels.sequence as grade_sequence',
            ]);
        $enrollmentIds = $rows->pluck('id');
        $approvedTransfers = StudentMobilityRequest::query()->where('type', 'transfer')->where('status', 'approved')
            ->where(function (Builder $query) use ($enrollmentIds): void {
                $query->whereIn('from_enrollment_id', $enrollmentIds)->orWhereIn('to_enrollment_id', $enrollmentIds);
            })->get(['student_id', 'from_enrollment_id', 'to_enrollment_id', 'effective_on']);
        $regionalSchoolIds = $this->accessibleSchools($viewer)->where('region_id', $period->region_id)
            ->when($schoolId !== null, fn (Builder $query) => $query->whereKey($schoolId))->select('id');
        $periodEndTransfers = StudentMobilityRequest::query()->where('type', 'transfer')->where('status', 'approved')
            ->whereDate('effective_on', $period->ends_on->toDateString())
            ->where(function (Builder $query) use ($regionalSchoolIds): void {
                $query->whereIn('from_school_id', $regionalSchoolIds)->orWhereIn('to_school_id', $regionalSchoolIds);
            })->get(['student_id', 'from_enrollment_id', 'to_enrollment_id', 'effective_on']);
        $approvedTransfers = $approvedTransfers->concat($periodEndTransfers)->unique(fn (StudentMobilityRequest $transfer): string => implode(':', [
            $transfer->student_id, $transfer->from_enrollment_id, $transfer->to_enrollment_id, $transfer->effective_on?->toDateString() ?? 'unknown',
        ]));
        $transferByEnrollment = [];
        $futureArrivalEnrollments = [];
        $unresolvedStudentIds = [];
        $periodEndDate = $period->ends_on->toDateString();
        foreach ($approvedTransfers as $transfer) {
            if ($transfer->from_enrollment_id !== null) {
                $transferByEnrollment[(int) $transfer->from_enrollment_id] = $transfer;
            }
            if ($transfer->to_enrollment_id !== null
                && $transfer->effective_on !== null
                && $transfer->effective_on->toDateString() > $periodEndDate) {
                $futureArrivalEnrollments[(int) $transfer->to_enrollment_id] = true;
            }
            if ($transfer->effective_on === null || $transfer->effective_on->toDateString() === $periodEndDate) {
                $unresolvedStudentIds[(int) $transfer->student_id] = true;
            }
        }
        foreach ($rows->where('status', 'transferred') as $row) {
            if (! isset($transferByEnrollment[(int) $row->id])) {
                $unresolvedStudentIds[(int) $row->student_id] = true;
            }
        }
        $exitDates = collect($transferByEnrollment)->filter(fn (StudentMobilityRequest $transfer): bool => $transfer->effective_on !== null)
            ->mapWithKeys(fn (StudentMobilityRequest $transfer, int $enrollmentId): array => [$enrollmentId => $transfer->effective_on->toDateString()]);
        $atEnd = $rows->reject(fn ($row): bool => isset($unresolvedStudentIds[(int) $row->student_id]) || isset($futureArrivalEnrollments[(int) $row->id]))
            ->filter(fn ($row): bool => ! isset($exitDates[$row->id]) || $exitDates[$row->id] > $periodEndDate)
            ->sortByDesc(fn ($row): string => $row->enrolled_on.'-'.str_pad((string) $row->id, 20, '0', STR_PAD_LEFT))
            ->unique('student_id');
        $schools = $atEnd->groupBy('school_id')->map(fn (Collection $students, int|string $id): array => [
            'school_id' => (int) $id, 'school_name' => $students->first()->school_name, 'student_count' => $students->count(),
        ])->sortBy('school_name')->values()->all();

        $byGrade = $atEnd->groupBy('grade_name')->map(fn (Collection $students, string $gradeName): array => [
            'grade_name' => $gradeName,
            'sequence' => (int) $students->min('grade_sequence'),
            'student_count' => $students->count(),
        ])->sortBy(fn (array $item): array => [$item['sequence'], $item['grade_name']])->values()->all();

        $schoolGrades = $atEnd->groupBy(fn ($row): string => $row->school_id.'::'.$row->grade_name)
            ->map(fn (Collection $students): array => [
                'school_id' => (int) $students->first()->school_id,
                'school_name' => $students->first()->school_name,
                'grade_name' => (string) $students->first()->grade_name,
                'sequence' => (int) $students->min('grade_sequence'),
                'student_count' => $students->count(),
            ])->sortBy(fn (array $item): array => [$item['school_name'], $item['sequence'], $item['grade_name']])
            ->values()->all();

        return [
            'total' => $atEnd->count(),
            'unresolved_transfer_student_count' => count($unresolvedStudentIds),
            'snapshot_note' => 'Inclusive local calendar date at period end. Students with transfers effective on that date or unresolved transfer dates are excluded from the snapshot and reported separately; no school ownership is inferred.',
            'schools' => $schools,
            'by_grade' => $byGrade,
            'school_grades' => $schoolGrades,
        ];
    }

    /** @return array{school_id: int|null, academic_year_id: int|null, term_id: int|null, grade: string|null, regional_subject_id: int|null} */
    private function resolvePeriodFilters(Request $request, User $user, RegionalReportingPeriod $period): array
    {
        $scopedSchoolsQuery = $this->accessibleSchools($user)->where('region_id', $period->region_id);

        $schoolId = $request->filled('school_id') ? $request->integer('school_id') : null;
        if ($schoolId !== null) {
            abort_unless((clone $scopedSchoolsQuery)->whereKey($schoolId)->exists(), 404);
        }

        $scopedSchoolIds = (clone $scopedSchoolsQuery)
            ->when($schoolId !== null, fn (Builder $query) => $query->whereKey($schoolId))
            ->pluck('id');

        $academicYearId = $request->filled('academic_year_id') ? $request->integer('academic_year_id') : null;
        if ($academicYearId !== null) {
            abort_unless(
                AcademicYear::query()->whereKey($academicYearId)->whereIn('school_id', $scopedSchoolIds)->exists(),
                404,
            );
        }

        $termId = $request->filled('term_id') ? $request->integer('term_id') : null;
        if ($termId !== null) {
            $termExistsInScope = Term::query()
                ->whereKey($termId)
                ->whereHas('academicYear', fn (Builder $query) => $query
                    ->whereIn('school_id', $scopedSchoolIds)
                    ->when($academicYearId !== null, fn (Builder $yQuery) => $yQuery->whereKey($academicYearId)))
                ->exists();
            abort_unless($termExistsInScope, 404);
        }

        $grade = $request->filled('grade') ? trim((string) $request->input('grade')) : null;
        if ($grade === '') {
            $grade = null;
        }

        $regionalSubjectId = $request->filled('regional_subject_id') ? $request->integer('regional_subject_id') : null;
        if ($regionalSubjectId !== null) {
            abort_unless(
                RegionalSubject::query()->whereKey($regionalSubjectId)->where('region_id', $period->region_id)->exists(),
                404,
            );
        }

        return [
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'grade' => $grade,
            'regional_subject_id' => $regionalSubjectId,
        ];
    }

    /** @return array<string, mixed> */
    private function buildFilterOptions(RegionalReportingPeriod $period, User $viewer, ?int $schoolId, ?int $academicYearId): array
    {
        $scopedSchoolIds = $this->accessibleSchools($viewer)
            ->where('region_id', $period->region_id)
            ->when($schoolId !== null, fn (Builder $query) => $query->whereKey($schoolId))
            ->pluck('id');

        $academicYears = AcademicYear::query()
            ->whereIn('school_id', $scopedSchoolIds)
            ->whereDate('starts_on', '<=', $period->ends_on->toDateString())
            ->whereDate('ends_on', '>=', $period->starts_on->toDateString())
            ->with('school:id,name')
            ->orderByDesc('starts_on')
            ->orderBy('name')
            ->get(['id', 'school_id', 'name', 'starts_on', 'ends_on', 'is_current'])
            ->map(fn (AcademicYear $year): array => [
                'id' => (int) $year->id,
                'school_id' => (int) $year->school_id,
                'school_name' => $year->school?->name,
                'name' => $year->name,
                'is_current' => (bool) $year->is_current,
            ])
            ->values()
            ->all();

        $mappedTerms = SchoolTermReportingPeriod::query()
            ->where('regional_reporting_period_id', $period->id)
            ->whereIn('school_id', $scopedSchoolIds)
            ->when($academicYearId !== null, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
            ->with(['term:id,academic_year_id,name,sequence', 'school:id,name', 'academicYear:id,name'])
            ->get()
            ->filter(fn (SchoolTermReportingPeriod $mapping): bool => $mapping->term !== null)
            ->sortBy(fn (SchoolTermReportingPeriod $mapping): array => [
                $mapping->school?->name ?? '',
                $mapping->academicYear?->name ?? '',
                $mapping->term?->sequence ?? 0,
            ])
            ->map(fn (SchoolTermReportingPeriod $mapping): array => [
                'id' => (int) $mapping->term_id,
                'name' => $mapping->term->name,
                'academic_year_id' => (int) $mapping->academic_year_id,
                'academic_year_name' => $mapping->academicYear?->name,
                'school_id' => (int) $mapping->school_id,
                'school_name' => $mapping->school?->name,
            ])
            ->values()
            ->all();

        $grades = DB::table('grade_levels')
            ->whereIn('school_id', $scopedSchoolIds)
            ->select('name')
            ->selectRaw('MIN(sequence) as sequence')
            ->groupBy('name')
            ->orderBy('sequence')
            ->orderBy('name')
            ->get()
            ->map(fn ($row): array => [
                'name' => (string) $row->name,
                'sequence' => (int) $row->sequence,
            ])
            ->values()
            ->all();

        $subjects = RegionalSubject::query()
            ->where('region_id', $period->region_id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (RegionalSubject $subject): array => [
                'id' => (int) $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
            ])
            ->values()
            ->all();

        return [
            'academic_years' => $academicYears,
            'terms' => $mappedTerms,
            'grades' => $grades,
            'subjects' => $subjects,
        ];
    }

    private function viewerScopeLabel(User $user, RegionalReportingPeriod $period): string
    {
        $period->loadMissing('region:id,name');
        $regionName = $period->region?->name ?? 'Authorized region';
        if ($user->hasRole('director') && ! $user->hasRole('education_officer')) {
            return "Director · {$regionName}";
        }
        $officer = $user->educationOfficerProfile;
        if ($officer?->access_level === 'global') {
            return "Global Education Officer · {$regionName}";
        }
        if ($officer?->access_level === 'school') {
            $schoolName = $officer->school?->name ?? 'Assigned school';

            return "School Education Officer · {$schoolName}";
        }

        return "Regional Education Officer · {$regionName}";
    }

    /**
     * @param  array<string, mixed>  $appliedFilters
     * @param  array<string, mixed>  $filterOptions
     * @param  array<int, array<string, mixed>>  $reportSchools
     * @param  Collection<int, School>  $accessibleSchools
     */
    private function formatFilterSummary(
        array $appliedFilters,
        array $filterOptions,
        array $reportSchools,
        Collection $accessibleSchools,
    ): string {
        $parts = [];
        $schoolId = $appliedFilters['school_id'] ?? null;
        if ($schoolId !== null) {
            $schoolName = $accessibleSchools->firstWhere('id', $schoolId)?->name ?? 'School #'.$schoolId;
            $parts[] = "School: {$schoolName}";
        } else {
            $parts[] = 'School: All authorized schools';
        }
        if (($appliedFilters['academic_year_id'] ?? null) !== null) {
            $year = collect($filterOptions['academic_years'] ?? [])->firstWhere('id', $appliedFilters['academic_year_id']);
            $parts[] = 'Academic year: '.($year['name'] ?? '#'.$appliedFilters['academic_year_id']);
        }
        if (($appliedFilters['term_id'] ?? null) !== null) {
            $term = collect($filterOptions['terms'] ?? [])->firstWhere('id', $appliedFilters['term_id']);
            $parts[] = 'Mapped term: '.($term['name'] ?? '#'.$appliedFilters['term_id']);
        }
        if (($appliedFilters['grade'] ?? null) !== null) {
            $parts[] = 'Grade: '.$appliedFilters['grade'];
        }
        if (($appliedFilters['regional_subject_id'] ?? null) !== null) {
            $subject = collect($filterOptions['subjects'] ?? [])->firstWhere('id', $appliedFilters['regional_subject_id']);
            $parts[] = 'Subject: '.($subject ? "{$subject['name']} ({$subject['code']})" : '#'.$appliedFilters['regional_subject_id']);
        }

        return implode(' | ', $parts);
    }

    /** @return array<string, mixed> */
    private function unmappedTermsData(User $viewer, ?int $schoolId, int $regionId): array
    {
        return Term::query()->whereHas('academicYear', fn (Builder $query) => $query
            ->whereIn('school_id', $this->accessibleSchools($viewer)->where('region_id', $regionId)->select('id'))
            ->when($schoolId !== null, fn (Builder $academicYearQuery) => $academicYearQuery->where('school_id', $schoolId)))
            ->whereDoesntHave('reportingPeriodMapping')->with('academicYear.school:id,name')
            ->get()->map(fn (Term $term): array => ['term_id' => $term->id, 'term' => $term->name, 'academic_year' => $term->academicYear->name,
                'school' => $term->academicYear->school->name, 'exclusion_reason' => 'not included: period not mapped'])->all();
    }

    private function authorizeReportViewer(mixed $candidate): User
    {
        abort_unless($candidate instanceof User, 403);

        if ($candidate->hasRole('director')
            && $candidate->hasPermissionTo('reports.view_school')
            && $candidate->schools()->wherePivot('status', 'active')->exists()) {
            return $candidate;
        }

        return $this->authorizeOfficer($candidate, manage: false);
    }

    private function authorizeOfficer(mixed $candidate, bool $manage): User
    {
        abort_unless($candidate instanceof User && $candidate->hasRole('education_officer'), 403);
        abort_unless($candidate->hasPermissionTo($manage ? 'regional_periods.manage' : 'reports.view_region'), 403);
        abort_unless($candidate->educationOfficerProfile instanceof EducationOfficer, 403);

        return $candidate;
    }

    private function authorizeDirectorSchool(mixed $candidate, School $school): User
    {
        abort_unless($candidate instanceof User && $candidate->hasRole('director') && $candidate->hasPermissionTo('regional_periods.map_school_terms'), 403);
        abort_unless($candidate->schools()->whereKey($school->id)->wherePivot('status', 'active')->exists(), 404);

        return $candidate;
    }

    /** @return Builder<School> */
    private function accessibleSchools(User $user): Builder
    {
        if ($user->hasRole('director') && $user->hasPermissionTo('reports.view_school')) {
            return School::query()->whereIn('region_id', $this->accessibleRegionIds($user));
        }

        $officer = $user->educationOfficerProfile;
        if (! ($officer instanceof EducationOfficer)) {
            return School::query()->whereRaw('1 = 0');
        }

        return match ($officer->access_level) {
            'global' => School::query(),
            'regional' => School::query()->where('region_id', $officer->region_id ?? 0),
            'school' => School::query()->whereKey($officer->school_id ?? 0),
            default => School::query()->whereRaw('1 = 0'),
        };
    }

    /** @return Collection<int, int> */
    private function accessibleRegionIds(User $user): Collection
    {
        if ($user->hasRole('director') && $user->hasPermissionTo('reports.view_school')) {
            return $user->schools()
                ->wherePivot('status', 'active')
                ->pluck('schools.region_id')
                ->filter()
                ->unique()
                ->map(fn ($id): int => (int) $id)
                ->values();
        }

        $officer = $user->educationOfficerProfile;
        if (! ($officer instanceof EducationOfficer)) {
            return collect();
        }

        return match ($officer->access_level) {
            'global' => DB::table('regions')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id),
            'regional' => collect($officer->region_id === null ? [] : [(int) $officer->region_id]),
            'school' => collect($officer->school_id === null ? [] : [(int) School::query()->whereKey($officer->school_id)->value('region_id')])->filter(),
            default => collect(),
        };
    }

    /** @return array<string, mixed> */
    private function periodSnapshot(RegionalReportingPeriod $period): array
    {
        return ['label' => $period->label, 'starts_on' => $period->starts_on->toDateString(), 'ends_on' => $period->ends_on->toDateString(), 'status' => $period->status];
    }

    /** @return array<string, mixed> */
    private function periodPayload(RegionalReportingPeriod $period): array
    {
        return ['id' => (int) $period->id, 'region_id' => (int) $period->region_id,
            ...$this->periodSnapshot($period), 'region' => $period->relationLoaded('region') ? $period->region?->only(['id', 'name']) : null];
    }

    /** @return array<string, mixed> */
    private function mappingSnapshot(SchoolTermReportingPeriod $mapping): array
    {
        return ['term_id' => (int) $mapping->term_id, 'academic_year_id' => (int) $mapping->academic_year_id,
            'school_id' => (int) $mapping->school_id, 'region_id' => (int) $mapping->region_id,
            'regional_reporting_period_id' => (int) $mapping->regional_reporting_period_id];
    }

    /** @param array<string, mixed>|null $oldValues @param array<string, mixed>|null $newValues */
    private function audit(User $actor, int $regionId, string $action, ?array $oldValues, ?array $newValues,
        ?RegionalReportingPeriod $period = null, ?School $school = null, ?AcademicYear $year = null, ?Term $term = null): void
    {
        RegionalReportingAuditEvent::query()->create(['actor_user_id' => $actor->id, 'actor_label' => $actor->email,
            'action' => $action, 'region_id' => $regionId, 'school_id' => $school?->id,
            'academic_year_id' => $year?->id, 'term_id' => $term?->id,
            'regional_reporting_period_id' => $period?->id, 'old_values' => $oldValues, 'new_values' => $newValues]);
    }
}
