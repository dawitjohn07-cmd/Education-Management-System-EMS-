<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\Region;
use App\Models\RegionalReportingAuditEvent;
use App\Models\RegionalReportingPeriod;
use App\Models\RegionalSubject;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolSubjectRegionalSubject;
use App\Models\SchoolTermReportingPeriod;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegionalReportingAnalyticsQaSeeder extends Seeder
{
    public function run(): void
    {
        $dbName = (string) (DB::selectOne('select current_database() as db')->db ?? '');
        if (! in_array($dbName, ['ems_database', 'ems_test_database'], true)) {
            throw new RuntimeException("Refusing to seed unexpected database [{$dbName}].");
        }

        DB::transaction(function (): void {
            $officer = EducationOfficer::query()->with('user')->orderBy('id')->first();
            $fallbackActor = $officer?->user
                ?? User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['director', 'system_admin']))->orderBy('id')->first();

            if (! ($fallbackActor instanceof User)) {
                return;
            }

            $regions = Region::query()->where('status', 'active')->orderBy('id')->get();
            foreach ($regions as $region) {
                $schools = School::query()
                    ->where('region_id', $region->id)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->get();

                if ($schools->isEmpty()) {
                    continue;
                }

                $this->seedRegionCatalogAndMappings($region, $schools->all(), $fallbackActor);
                $this->ensureMinimumPublishedAndAttendanceCoverageForUnpopulatedSchools($schools->all(), $fallbackActor);
            }
        });
    }

    /** @param list<School> $schools */
    private function seedRegionCatalogAndMappings(Region $region, array $schools, User $actor): void
    {
        $schoolIds = array_map(static fn (School $school): int => (int) $school->id, $schools);

        // 1. Ensure shared regional subjects exist and each school's local subjects map cleanly without overwriting.
        $subjects = Subject::query()
            ->whereIn('school_id', $schoolIds)
            ->orderBy('school_id')
            ->orderBy('id')
            ->get();

        foreach ($subjects as $subject) {
            $baseName = trim($subject->name);
            $codeSlug = strtoupper(preg_replace('/[^A-Z0-9]+/i', '-', str_ireplace(['DEMO-', 'QA-'], '', trim($subject->code))) ?? $subject->code);
            $codeSlug = trim($codeSlug, '-') ?: 'SUBJ-'.$subject->id;
            $regionalCode = 'REG-'.$codeSlug;

            $regionalSubject = RegionalSubject::query()
                ->where('region_id', $region->id)
                ->where(fn ($query) => $query->where('name', $baseName)->orWhere('code', $regionalCode))
                ->first();

            if ($regionalSubject === null) {
                $regionalSubject = RegionalSubject::query()->create([
                    'region_id' => $region->id,
                    'name' => $baseName,
                    'code' => $regionalCode,
                    'status' => 'active',
                    'created_by' => $actor->id,
                ]);
                $this->audit($actor, (int) $region->id, 'regional_subject.created', [
                    'name' => $regionalSubject->name,
                    'code' => $regionalSubject->code,
                    'source' => 'RegionalReportingAnalyticsQaSeeder',
                ]);
            }

            $existingMapping = SchoolSubjectRegionalSubject::query()
                ->where('subject_id', $subject->id)
                ->first();

            if ($existingMapping === null) {
                $mapping = SchoolSubjectRegionalSubject::query()->create([
                    'subject_id' => $subject->id,
                    'school_id' => $subject->school_id,
                    'region_id' => $region->id,
                    'regional_subject_id' => $regionalSubject->id,
                    'mapped_by' => $actor->id,
                ]);
                $this->audit($actor, (int) $region->id, 'school_subject.mapped', [
                    'subject_id' => $mapping->subject_id,
                    'regional_subject_id' => $mapping->regional_subject_id,
                    'source' => 'RegionalReportingAnalyticsQaSeeder',
                ], null, School::query()->find($subject->school_id));
            }
        }

        // 2. Ensure RegionalReportingPeriod records exist matching primary Term 1 windows across years in this region.
        //    Leave Term 2+ intentionally unmapped if not already mapped so unmapped-term exclusion reporting remains accurate.
        $primaryTerms = Term::query()
            ->whereHas('academicYear', fn ($query) => $query->whereIn('school_id', $schoolIds))
            ->where('sequence', 1)
            ->with(['academicYear.school'])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        foreach ($primaryTerms as $term) {
            $academicYear = $term->academicYear;
            $school = $academicYear->school;
            $periodStart = min($term->starts_on->toDateString(), substr($term->starts_on->toDateString(), 0, 8).'01');
            $periodEnd = $academicYear->is_current || $term->ends_on >= now()->toDateString()
                ? $term->ends_on->toDateString()
                : $academicYear->ends_on->toDateString();

            $periodLabel = trim($academicYear->name.' · '.$term->name);

            $period = RegionalReportingPeriod::query()
                ->where('region_id', $region->id)
                ->where(function ($query) use ($term, $periodStart, $periodEnd, $periodLabel): void {
                    $query->where('label', $periodLabel)
                        ->orWhere(function ($sub) use ($term): void {
                            $sub->whereDate('starts_on', '<=', $term->starts_on->toDateString())
                                ->whereDate('ends_on', '>=', $term->ends_on->toDateString());
                        })
                        ->orWhere(function ($sub) use ($periodStart, $periodEnd): void {
                            $sub->whereDate('starts_on', $periodStart)->whereDate('ends_on', $periodEnd);
                        });
                })
                ->first();

            if ($period === null) {
                $period = RegionalReportingPeriod::query()->create([
                    'region_id' => $region->id,
                    'label' => $periodLabel,
                    'starts_on' => $periodStart,
                    'ends_on' => $periodEnd,
                    'status' => 'active',
                    'created_by' => $actor->id,
                ]);
                $this->audit($actor, (int) $region->id, 'period.created', [
                    'label' => $period->label,
                    'starts_on' => $period->starts_on->toDateString(),
                    'ends_on' => $period->ends_on->toDateString(),
                    'source' => 'RegionalReportingAnalyticsQaSeeder',
                ], $period);
            }

            if (SchoolTermReportingPeriod::query()->where('term_id', $term->id)->doesntExist() && $period->status === 'active') {
                SchoolTermReportingPeriod::query()->create([
                    'term_id' => $term->id,
                    'academic_year_id' => $academicYear->id,
                    'school_id' => $school->id,
                    'region_id' => $region->id,
                    'regional_reporting_period_id' => $period->id,
                    'mapped_by' => $actor->id,
                ]);
                $this->audit($actor, (int) $region->id, 'school_term.mapped', [
                    'term_id' => $term->id,
                    'regional_reporting_period_id' => $period->id,
                    'source' => 'RegionalReportingAnalyticsQaSeeder',
                ], $period, $school, $academicYear, $term);
            }
        }
    }

    /**
     * Only populate missing published assessment / approved attendance samples when an existing school in the region
     * already has enrollments & mapped terms/subjects but zero published marks or zero approved attendance yet.
     *
     * @param  list<School>  $schools
     */
    private function ensureMinimumPublishedAndAttendanceCoverageForUnpopulatedSchools(array $schools, User $actor): void
    {
        $directorRole = Role::query()->where('name', 'director')->first();

        foreach ($schools as $index => $school) {
            $director = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'director'))
                ->whereHas('schools', fn ($q) => $q->whereKey($school->id)->where('school_user.status', 'active'))
                ->first() ?? $actor;

            $activeMapping = SchoolTermReportingPeriod::query()
                ->where('school_id', $school->id)
                ->with(['term', 'academicYear'])
                ->first();

            if ($activeMapping === null || $activeMapping->term === null) {
                continue;
            }

            $enrollments = StudentEnrollment::query()
                ->where('academic_year_id', $activeMapping->academic_year_id)
                ->where('status', 'active')
                ->whereHas('student', fn ($q) => $q->where('school_id', $school->id)->whereNull('deleted_at'))
                ->get();

            if ($enrollments->isEmpty()) {
                continue;
            }

            $hasPublished = DB::table('assessments')
                ->join('assessment_result_batches', 'assessment_result_batches.assessment_id', '=', 'assessments.id')
                ->where('assessments.school_id', $school->id)
                ->where('assessment_result_batches.status', 'published')
                ->whereNull('assessments.deleted_at')
                ->exists();

            $firstEnrollment = $enrollments->first();
            $teacher = Teacher::query()->where('school_id', $school->id)->where('status', 'active')->with('user')->first();

            if (! $hasPublished && $teacher instanceof Teacher && $teacher->user instanceof User) {
                $classSubject = ClassSubject::query()->where('section_id', $firstEnrollment->section_id)->first();
                if ($classSubject !== null) {
                    TeacherAssignment::query()->firstOrCreate([
                        'teacher_id' => $teacher->id,
                        'class_subject_id' => $classSubject->id,
                    ]);

                    $assessment = Assessment::query()->firstOrCreate(
                        [
                            'school_id' => $school->id,
                            'academic_year_id' => $activeMapping->academic_year_id,
                            'term_id' => $activeMapping->term_id,
                            'section_id' => $firstEnrollment->section_id,
                            'subject_id' => $classSubject->subject_id,
                            'title' => 'Regional QA Benchmark Assessment',
                        ],
                        [
                            'school_class_id' => $firstEnrollment->school_class_id,
                            'teacher_id' => $teacher->id,
                            'created_by' => $teacher->user->id,
                            'type' => 'Test',
                            'maximum_marks' => 100,
                            'assessment_date' => $activeMapping->term->starts_on->addDays(20)->toDateString(),
                            'status' => 'closed',
                        ],
                    );

                    $assessment->resultBatch()->firstOrCreate(
                        ['assessment_id' => $assessment->id],
                        [
                            'status' => 'published',
                            'revision' => 1,
                            'submitted_by' => $teacher->user->id,
                            'submitted_at' => now(),
                            'reviewed_by' => $director->id,
                            'reviewed_at' => now(),
                            'published_by' => $director->id,
                            'published_at' => now(),
                        ],
                    );

                    foreach ($enrollments->where('section_id', $firstEnrollment->section_id)->values() as $rowIdx => $enrollment) {
                        $score = max(55, min(95, 72 + (($index * 7 + $rowIdx * 5) % 21)));
                        AssessmentMark::query()->firstOrCreate(
                            [
                                'assessment_id' => $assessment->id,
                                'student_enrollment_id' => $enrollment->id,
                            ],
                            [
                                'entered_by' => $teacher->user->id,
                                'marks_obtained' => $score,
                                'is_absent' => false,
                            ],
                        );
                    }
                }
            }

            $hasApprovedAttendance = AttendanceSession::query()
                ->where('school_id', $school->id)
                ->where('status', 'approved')
                ->exists();

            if (! $hasApprovedAttendance && $teacher instanceof Teacher && $teacher->user instanceof User) {
                $sessionDate = $activeMapping->term->starts_on->addDays(15)->toDateString();
                $session = AttendanceSession::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $activeMapping->academic_year_id,
                        'section_id' => $firstEnrollment->section_id,
                        'attendance_date' => $sessionDate,
                        'session_type' => 'daily',
                        'period_number' => 0,
                    ],
                    [
                        'recorded_by' => $teacher->user->id,
                        'status' => 'approved',
                        'submitted_at' => now(),
                        'reviewed_by' => $directorRole ? $director->id : $actor->id,
                        'reviewed_at' => now(),
                    ],
                );

                $statuses = ['present', 'present', 'late', 'excused', 'absent'];
                foreach ($enrollments->where('section_id', $firstEnrollment->section_id)->values() as $rowIdx => $enrollment) {
                    AttendanceRecord::query()->firstOrCreate(
                        [
                            'attendance_session_id' => $session->id,
                            'student_enrollment_id' => $enrollment->id,
                        ],
                        [
                            'recorded_by' => $teacher->user->id,
                            'status' => $statuses[$rowIdx % count($statuses)],
                            'marked_at' => now(),
                        ],
                    );
                }
            }
        }
    }

    /** @param array<string, mixed> $newValues */
    private function audit(
        User $actor,
        int $regionId,
        string $action,
        array $newValues,
        ?RegionalReportingPeriod $period = null,
        ?School $school = null,
        ?AcademicYear $year = null,
        ?Term $term = null,
    ): void {
        RegionalReportingAuditEvent::query()->create([
            'actor_user_id' => $actor->id,
            'actor_label' => $actor->email,
            'action' => $action,
            'region_id' => $regionId,
            'school_id' => $school?->id,
            'academic_year_id' => $year?->id,
            'term_id' => $term?->id,
            'regional_reporting_period_id' => $period?->id,
            'old_values' => null,
            'new_values' => $newValues,
        ]);
    }
}
