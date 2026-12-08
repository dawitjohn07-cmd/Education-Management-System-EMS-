<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\EducationOfficer;
use App\Models\RegionalReportingAuditEvent;
use App\Models\RegionalReportingPeriod;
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
        $user = $this->authorizeOfficer($request->user(), manage: false);
        Gate::authorize('viewAny', RegionalReportingPeriod::class);
        $officer = $user->educationOfficerProfile;
        $periods = RegionalReportingPeriod::query()
            ->whereIn('region_id', $this->accessibleRegionIds($officer))
            ->with('region:id,name')
            ->orderByDesc('starts_on')
            ->get();

        $regions = DB::table('regions')->whereIn('id', $this->accessibleRegionIds($officer))->orderBy('name')->get(['id', 'name']);

        return response()->json(['data' => [
            'periods' => $periods->map(fn (RegionalReportingPeriod $period): array => $this->periodPayload($period)),
            'regions' => $regions,
            'can_manage' => $user->hasPermissionTo('regional_periods.manage') && in_array($officer->access_level, ['regional', 'global'], true),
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
        abort_unless($this->accessibleRegionIds($officer)->contains((int) $validated['region_id']), 404);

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
        $user = $this->authorizeOfficer($request->user(), manage: false);
        Gate::authorize('viewRegionalReport', $period);
        $schoolIds = $this->accessibleSchools($user->educationOfficerProfile)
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

    public function summary(Request $request, RegionalReportingPeriod $period): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user(), manage: false);
        Gate::authorize('viewRegionalReport', $period);
        $schoolId = $request->integer('school_id') ?: null;
        if ($schoolId !== null) {
            abort_unless($this->accessibleSchools($user->educationOfficerProfile)
                ->where('region_id', $period->region_id)
                ->whereKey($schoolId)
                ->exists(), 404);
        }

        return response()->json(['data' => $this->reportData($period, $user->educationOfficerProfile, $schoolId)]);
    }

    public function attendanceSummary(
        Request $request,
        RegionalReportingPeriod $period,
        RegionalAttendanceReportService $attendanceReportService,
    ): JsonResponse {
        $user = $this->authorizeOfficer($request->user(), manage: false);
        Gate::authorize('viewRegionalReport', $period);
        $filters = $request->validate([
            'school_id' => ['sometimes', 'integer', 'exists:schools,id'],
        ]);
        $schoolId = isset($filters['school_id']) ? (int) $filters['school_id'] : null;
        $scopedSchools = $this->accessibleSchools($user->educationOfficerProfile)->where('region_id', $period->region_id);

        if ($schoolId !== null) {
            abort_unless((clone $scopedSchools)->whereKey($schoolId)->exists(), 404);
        }

        return response()->json([
            'data' => $attendanceReportService->summarize($period, $scopedSchools, $schoolId),
        ]);
    }

    public function schoolSummary(Request $request, RegionalReportingPeriod $period, School $school): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user(), manage: false);
        Gate::authorize('viewSchoolReport', [$period, $school]);
        abort_unless($this->accessibleSchools($user->educationOfficerProfile)
            ->where('region_id', $period->region_id)
            ->whereKey($school->id)
            ->exists(), 404);
        abort_unless((int) $school->region_id === (int) $period->region_id, 404);

        return response()->json(['data' => $this->reportData($period, $user->educationOfficerProfile, (int) $school->id)]);
    }

    public function export(Request $request, RegionalReportingPeriod $period): StreamedResponse
    {
        $user = $this->authorizeOfficer($request->user(), manage: false);
        Gate::authorize('viewRegionalReport', $period);
        $schoolId = $request->integer('school_id') ?: null;
        if ($schoolId !== null) {
            abort_unless($this->accessibleSchools($user->educationOfficerProfile)
                ->where('region_id', $period->region_id)
                ->whereKey($schoolId)
                ->exists(), 404);
        }
        $report = $this->reportData($period, $user->educationOfficerProfile, $schoolId);

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Scope', 'School', 'Subject', 'Represented students with published marks', 'Represented schools', 'Average percentage']);
            foreach ($report['regional_subjects'] as $subject) {
                fputcsv($output, ['Region', '', $subject['subject_name'], $subject['student_count'], $subject['represented_school_count'], number_format((float) $subject['average_percent'], 2, '.', '')]);
            }
            fputcsv($output, ['Region', '', 'Enrollment snapshot at period end', $report['enrollment']['total'], '', '']);
            foreach ($report['enrollment']['schools'] as $school) {
                fputcsv($output, ['School', $school['school_name'], 'Enrollment snapshot at period end', $school['student_count'], '', '']);
            }
            foreach ($report['schools'] as $school) {
                foreach ($school['subjects'] as $subject) {
                    fputcsv($output, ['School', $school['school_name'], $subject['subject_name'], $subject['student_count'], 1, number_format((float) $subject['average_percent'], 2, '.', '')]);
                }
            }
            fclose($output);
        }, 'ems-regional-results-'.$period->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function reportData(RegionalReportingPeriod $period, EducationOfficer $officer, ?int $schoolId): array
    {
        $periodSchools = $this->accessibleSchools($officer)->where('region_id', $period->region_id);
        $mappings = SchoolTermReportingPeriod::query()->where('regional_reporting_period_id', $period->id)
            ->whereIn('school_id', $periodSchools->select('id'))
            ->when($schoolId !== null, fn (Builder $query) => $query->where('school_id', $schoolId))
            ->with('school:id,name')->get();
        $rows = DB::table('assessment_marks as marks')
            ->join('student_enrollments as enrollments', 'enrollments.id', '=', 'marks.student_enrollment_id')
            ->join('assessments', 'assessments.id', '=', 'marks.assessment_id')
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
            ->whereColumn('subject_mappings.school_id', 'assessments.school_id')
            ->whereColumn('subject_mappings.region_id', 'mappings.region_id')
            ->when($schoolId !== null, fn ($query) => $query->where('mappings.school_id', $schoolId))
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
        $byStudentSubject = [];
        foreach ($rows as $row) {
            $maximum = (float) $row->maximum_points;
            if ($maximum <= 0) {
                continue;
            }
            $schoolKey = $row->school_id.'-'.$row->regional_subject_id;
            $studentKey = $row->student_id.'-'.$row->regional_subject_id;
            $bySchool[$schoolKey] ??= ['school_id' => (int) $row->school_id, 'regional_subject_id' => (int) $row->regional_subject_id,
                'subject_name' => $row->subject_name, 'subject_code' => $row->subject_code, 'students' => []];
            $bySchool[$schoolKey]['students'][] = (float) $row->points / $maximum * 100;
            $byStudentSubject[$studentKey] ??= ['regional_subject_id' => (int) $row->regional_subject_id,
                'subject_name' => $row->subject_name, 'subject_code' => $row->subject_code, 'points' => 0.0, 'maximum' => 0.0];
            $byStudentSubject[$studentKey]['points'] += (float) $row->points;
            $byStudentSubject[$studentKey]['maximum'] += $maximum;
        }
        $schools = [];
        $representedSchoolsBySubject = [];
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

        $mappedSchoolIds = $mappings->pluck('school_id')->unique()->values();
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

        $enrollmentSnapshot = $this->enrollmentCounts($period, $officer, $schoolId);

        return ['period' => ['id' => $period->id, 'label' => $period->label, 'starts_on' => $period->starts_on->toDateString(), 'ends_on' => $period->ends_on->toDateString()],
            'regional_subjects' => $regional, 'schools' => $schools,
            'coverage' => [
                'interpretation' => 'Subject averages represent distinct students with published marks for explicitly mapped subjects and terms. Missing, unpublished, absent, or unmapped results are excluded, not treated as zero. Enrollment is a separate period-end snapshot and is not the subject-average denominator.',
                'mapped_term_school_count' => $mappings->pluck('school_id')->unique()->count(),
                'schools_with_published_results' => collect($bySchool)->pluck('school_id')->unique()->count(),
                'unresolved_transfer_student_count' => $enrollmentSnapshot['unresolved_transfer_student_count'],
            ],
            'enrollment' => $enrollmentSnapshot,
            'unmapped_terms' => $this->unmappedTermsData($officer, $schoolId, (int) $period->region_id),
            'unmapped_subjects' => $unmappedSubjects];
    }

    /** @return array{total: int, unresolved_transfer_student_count: int, snapshot_note: string, schools: list<array{school_id: int, school_name: string, student_count: int}>} */
    private function enrollmentCounts(RegionalReportingPeriod $period, EducationOfficer $officer, ?int $schoolId): array
    {
        $rows = StudentEnrollment::query()->join('academic_years', 'academic_years.id', '=', 'student_enrollments.academic_year_id')
            ->join('schools', 'schools.id', '=', 'academic_years.school_id')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->whereIn('schools.id', $this->accessibleSchools($officer)->select('id'))
            ->where('schools.region_id', $period->region_id)
            ->when($schoolId !== null, fn (Builder $query) => $query->where('schools.id', $schoolId))
            ->whereDate('student_enrollments.enrolled_on', '<=', $period->ends_on->toDateString())
            ->whereDate('academic_years.starts_on', '<=', $period->ends_on->toDateString())
            ->whereDate('academic_years.ends_on', '>=', $period->ends_on->toDateString())
            ->whereIn('student_enrollments.status', ['active', 'transferred', 'completed'])
            ->get(['student_enrollments.id', 'student_enrollments.student_id', 'student_enrollments.enrolled_on', 'student_enrollments.status', 'schools.id as school_id', 'schools.name as school_name']);
        $enrollmentIds = $rows->pluck('id');
        $approvedTransfers = StudentMobilityRequest::query()->where('type', 'transfer')->where('status', 'approved')
            ->where(function (Builder $query) use ($enrollmentIds): void {
                $query->whereIn('from_enrollment_id', $enrollmentIds)->orWhereIn('to_enrollment_id', $enrollmentIds);
            })->get(['student_id', 'from_enrollment_id', 'to_enrollment_id', 'effective_on']);
        $regionalSchoolIds = $this->accessibleSchools($officer)->where('region_id', $period->region_id)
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
        $unresolvedStudentIds = [];
        foreach ($approvedTransfers as $transfer) {
            if ($transfer->from_enrollment_id !== null) {
                $transferByEnrollment[(int) $transfer->from_enrollment_id] = $transfer;
            }
            if ($transfer->effective_on === null || $transfer->effective_on->toDateString() === $period->ends_on->toDateString()) {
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
        $atEnd = $rows->reject(fn ($row): bool => isset($unresolvedStudentIds[(int) $row->student_id]))
            ->filter(fn ($row): bool => ! isset($exitDates[$row->id]) || $exitDates[$row->id] > $period->ends_on->toDateString())
            ->sortByDesc(fn ($row): string => $row->enrolled_on.'-'.str_pad((string) $row->id, 20, '0', STR_PAD_LEFT))
            ->unique('student_id');
        $schools = $atEnd->groupBy('school_id')->map(fn (Collection $students, int|string $id): array => [
            'school_id' => (int) $id, 'school_name' => $students->first()->school_name, 'student_count' => $students->count(),
        ])->values()->all();

        return [
            'total' => $atEnd->count(),
            'unresolved_transfer_student_count' => count($unresolvedStudentIds),
            'snapshot_note' => 'Inclusive local calendar date at period end. Students with transfers effective on that date or unresolved transfer dates are excluded from the snapshot and reported separately; no school ownership is inferred.',
            'schools' => $schools,
        ];
    }

    /** @return array<string, mixed> */
    private function unmappedTermsData(EducationOfficer $officer, ?int $schoolId, int $regionId): array
    {
        return Term::query()->whereHas('academicYear', fn (Builder $query) => $query
            ->whereIn('school_id', $this->accessibleSchools($officer)->where('region_id', $regionId)->select('id'))
            ->when($schoolId !== null, fn (Builder $academicYearQuery) => $academicYearQuery->where('school_id', $schoolId)))
            ->whereDoesntHave('reportingPeriodMapping')->with('academicYear.school:id,name')
            ->get()->map(fn (Term $term): array => ['term_id' => $term->id, 'term' => $term->name, 'academic_year' => $term->academicYear->name,
                'school' => $term->academicYear->school->name, 'exclusion_reason' => 'not included: period not mapped'])->all();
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
    private function accessibleSchools(EducationOfficer $officer): Builder
    {
        return match ($officer->access_level) {
            'global' => School::query(),
            'regional' => School::query()->where('region_id', $officer->region_id ?? 0),
            'school' => School::query()->whereKey($officer->school_id ?? 0),
            default => School::query()->whereRaw('1 = 0'),
        };
    }

    /** @return Collection<int, int> */
    private function accessibleRegionIds(EducationOfficer $officer): Collection
    {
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
