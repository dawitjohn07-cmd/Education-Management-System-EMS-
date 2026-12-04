<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AssessmentResultBatch;
use App\Models\AssessmentWorkflowEvent;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class DawitYohansDemoSectionSeeder extends Seeder
{
    /**
     * Populates clearly labeled [Demo] timetable, assignment, assessment/result, and attendance
     * records for student Dawit Yohans Gebre's active enrollment (UGR/4343/19) and his section's
     * teachers without modifying or overwriting any existing user, student, parent, or enrollment row.
     * Safe to rerun idempotently.
     *
     * @return array<string, int>
     */
    public function run(): array
    {
        $connectedDb = (string) (DB::selectOne('select current_database() as db')->db ?? '');
        $allowedDbs = app()->environment('testing') ? ['ems_test_database', 'ems_database'] : ['ems_database'];
        if (! in_array($connectedDb, $allowedDbs, true)) {
            throw new RuntimeException("Refusing to seed demo section on unexpected database '{$connectedDb}'.");
        }

        Mail::fake();

        return DB::transaction(function (): array {
            $student = Student::query()
                ->where('registration_number', 'UGR/4343/19')
                ->first();

            if ($student === null) {
                throw new RuntimeException('Target student Dawit Yohans Gebre (UGR/4343/19) was not found.');
            }

            $enrollment = StudentEnrollment::query()
                ->where('student_id', $student->id)
                ->where('status', 'active')
                ->orderByDesc('academic_year_id')
                ->first();

            if ($enrollment === null) {
                throw new RuntimeException('No active enrollment was found for Dawit Yohans Gebre (UGR/4343/19).');
            }

            $school = School::query()->findOrFail($student->school_id);

            $recordOfficer = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'record_officer'))
                ->whereHas('schools', fn ($q) => $q->where('schools.id', $school->id)->where('school_user.status', 'active'))
                ->orderBy('id')
                ->firstOrFail();

            $director = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'director'))
                ->whereHas('schools', fn ($q) => $q->where('schools.id', $school->id)->where('school_user.status', 'active'))
                ->orderBy('id')
                ->first() ?? $recordOfficer;

            $term1 = Term::query()
                ->where('academic_year_id', $enrollment->academic_year_id)
                ->orderBy('sequence')
                ->first();

            $physicsTeacher = Teacher::query()
                ->where('school_id', $school->id)
                ->where('status', 'active')
                ->whereHas('user', fn ($q) => $q->where('email', 'ydawit147@gmail.com'))
                ->with('user')
                ->first()
                ?? Teacher::query()
                    ->where('school_id', $school->id)
                    ->where('status', 'active')
                    ->with('user')
                    ->orderBy('id')
                    ->firstOrFail();

            $demoTeachers = Teacher::query()
                ->where('school_id', $school->id)
                ->where('status', 'active')
                ->with('user')
                ->get()
                ->keyBy('employee_number');

            $teacherFor = static fn (string $empNo): Teacher => $demoTeachers->get($empNo) ?? $physicsTeacher;

            $subjectDefs = [
                'PHY' => ['name' => 'Physics', 'code' => 'DEMO-PHY', 'teacher' => $physicsTeacher],
                'MATH' => ['name' => 'Mathematics', 'code' => 'DEMO-MATH', 'teacher' => $teacherFor('DEMO-T-001')],
                'ENG' => ['name' => 'English', 'code' => 'DEMO-ENG', 'teacher' => $teacherFor('DEMO-T-002')],
                'BIO' => ['name' => 'Biology', 'code' => 'DEMO-BIO', 'teacher' => $teacherFor('DEMO-T-003')],
                'HIST' => ['name' => 'History', 'code' => 'DEMO-HIST', 'teacher' => $teacherFor('DEMO-T-005')],
            ];

            $classSubjects = [];
            $teacherAssignments = [];
            $subjects = [];

            foreach ($subjectDefs as $key => $def) {
                $subject = Subject::query()->firstOrCreate(
                    ['school_id' => $school->id, 'code' => $def['code']],
                    ['name' => $def['name']],
                );
                $subjects[$key] = $subject;

                $classSubject = ClassSubject::query()->firstOrCreate([
                    'section_id' => $enrollment->section_id,
                    'subject_id' => $subject->id,
                ]);
                $classSubjects[$key] = $classSubject;

                $teacherAssignments[$key] = TeacherAssignment::query()->firstOrCreate([
                    'teacher_id' => $def['teacher']->id,
                    'class_subject_id' => $classSubject->id,
                ]);
            }

            // 1. Weekly Timetable (Mon-Sat only, no Sunday; conflict-free with all school teachers)
            $timetableSpecs = [
                ['day' => 1, 'period' => 1, 'start' => '08:00:00', 'end' => '08:45:00', 'sub' => 'PHY', 'status' => 'approved'],
                ['day' => 1, 'period' => 2, 'start' => '08:50:00', 'end' => '09:35:00', 'sub' => 'BIO', 'status' => 'approved'],
                ['day' => 1, 'period' => 3, 'start' => '09:45:00', 'end' => '10:30:00', 'sub' => 'MATH', 'status' => 'approved'],
                ['day' => 2, 'period' => 1, 'start' => '08:00:00', 'end' => '08:45:00', 'sub' => 'ENG', 'status' => 'approved'],
                ['day' => 2, 'period' => 2, 'start' => '08:50:00', 'end' => '09:35:00', 'sub' => 'PHY', 'status' => 'approved'],
                ['day' => 2, 'period' => 3, 'start' => '09:45:00', 'end' => '10:30:00', 'sub' => 'HIST', 'status' => 'approved'],
                ['day' => 3, 'period' => 1, 'start' => '08:00:00', 'end' => '08:45:00', 'sub' => 'MATH', 'status' => 'approved'],
                ['day' => 3, 'period' => 2, 'start' => '08:50:00', 'end' => '09:35:00', 'sub' => 'ENG', 'status' => 'approved'],
                ['day' => 3, 'period' => 3, 'start' => '09:45:00', 'end' => '10:30:00', 'sub' => 'HIST', 'status' => 'pending'],
                ['day' => 4, 'period' => 1, 'start' => '08:00:00', 'end' => '08:45:00', 'sub' => 'PHY', 'status' => 'approved'],
                ['day' => 4, 'period' => 2, 'start' => '08:50:00', 'end' => '09:35:00', 'sub' => 'BIO', 'status' => 'approved'],
                ['day' => 5, 'period' => 1, 'start' => '08:00:00', 'end' => '08:45:00', 'sub' => 'HIST', 'status' => 'approved'],
                ['day' => 5, 'period' => 2, 'start' => '08:50:00', 'end' => '09:35:00', 'sub' => 'MATH', 'status' => 'approved'],
                ['day' => 6, 'period' => 1, 'start' => '08:00:00', 'end' => '08:45:00', 'sub' => 'ENG', 'status' => 'approved'],
                ['day' => 6, 'period' => 2, 'start' => '08:50:00', 'end' => '09:35:00', 'sub' => 'PHY', 'status' => 'approved'],
            ];

            $timetablesCount = 0;
            foreach ($timetableSpecs as $spec) {
                $isApproved = $spec['status'] === 'approved';
                Timetable::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'weekday' => $spec['day'],
                        'period_number' => $spec['period'],
                    ],
                    [
                        'term_id' => $term1?->id,
                        'class_subject_id' => $classSubjects[$spec['sub']]->id,
                        'teacher_assignment_id' => $teacherAssignments[$spec['sub']]->id,
                        'starts_at' => $spec['start'],
                        'ends_at' => $spec['end'],
                        'status' => $spec['status'],
                        'created_by' => $recordOfficer->id,
                        'submitted_by' => $recordOfficer->id,
                        'submitted_at' => now()->subDays(3),
                        'reviewed_by' => $isApproved ? $director->id : null,
                        'reviewed_at' => $isApproved ? now()->subDays(2) : null,
                        'review_note' => null,
                    ],
                );
                $timetablesCount++;
            }

            // 2. Clearly labeled [Demo] Assignments & Submissions
            $assignmentSpecs = [
                [
                    'sub' => 'PHY',
                    'title' => '[Demo] Grade 6 Physics — Motion & Measurement',
                    'instructions' => 'Demo sample assignment: Explain speed vs. velocity and convert 36 km/h to m/s.',
                    'due_at' => now()->addDays(4)->setTime(16, 0),
                    'max' => 20,
                    'status' => 'published',
                    'submission' => [
                        'answer' => 'Demo sample submission: Speed is scalar, velocity includes direction. 36 km/h = 10 m/s.',
                        'status' => 'graded',
                        'score' => 18.00,
                        'feedback' => 'Demo sample feedback: Accurate conversion and clear explanation.',
                    ],
                ],
                [
                    'sub' => 'MATH',
                    'title' => '[Demo] Grade 6 Mathematics — Fractions & Ratios',
                    'instructions' => 'Demo sample assignment: Simplify five equivalent ratios and show your steps.',
                    'due_at' => now()->addDays(6)->setTime(16, 0),
                    'max' => 25,
                    'status' => 'published',
                    'submission' => [
                        'answer' => 'Demo sample submission: Simplified 12:18 = 2:3 and 15:25 = 3:5 with step-by-step factors.',
                        'status' => 'submitted',
                        'score' => null,
                        'feedback' => null,
                    ],
                ],
                [
                    'sub' => 'ENG',
                    'title' => '[Demo] Grade 6 English — Reading Comprehension',
                    'instructions' => 'Demo sample assignment: Write a short paragraph summarizing the main idea of Chapter 3.',
                    'due_at' => now()->addDays(9)->setTime(16, 0),
                    'max' => 15,
                    'status' => 'published',
                    'submission' => null,
                ],
                [
                    'sub' => 'PHY',
                    'title' => '[Demo] Grade 6 Physics — Draft Lab Notes',
                    'instructions' => 'Demo draft assignment (not yet published to students or parents).',
                    'due_at' => now()->addDays(12)->setTime(16, 0),
                    'max' => 10,
                    'status' => 'draft',
                    'submission' => null,
                ],
            ];

            $assignmentsCount = 0;
            $submissionsCount = 0;
            foreach ($assignmentSpecs as $spec) {
                $teacher = $subjectDefs[$spec['sub']]['teacher'];
                $assignment = Assignment::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'title' => $spec['title'],
                    ],
                    [
                        'term_id' => $term1?->id,
                        'class_subject_id' => $classSubjects[$spec['sub']]->id,
                        'teacher_assignment_id' => $teacherAssignments[$spec['sub']]->id,
                        'created_by' => $teacher->user_id,
                        'instructions' => $spec['instructions'],
                        'due_at' => $spec['due_at'],
                        'maximum_score' => $spec['max'],
                        'status' => $spec['status'],
                        'published_at' => $spec['status'] === 'published' ? now()->subDays(2) : null,
                    ],
                );
                $assignmentsCount++;

                if ($spec['submission'] !== null) {
                    $sub = $spec['submission'];
                    AssignmentSubmission::query()->firstOrCreate(
                        [
                            'assignment_id' => $assignment->id,
                            'student_enrollment_id' => $enrollment->id,
                        ],
                        [
                            'answer' => $sub['answer'],
                            'status' => $sub['status'],
                            'submitted_at' => now()->subDay(),
                            'score' => $sub['score'],
                            'feedback' => $sub['feedback'],
                            'graded_by' => $sub['status'] === 'graded' ? $teacher->user_id : null,
                            'graded_at' => $sub['status'] === 'graded' ? now()->subHours(6) : null,
                        ],
                    );
                    $submissionsCount++;
                }
            }

            // 3. Clearly labeled [Demo] Assessments, Published Marks & Workflow History
            $assessmentSpecs = [
                [
                    'sub' => 'PHY',
                    'title' => '[Demo] Term 1 Physics Quiz',
                    'type' => 'Quiz',
                    'max' => 100,
                    'date' => '2026-11-24',
                    'batch_status' => 'published',
                    'marks' => 86.00,
                    'feedback' => 'Demo sample: Strong understanding of measurement units.',
                ],
                [
                    'sub' => 'MATH',
                    'title' => '[Demo] Term 1 Mathematics Test',
                    'type' => 'Test',
                    'max' => 100,
                    'date' => '2026-11-26',
                    'batch_status' => 'published',
                    'marks' => 91.00,
                    'feedback' => 'Demo sample: Consistent accuracy on fraction operations.',
                ],
                [
                    'sub' => 'ENG',
                    'title' => '[Demo] Term 1 English Quiz',
                    'type' => 'Quiz',
                    'max' => 100,
                    'date' => '2026-11-28',
                    'batch_status' => 'published',
                    'marks' => 84.00,
                    'feedback' => 'Demo sample: Clear paragraph structure and vocabulary.',
                ],
                [
                    'sub' => 'BIO',
                    'title' => '[Demo] Term 1 Biology Quiz (Awaiting Publication)',
                    'type' => 'Quiz',
                    'max' => 100,
                    'date' => '2026-12-01',
                    'batch_status' => 'submitted',
                    'marks' => 78.00,
                    'feedback' => 'Demo sample: Submitted for Director review (not yet visible to student/parent).',
                ],
            ];

            $assessmentsCount = 0;
            foreach ($assessmentSpecs as $spec) {
                $teacher = $subjectDefs[$spec['sub']]['teacher'];
                $isPublished = $spec['batch_status'] === 'published';

                $assessment = Assessment::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'subject_id' => $subjects[$spec['sub']]->id,
                        'title' => $spec['title'],
                    ],
                    [
                        'term_id' => $term1?->id,
                        'school_class_id' => $enrollment->school_class_id,
                        'teacher_id' => $teacher->id,
                        'created_by' => $teacher->user_id,
                        'type' => $spec['type'],
                        'description' => 'Local demonstration assessment record for Grade 6 Section B.',
                        'maximum_marks' => $spec['max'],
                        'assessment_date' => $spec['date'],
                        'status' => $isPublished ? 'closed' : 'open',
                    ],
                );
                $assessmentsCount++;

                $batch = AssessmentResultBatch::query()->firstOrCreate(
                    ['assessment_id' => $assessment->id],
                    [
                        'status' => $spec['batch_status'],
                        'submitted_by' => $teacher->user_id,
                        'submitted_at' => now()->subDays(3),
                        'reviewed_by' => $isPublished ? $director->id : null,
                        'reviewed_at' => $isPublished ? now()->subDays(2) : null,
                        'review_note' => $isPublished ? 'Demo sample: Approved for demonstration.' : null,
                        'published_by' => $isPublished ? $director->id : null,
                        'published_at' => $isPublished ? now()->subDay() : null,
                        'revision' => 1,
                    ],
                );

                AssessmentMark::query()->firstOrCreate(
                    [
                        'assessment_id' => $assessment->id,
                        'student_enrollment_id' => $enrollment->id,
                    ],
                    [
                        'entered_by' => $teacher->user_id,
                        'marks_obtained' => $spec['marks'],
                        'feedback' => $spec['feedback'],
                    ],
                );

                AssessmentWorkflowEvent::query()->firstOrCreate(
                    [
                        'assessment_id' => $assessment->id,
                        'event' => 'results_submitted',
                    ],
                    [
                        'assessment_result_batch_id' => $batch->id,
                        'actor_id' => $teacher->user_id,
                        'from_status' => 'draft',
                        'to_status' => 'submitted',
                        'note' => 'Demo sample submission.',
                        'occurred_at' => now()->subDays(3),
                    ],
                );

                if ($isPublished) {
                    AssessmentWorkflowEvent::query()->firstOrCreate(
                        [
                            'assessment_id' => $assessment->id,
                            'event' => 'results_approved',
                        ],
                        [
                            'assessment_result_batch_id' => $batch->id,
                            'actor_id' => $director->id,
                            'from_status' => 'submitted',
                            'to_status' => 'approved',
                            'note' => 'Demo sample approval.',
                            'occurred_at' => now()->subDays(2),
                        ],
                    );
                    AssessmentWorkflowEvent::query()->firstOrCreate(
                        [
                            'assessment_id' => $assessment->id,
                            'event' => 'results_published',
                        ],
                        [
                            'assessment_result_batch_id' => $batch->id,
                            'actor_id' => $director->id,
                            'from_status' => 'approved',
                            'to_status' => 'published',
                            'note' => 'Demo sample publication.',
                            'occurred_at' => now()->subDay(),
                        ],
                    );
                }
            }

            // 4. Clearly labeled [Demo] Attendance Sessions & Records
            $attendanceSpecs = [
                ['date' => '2026-11-30', 'type' => 'daily', 'period' => 0, 'session_status' => 'approved', 'mark' => 'present', 'sub' => 'PHY'],
                ['date' => '2026-12-01', 'type' => 'daily', 'period' => 0, 'session_status' => 'approved', 'mark' => 'present', 'sub' => 'MATH'],
                ['date' => '2026-12-02', 'type' => 'periodic', 'period' => 1, 'session_status' => 'approved', 'mark' => 'late', 'sub' => 'PHY'],
                ['date' => '2026-12-03', 'type' => 'daily', 'period' => 0, 'session_status' => 'approved', 'mark' => 'excused', 'sub' => 'ENG'],
                ['date' => '2026-12-04', 'type' => 'daily', 'period' => 0, 'session_status' => 'submitted', 'mark' => 'present', 'sub' => 'PHY'],
                ['date' => '2026-11-29', 'type' => 'daily', 'period' => 0, 'session_status' => 'draft', 'mark' => 'absent', 'sub' => 'PHY'],
            ];

            $attendanceSessionsCount = 0;
            foreach ($attendanceSpecs as $spec) {
                $teacher = $subjectDefs[$spec['sub']]['teacher'];
                $isApproved = $spec['session_status'] === 'approved';
                $isDraft = $spec['session_status'] === 'draft';

                $session = AttendanceSession::query()->firstOrCreate(
                    [
                        'section_id' => $enrollment->section_id,
                        'attendance_date' => $spec['date'],
                        'session_type' => $spec['type'],
                        'period_number' => $spec['period'],
                    ],
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'recorded_by' => $teacher->user_id,
                        'reviewed_by' => $isApproved ? $director->id : null,
                        'status' => $spec['session_status'],
                        'submitted_at' => $isDraft ? null : now()->subDay(),
                        'reviewed_at' => $isApproved ? now()->subHours(12) : null,
                        'review_note' => null,
                    ],
                );
                $attendanceSessionsCount++;

                AttendanceRecord::query()->firstOrCreate(
                    [
                        'attendance_session_id' => $session->id,
                        'student_enrollment_id' => $enrollment->id,
                    ],
                    [
                        'recorded_by' => $teacher->user_id,
                        'status' => $spec['mark'],
                        'notes' => 'Demo sample attendance entry for local demonstration.',
                        'marked_at' => now()->subDay(),
                    ],
                );
            }

            return [
                'class_subjects' => count($classSubjects),
                'timetables' => $timetablesCount,
                'assignments' => $assignmentsCount,
                'submissions' => $submissionsCount,
                'assessments' => $assessmentsCount,
                'attendance_sessions' => $attendanceSessionsCount,
            ];
        });
    }
}
