<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentResultBatch;
use App\Models\AssessmentWorkflowEvent;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\Message;
use App\Models\RegionalReportingAuditEvent;
use App\Models\RegionalReportingPeriod;
use App\Models\RegionalSubject;
use App\Models\School;
use App\Models\SchoolSubjectRegionalSubject;
use App\Models\SchoolTermReportingPeriod;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Notifications\EmsMessageNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class FullEmsDemoDatasetSeeder extends Seeder
{
    /**
     * Populate all remaining role-scoped EMS workflows (attendance, assignments,
     * messages, assessment workflow events, notifications, and regional reporting)
     * on top of RecordOfficerDemoDatasetSeeder. Safe to rerun idempotently.
     *
     * @return array<string, int>
     */
    public function run(): array
    {
        $connectedDb = (string) (DB::selectOne('select current_database() as db')->db ?? '');
        $allowedDbs = app()->environment('testing') ? ['ems_test_database', 'ems_database'] : ['ems_database'];
        if (! in_array($connectedDb, $allowedDbs, true)) {
            throw new RuntimeException("Refusing to seed demo dataset on unexpected database '{$connectedDb}'.");
        }

        Mail::fake();

        // Ensure base Record Officer school/cohort/student/teacher/parent/assessment dataset exists idempotently.
        $this->call(RecordOfficerDemoDatasetSeeder::class);

        return DB::transaction(function (): array {
            $recordOfficer = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'record_officer'))
                ->whereHas('schools', fn ($q) => $q->where('school_user.status', 'active'))
                ->orderBy('id')
                ->firstOrFail();

            /** @var School $school */
            $school = $recordOfficer->schools()
                ->wherePivot('status', 'active')
                ->orderBy('schools.id')
                ->firstOrFail();

            $director = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'director'))
                ->whereHas('schools', fn ($q) => $q->where('schools.id', $school->id)->where('school_user.status', 'active'))
                ->orderBy('id')
                ->first() ?? $recordOfficer;

            $educationOfficer = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'education_officer'))
                ->whereHas('educationOfficerProfile')
                ->orderBy('id')
                ->first();

            $currentYear = AcademicYear::query()
                ->where('school_id', $school->id)
                ->where('is_current', true)
                ->where('status', 'active')
                ->firstOrFail();

            $term1 = Term::query()->where('academic_year_id', $currentYear->id)->where('name', 'Term 1')->firstOrFail();
            $term2 = Term::query()->where('academic_year_id', $currentYear->id)->where('name', 'Term 2')->firstOrFail();

            $demoTeachers = Teacher::query()
                ->where('school_id', $school->id)
                ->where('employee_number', 'like', 'DEMO-T-%')
                ->with('user')
                ->orderBy('employee_number')
                ->get()
                ->keyBy('employee_number');

            $demoSubjects = Subject::query()
                ->where('school_id', $school->id)
                ->where('code', 'like', 'DEMO-%')
                ->get()
                ->keyBy('code');

            $demoStudents = Student::query()
                ->where('school_id', $school->id)
                ->where('registration_number', 'like', 'DEMO-ST-%')
                ->with(['user', 'parents.user'])
                ->orderBy('registration_number')
                ->get()
                ->keyBy('registration_number');

            $enrollmentsByStudentId = StudentEnrollment::query()
                ->where('academic_year_id', $currentYear->id)
                ->where('status', 'active')
                ->whereIn('student_id', $demoStudents->pluck('id'))
                ->get()
                ->keyBy('student_id');

            $cohortSections = [
                0 => Section::query()->findOrFail($enrollmentsByStudentId[$demoStudents['DEMO-ST-001']->id]->section_id),
                1 => Section::query()->findOrFail($enrollmentsByStudentId[$demoStudents['DEMO-ST-011']->id]->section_id),
                2 => Section::query()->findOrFail($enrollmentsByStudentId[$demoStudents['DEMO-ST-021']->id]->section_id),
            ];

            // 1. Attendance sessions & records across all 3 cohorts (approved, submitted, draft, rejected)
            $sessionSpecs = [
                ['cohort' => 0, 'emp' => 'DEMO-T-001', 'date' => '2026-11-30', 'type' => 'daily', 'period' => 0, 'status' => 'approved', 'note' => null],
                ['cohort' => 0, 'emp' => 'DEMO-T-002', 'date' => '2026-12-01', 'type' => 'periodic', 'period' => 2, 'status' => 'approved', 'note' => null],
                ['cohort' => 1, 'emp' => 'DEMO-T-003', 'date' => '2026-12-02', 'type' => 'daily', 'period' => 0, 'status' => 'approved', 'note' => null],
                ['cohort' => 1, 'emp' => 'DEMO-T-004', 'date' => '2026-12-03', 'type' => 'homeroom', 'period' => 0, 'status' => 'submitted', 'note' => null],
                ['cohort' => 2, 'emp' => 'DEMO-T-005', 'date' => '2026-12-03', 'type' => 'daily', 'period' => 0, 'status' => 'draft', 'note' => null],
                ['cohort' => 2, 'emp' => 'DEMO-T-001', 'date' => '2026-11-28', 'type' => 'periodic', 'period' => 1, 'status' => 'rejected', 'note' => 'Verify late arrivals for period 1 and resubmit.'],
            ];

            $attendanceSessionsCount = 0;
            $attendanceRecordsCount = 0;

            foreach ($sessionSpecs as $sIdx => $spec) {
                $section = $cohortSections[$spec['cohort']];
                $teacherUser = $demoTeachers[$spec['emp']]->user;

                $session = AttendanceSession::query()->firstOrCreate(
                    [
                        'section_id' => $section->id,
                        'attendance_date' => $spec['date'],
                        'session_type' => $spec['type'],
                        'period_number' => $spec['period'],
                    ],
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $currentYear->id,
                        'recorded_by' => $teacherUser->id,
                        'reviewed_by' => in_array($spec['status'], ['approved', 'rejected'], true) ? $director->id : null,
                        'status' => $spec['status'],
                        'submitted_at' => $spec['status'] === 'draft' ? null : now()->subDays(max(1, 5 - $sIdx)),
                        'reviewed_at' => in_array($spec['status'], ['approved', 'rejected'], true) ? now()->subDays(max(1, 4 - $sIdx)) : null,
                        'review_note' => $spec['note'],
                    ],
                );
                $attendanceSessionsCount++;

                $startReg = ($spec['cohort'] * 10) + 1;
                for ($n = $startReg; $n < $startReg + 10; $n++) {
                    $student = $demoStudents[sprintf('DEMO-ST-%03d', $n)];
                    $enrollment = $enrollmentsByStudentId[$student->id];
                    $attStatus = match (($n + $sIdx) % 10) {
                        0 => 'absent',
                        3 => 'late',
                        7 => 'excused',
                        default => 'present',
                    };

                    AttendanceRecord::query()->firstOrCreate(
                        [
                            'attendance_session_id' => $session->id,
                            'student_enrollment_id' => $enrollment->id,
                        ],
                        [
                            'recorded_by' => $teacherUser->id,
                            'status' => $attStatus,
                            'notes' => $attStatus === 'excused' ? 'Parent note received.' : null,
                            'marked_at' => now()->subDays(max(1, 5 - $sIdx)),
                        ],
                    );
                    $attendanceRecordsCount++;
                }
            }

            // 2. Assessment workflow events for seeded result batches
            $workflowEventsCount = 0;
            $demoAssessments = Assessment::query()
                ->where('school_id', $school->id)
                ->whereIn('subject_id', $demoSubjects->pluck('id'))
                ->whereIn('teacher_id', $demoTeachers->pluck('id'))
                ->with('resultBatch')
                ->get();

            foreach ($demoAssessments as $assessment) {
                $batch = $assessment->resultBatch;
                if (! $batch instanceof AssessmentResultBatch) {
                    continue;
                }

                $steps = [['event' => 'submitted', 'from' => 'draft', 'to' => 'submitted', 'actor' => $batch->submitted_by, 'at' => $batch->submitted_at ?? now()->subDays(5)]];
                if (in_array($batch->status, ['approved', 'published'], true)) {
                    $steps[] = ['event' => 'approved', 'from' => 'submitted', 'to' => 'approved', 'actor' => $batch->reviewed_by ?? $director->id, 'at' => $batch->reviewed_at ?? now()->subDays(4)];
                }
                if ($batch->status === 'published') {
                    $steps[] = ['event' => 'published', 'from' => 'approved', 'to' => 'published', 'actor' => $batch->published_by ?? $director->id, 'at' => $batch->published_at ?? now()->subDays(3)];
                }

                foreach ($steps as $step) {
                    AssessmentWorkflowEvent::query()->firstOrCreate(
                        [
                            'assessment_id' => $assessment->id,
                            'assessment_result_batch_id' => $batch->id,
                            'event' => $step['event'],
                        ],
                        [
                            'actor_id' => $step['actor'],
                            'from_status' => $step['from'],
                            'to_status' => $step['to'],
                            'occurred_at' => $step['at'],
                        ],
                    );
                    $workflowEventsCount++;
                }
            }

            // 3. Assignments & Submissions (published & draft; submitted & graded submissions)
            $assignmentSpecs = [
                [
                    'cohort' => 0, 'code' => 'DEMO-MATH', 'emp' => 'DEMO-T-001',
                    'title' => 'Grade 7 Linear Equations Set', 'legacy' => 'DEMO Grade 7 Linear Equations Set',
                    'instructions' => 'Solve problems 1-8 and show each algebraic step.',
                    'due' => now()->addDays(4), 'max' => 20, 'status' => 'published', 'term' => $term1->id,
                    'subs' => [
                        ['st' => 1, 'status' => 'graded', 'score' => 18.5, 'feedback' => 'Clear step-by-step work.', 'answer' => 'Completed problems 1 to 8 showing balancing steps for each equation.'],
                        ['st' => 2, 'status' => 'submitted', 'score' => null, 'feedback' => null, 'answer' => 'Solved problems 1 to 8; checked solutions by substitution.'],
                        ['st' => 3, 'status' => 'graded', 'score' => 16.0, 'feedback' => 'Check sign change in question 6.', 'answer' => 'Submitted full solutions for problems 1 through 8.'],
                    ],
                ],
                [
                    'cohort' => 0, 'code' => 'DEMO-ENG', 'emp' => 'DEMO-T-002',
                    'title' => 'Grade 7 Reading Reflection', 'legacy' => 'DEMO Grade 7 Reading Reflection',
                    'instructions' => 'Write two paragraphs summarizing the chapter theme and character motivation.',
                    'due' => now()->addDays(6), 'max' => 15, 'status' => 'published', 'term' => $term1->id,
                    'subs' => [
                        ['st' => 1, 'status' => 'submitted', 'score' => null, 'feedback' => null, 'answer' => 'The protagonist learns responsibility after helping classmates prepare for the science exhibition.'],
                        ['st' => 4, 'status' => 'graded', 'score' => 14.0, 'feedback' => 'Well-structured paragraphs.', 'answer' => 'Summary covers the central conflict and resolution in two concise paragraphs.'],
                    ],
                ],
                [
                    'cohort' => 1, 'code' => 'DEMO-BIO', 'emp' => 'DEMO-T-003',
                    'title' => 'Grade 8 Cell Structure Summary', 'legacy' => 'DEMO Grade 8 Cell Structure Summary',
                    'instructions' => 'Compare plant and animal cell organelles in a concise written response.',
                    'due' => now()->addDays(5), 'max' => 25, 'status' => 'published', 'term' => $term1->id,
                    'subs' => [
                        ['st' => 11, 'status' => 'graded', 'score' => 23.0, 'feedback' => 'Accurate comparison of chloroplasts and cell wall.', 'answer' => 'Plant cells contain chloroplasts, a rigid cell wall, and a large central vacuole unlike animal cells.'],
                        ['st' => 12, 'status' => 'submitted', 'score' => null, 'feedback' => null, 'answer' => 'Listed mitochondria, nucleus, ribosomes, and explained differences in cell walls and plastids.'],
                    ],
                ],
                [
                    'cohort' => 2, 'code' => 'DEMO-CHEM', 'emp' => 'DEMO-T-004',
                    'title' => 'Grade 9 Stoichiometry Practice', 'legacy' => 'DEMO Grade 9 Stoichiometry Practice',
                    'instructions' => 'Balance the five chemical equations and compute molar ratios.',
                    'due' => now()->addDays(7), 'max' => 30, 'status' => 'published', 'term' => $term1->id,
                    'subs' => [
                        ['st' => 21, 'status' => 'graded', 'score' => 28.0, 'feedback' => 'All molar ratios verified.', 'answer' => 'Balanced all 5 reactions and calculated limiting reagent quantities.'],
                        ['st' => 22, 'status' => 'submitted', 'score' => null, 'feedback' => null, 'answer' => 'Balanced equations 1 through 5 with molar mass calculations included.'],
                    ],
                ],
                [
                    'cohort' => 1, 'code' => 'DEMO-HIST', 'emp' => 'DEMO-T-005',
                    'title' => 'Grade 8 Trade Routes Draft', 'legacy' => 'DEMO Grade 8 Trade Routes Draft',
                    'instructions' => 'Draft essay prompt on historical trade corridors.',
                    'due' => now()->addDays(12), 'max' => 20, 'status' => 'draft', 'term' => $term2->id,
                    'subs' => [],
                ],
                [
                    'cohort' => 2, 'code' => 'DEMO-MATH', 'emp' => 'DEMO-T-001',
                    'title' => 'Grade 9 Quadratic Functions Draft', 'legacy' => 'DEMO Grade 9 Quadratic Functions Draft',
                    'instructions' => 'Graphing practice worksheet (draft, not yet published to students).',
                    'due' => now()->addDays(14), 'max' => 25, 'status' => 'draft', 'term' => $term2->id,
                    'subs' => [],
                ],
            ];

            $assignmentsCount = 0;
            $submissionsCount = 0;

            foreach ($assignmentSpecs as $aSpec) {
                $section = $cohortSections[$aSpec['cohort']];
                $subject = $demoSubjects[$aSpec['code']];
                $teacher = $demoTeachers[$aSpec['emp']];
                $classSubject = ClassSubject::query()->where('section_id', $section->id)->where('subject_id', $subject->id)->firstOrFail();
                $teacherAssignment = TeacherAssignment::query()->where('teacher_id', $teacher->id)->where('class_subject_id', $classSubject->id)->firstOrFail();

                $assignment = Assignment::query()
                    ->where('school_id', $school->id)
                    ->where('section_id', $section->id)
                    ->where('class_subject_id', $classSubject->id)
                    ->whereIn('title', [$aSpec['title'], $aSpec['legacy']])
                    ->first();

                if ($assignment instanceof Assignment) {
                    if ($assignment->title !== $aSpec['title']) {
                        $assignment->forceFill(['title' => $aSpec['title']])->save();
                    }
                } else {
                    $assignment = Assignment::query()->create([
                        'school_id' => $school->id,
                        'section_id' => $section->id,
                        'class_subject_id' => $classSubject->id,
                        'title' => $aSpec['title'],
                        'academic_year_id' => $currentYear->id,
                        'term_id' => $aSpec['term'],
                        'teacher_assignment_id' => $teacherAssignment->id,
                        'created_by' => $teacher->user->id,
                        'instructions' => $aSpec['instructions'],
                        'due_at' => $aSpec['due'],
                        'maximum_score' => $aSpec['max'],
                        'status' => $aSpec['status'],
                        'published_at' => $aSpec['status'] === 'published' ? now()->subDays(2) : null,
                    ]);
                }
                $assignmentsCount++;

                foreach ($aSpec['subs'] as $subSpec) {
                    $student = $demoStudents[sprintf('DEMO-ST-%03d', $subSpec['st'])];
                    $enrollment = $enrollmentsByStudentId[$student->id];

                    AssignmentSubmission::query()->firstOrCreate(
                        [
                            'assignment_id' => $assignment->id,
                            'student_enrollment_id' => $enrollment->id,
                        ],
                        [
                            'answer' => $subSpec['answer'],
                            'status' => $subSpec['status'],
                            'submitted_at' => now()->subDay(),
                            'score' => $subSpec['score'],
                            'feedback' => $subSpec['feedback'],
                            'graded_by' => $subSpec['status'] === 'graded' ? $teacher->user->id : null,
                            'graded_at' => $subSpec['status'] === 'graded' ? now()->subHours(6) : null,
                        ],
                    );
                    $submissionsCount++;
                }
            }

            // 4. Student-scoped Teacher <-> Student & Teacher <-> Parent messages + database notifications
            $messageSpecs = [
                ['st' => 1, 'emp' => 'DEMO-T-001', 'dir' => 't_to_parent', 'body' => 'Hana demonstrated strong problem-solving skills in Grade 7 Mathematics this week.', 'read' => true],
                ['st' => 1, 'emp' => 'DEMO-T-001', 'dir' => 'parent_to_t', 'body' => 'Thank you for the update! She enjoyed the linear equations practice set.', 'read' => true],
                ['st' => 1, 'emp' => 'DEMO-T-002', 'dir' => 't_to_student', 'body' => 'Please review your English reading reflection draft before the deadline.', 'read' => false],
                ['st' => 2, 'emp' => 'DEMO-T-001', 'dir' => 't_to_parent', 'body' => 'Biniam submitted his Mathematics assignment on time.', 'read' => false],
                ['st' => 11, 'emp' => 'DEMO-T-003', 'dir' => 't_to_parent', 'body' => 'Liya scored 23/25 on her Biology cell structure summary.', 'read' => false],
                ['st' => 11, 'emp' => 'DEMO-T-003', 'dir' => 'student_to_t', 'body' => 'Could we review chloroplast diagrams during tomorrow’s lab period?', 'read' => true],
                ['st' => 21, 'emp' => 'DEMO-T-004', 'dir' => 't_to_student', 'body' => 'Well done on balancing all five stoichiometry equations.', 'read' => false],
            ];

            $messagesCount = 0;
            foreach ($messageSpecs as $mIdx => $mSpec) {
                $student = $demoStudents[sprintf('DEMO-ST-%03d', $mSpec['st'])];
                $enrollment = $enrollmentsByStudentId[$student->id];
                $teacherUser = $demoTeachers[$mSpec['emp']]->user;
                $parentUser = $student->parents->first()?->user;

                [$sender, $recipient] = match ($mSpec['dir']) {
                    't_to_parent' => [$teacherUser, $parentUser],
                    'parent_to_t' => [$parentUser, $teacherUser],
                    't_to_student' => [$teacherUser, $student->user],
                    'student_to_t' => [$student->user, $teacherUser],
                };

                if (! $sender instanceof User || ! $recipient instanceof User) {
                    continue;
                }

                $message = Message::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'student_id' => $student->id,
                        'sender_id' => $sender->id,
                        'recipient_id' => $recipient->id,
                        'body' => $mSpec['body'],
                    ],
                    [
                        'section_id' => $enrollment->section_id,
                        'read_at' => $mSpec['read'] ? now()->subHours(4 + $mIdx) : null,
                    ],
                );
                $messagesCount++;

                if ($message->wasRecentlyCreated) {
                    $recipient->notify(new EmsMessageNotification(
                        'new_message',
                        'New school message',
                        'You received a message about '.$student->first_name.' '.$student->last_name.'.',
                        (int) $message->id,
                    ));
                }
            }

            // 5. Regional reporting periods, shared subjects, and school term/subject mappings
            $regionalPeriodsCount = 0;
            $regionalSubjectsCount = 0;

            if ($educationOfficer instanceof User) {
                $regionId = (int) $school->region_id;

                $regPeriod1 = RegionalReportingPeriod::query()->firstOrCreate(
                    ['region_id' => $regionId, 'label' => '2026-2027 Term 1'],
                    ['starts_on' => '2026-09-05', 'ends_on' => '2027-01-31', 'status' => 'active', 'created_by' => $educationOfficer->id],
                );
                RegionalReportingPeriod::query()->firstOrCreate(
                    ['region_id' => $regionId, 'label' => '2026-2027 Term 2'],
                    ['starts_on' => '2027-02-01', 'ends_on' => '2027-06-30', 'status' => 'active', 'created_by' => $educationOfficer->id],
                );
                RegionalReportingPeriod::query()->firstOrCreate(
                    ['region_id' => $regionId, 'label' => '2025-2026 Term 3'],
                    ['starts_on' => '2026-04-01', 'ends_on' => '2026-06-30', 'status' => 'archived', 'created_by' => $educationOfficer->id],
                );
                $regionalPeriodsCount = 3;

                $catalogSpecs = [
                    ['code' => 'REG-MATH', 'name' => 'Mathematics', 'status' => 'active', 'local' => 'DEMO-MATH'],
                    ['code' => 'REG-ENG', 'name' => 'English', 'status' => 'active', 'local' => 'DEMO-ENG'],
                    ['code' => 'REG-BIO', 'name' => 'Biology', 'status' => 'active', 'local' => 'DEMO-BIO'],
                    ['code' => 'REG-CHEM', 'name' => 'Chemistry', 'status' => 'active', 'local' => 'DEMO-CHEM'],
                    ['code' => 'REG-CIV', 'name' => 'Civics', 'status' => 'inactive', 'local' => null],
                ];

                foreach ($catalogSpecs as $cat) {
                    $regSub = RegionalSubject::query()->firstOrCreate(
                        ['region_id' => $regionId, 'code' => $cat['code']],
                        ['name' => $cat['name'], 'status' => $cat['status'], 'created_by' => $educationOfficer->id],
                    );
                    $regionalSubjectsCount++;

                    if ($cat['local'] !== null && isset($demoSubjects[$cat['local']])) {
                        $localSubject = $demoSubjects[$cat['local']];
                        SchoolSubjectRegionalSubject::query()->firstOrCreate(
                            ['subject_id' => $localSubject->id],
                            [
                                'school_id' => $school->id,
                                'region_id' => $regionId,
                                'regional_subject_id' => $regSub->id,
                                'mapped_by' => $director->id,
                            ],
                        );
                    }
                }

                // Map Term 1 only; leave Term 2 unmapped to illustrate explicit exclusion transparency.
                SchoolTermReportingPeriod::query()->firstOrCreate(
                    ['term_id' => $term1->id],
                    [
                        'academic_year_id' => $currentYear->id,
                        'school_id' => $school->id,
                        'region_id' => $regionId,
                        'regional_reporting_period_id' => $regPeriod1->id,
                        'mapped_by' => $director->id,
                    ],
                );

                RegionalReportingAuditEvent::query()->firstOrCreate(
                    ['region_id' => $regionId, 'regional_reporting_period_id' => $regPeriod1->id, 'action' => 'period_created'],
                    [
                        'actor_user_id' => $educationOfficer->id,
                        'actor_label' => $educationOfficer->name,
                        'school_id' => null,
                        'new_values' => ['label' => $regPeriod1->label, 'status' => $regPeriod1->status],
                    ],
                );
            }

            return [
                'school_id' => (int) $school->id,
                'attendance_sessions' => $attendanceSessionsCount,
                'attendance_records' => $attendanceRecordsCount,
                'assessment_workflow_events' => $workflowEventsCount,
                'assignments' => $assignmentsCount,
                'assignment_submissions' => $submissionsCount,
                'messages' => $messagesCount,
                'regional_periods' => $regionalPeriodsCount,
                'regional_subjects' => $regionalSubjectsCount,
            ];
        });
    }
}
