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
use App\Models\ExamSchedule;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\StudentIdCard;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DawitYohansDemoSectionSeeder extends Seeder
{
    /**
     * Populates persisted timetable, exam schedule, assignment, assessment/result,
     * attendance, student document, and student ID card records for Dawit Yohans Gebre's
     * active enrollment (UGR/4343/19) and his section's teachers without modifying or
     * overwriting any existing user, student, parent, or enrollment row.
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

            $terms = Term::query()
                ->where('academic_year_id', $enrollment->academic_year_id)
                ->orderBy('sequence')
                ->get();
            $term1 = $terms->first();
            $term2 = $terms->get(1) ?? $term1;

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

            // 2. Exam Schedules (conflict-free across sections & teachers, exercising approved, pending, draft, rejected)
            $examSpecs = [
                ['sub' => 'PHY', 'title' => 'Grade 6 Term 1 Physics Final', 'term' => $term1?->id, 'date' => '2027-01-19', 'start' => '08:30', 'end' => '10:00', 'room' => 'Lab C', 'status' => 'approved', 'note' => null],
                ['sub' => 'MATH', 'title' => 'Grade 6 Term 1 Mathematics Final', 'term' => $term1?->id, 'date' => '2027-01-20', 'start' => '08:30', 'end' => '10:30', 'room' => 'Room 104', 'status' => 'approved', 'note' => null],
                ['sub' => 'ENG', 'title' => 'Grade 6 Term 1 English Final', 'term' => $term1?->id, 'date' => '2027-01-21', 'start' => '08:30', 'end' => '10:00', 'room' => 'Room 104', 'status' => 'approved', 'note' => null],
                ['sub' => 'BIO', 'title' => 'Grade 6 Term 1 Biology Final', 'term' => $term1?->id, 'date' => '2027-01-22', 'start' => '08:30', 'end' => '10:00', 'room' => 'Lab A', 'status' => 'pending', 'note' => null],
                ['sub' => 'PHY', 'title' => 'Grade 6 Term 2 Physics Midterm', 'term' => $term2?->id, 'date' => '2027-03-12', 'start' => '09:00', 'end' => '10:30', 'room' => 'Lab C', 'status' => 'draft', 'note' => null],
                ['sub' => 'HIST', 'title' => 'Grade 6 Term 2 History Midterm', 'term' => $term2?->id, 'date' => '2027-03-13', 'start' => '13:00', 'end' => '14:30', 'room' => 'Room 104', 'status' => 'rejected', 'note' => 'Please move this exam to a morning session.'],
            ];

            $examsCount = 0;
            foreach ($examSpecs as $ex) {
                $teacher = $subjectDefs[$ex['sub']]['teacher'];
                ExamSchedule::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'title' => $ex['title'],
                    ],
                    [
                        'term_id' => $ex['term'],
                        'school_class_id' => $enrollment->school_class_id,
                        'subject_id' => $subjects[$ex['sub']]->id,
                        'teacher_id' => $teacher->id,
                        'exam_date' => $ex['date'],
                        'starts_at' => $ex['start'],
                        'ends_at' => $ex['end'],
                        'room' => $ex['room'],
                        'status' => $ex['status'],
                        'created_by' => $recordOfficer->id,
                        'submitted_by' => in_array($ex['status'], ['pending', 'approved', 'rejected'], true) ? $recordOfficer->id : null,
                        'submitted_at' => in_array($ex['status'], ['pending', 'approved', 'rejected'], true) ? now()->subDays(2) : null,
                        'reviewed_by' => in_array($ex['status'], ['approved', 'rejected'], true) ? $director->id : null,
                        'reviewed_at' => in_array($ex['status'], ['approved', 'rejected'], true) ? now()->subDay() : null,
                        'review_note' => $ex['note'],
                    ],
                );
                $examsCount++;
            }

            // 3. Assignments & Submissions (cleaning any legacy [Demo] titles in place)
            $assignmentSpecs = [
                [
                    'sub' => 'PHY',
                    'title' => 'Grade 6 Physics — Motion & Measurement',
                    'legacy' => '[Demo] Grade 6 Physics — Motion & Measurement',
                    'instructions' => 'Explain speed vs. velocity and convert 36 km/h to m/s.',
                    'due_at' => now()->addDays(4)->setTime(16, 0),
                    'max' => 20,
                    'status' => 'published',
                    'submission' => [
                        'answer' => 'Speed is scalar, velocity includes direction. 36 km/h = 10 m/s.',
                        'status' => 'graded',
                        'score' => 18.00,
                        'feedback' => 'Accurate conversion and clear explanation.',
                    ],
                ],
                [
                    'sub' => 'MATH',
                    'title' => 'Grade 6 Mathematics — Fractions & Ratios',
                    'legacy' => '[Demo] Grade 6 Mathematics — Fractions & Ratios',
                    'instructions' => 'Simplify five equivalent ratios and show your steps.',
                    'due_at' => now()->addDays(6)->setTime(16, 0),
                    'max' => 25,
                    'status' => 'published',
                    'submission' => [
                        'answer' => 'Simplified 12:18 = 2:3 and 15:25 = 3:5 with step-by-step factors.',
                        'status' => 'submitted',
                        'score' => null,
                        'feedback' => null,
                    ],
                ],
                [
                    'sub' => 'ENG',
                    'title' => 'Grade 6 English — Reading Comprehension',
                    'legacy' => '[Demo] Grade 6 English — Reading Comprehension',
                    'instructions' => 'Write a short paragraph summarizing the main idea of Chapter 3.',
                    'due_at' => now()->addDays(9)->setTime(16, 0),
                    'max' => 15,
                    'status' => 'published',
                    'submission' => null,
                ],
                [
                    'sub' => 'PHY',
                    'title' => 'Grade 6 Physics — Draft Lab Notes',
                    'legacy' => '[Demo] Grade 6 Physics — Draft Lab Notes',
                    'instructions' => 'Draft lab instructions (not yet published to students or parents).',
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
                $assignment = Assignment::query()
                    ->where('school_id', $school->id)
                    ->where('academic_year_id', $enrollment->academic_year_id)
                    ->where('section_id', $enrollment->section_id)
                    ->whereIn('title', [$spec['title'], $spec['legacy']])
                    ->first();

                if ($assignment instanceof Assignment) {
                    if ($assignment->title !== $spec['title'] || str_contains((string) $assignment->instructions, 'Demo')) {
                        $assignment->forceFill([
                            'title' => $spec['title'],
                            'instructions' => $spec['instructions'],
                        ])->save();
                    }
                } else {
                    $assignment = Assignment::query()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'title' => $spec['title'],
                        'term_id' => $term1?->id,
                        'class_subject_id' => $classSubjects[$spec['sub']]->id,
                        'teacher_assignment_id' => $teacherAssignments[$spec['sub']]->id,
                        'created_by' => $teacher->user_id,
                        'instructions' => $spec['instructions'],
                        'due_at' => $spec['due_at'],
                        'maximum_score' => $spec['max'],
                        'status' => $spec['status'],
                        'published_at' => $spec['status'] === 'published' ? now()->subDays(2) : null,
                    ]);
                }
                $assignmentsCount++;

                if ($spec['submission'] !== null) {
                    $sub = $spec['submission'];
                    $existingSub = AssignmentSubmission::query()
                        ->where('assignment_id', $assignment->id)
                        ->where('student_enrollment_id', $enrollment->id)
                        ->first();

                    if ($existingSub instanceof AssignmentSubmission) {
                        if (str_contains((string) $existingSub->answer, 'Demo') || str_contains((string) $existingSub->feedback, 'Demo')) {
                            $existingSub->forceFill([
                                'answer' => $sub['answer'],
                                'feedback' => $sub['feedback'],
                            ])->save();
                        }
                    } else {
                        AssignmentSubmission::query()->create([
                            'assignment_id' => $assignment->id,
                            'student_enrollment_id' => $enrollment->id,
                            'answer' => $sub['answer'],
                            'status' => $sub['status'],
                            'submitted_at' => now()->subDay(),
                            'score' => $sub['score'],
                            'feedback' => $sub['feedback'],
                            'graded_by' => $sub['status'] === 'graded' ? $teacher->user_id : null,
                            'graded_at' => $sub['status'] === 'graded' ? now()->subHours(6) : null,
                        ]);
                    }
                    $submissionsCount++;
                }
            }

            // 4. Assessments, Published Marks & Workflow History (cleaning any legacy [Demo] titles in place)
            $assessmentSpecs = [
                [
                    'sub' => 'PHY',
                    'title' => 'Term 1 Physics Quiz',
                    'legacy' => '[Demo] Term 1 Physics Quiz',
                    'type' => 'Quiz',
                    'max' => 100,
                    'date' => '2026-11-24',
                    'batch_status' => 'published',
                    'marks' => 86.00,
                    'feedback' => 'Strong understanding of measurement units.',
                ],
                [
                    'sub' => 'MATH',
                    'title' => 'Term 1 Mathematics Test',
                    'legacy' => '[Demo] Term 1 Mathematics Test',
                    'type' => 'Test',
                    'max' => 100,
                    'date' => '2026-11-26',
                    'batch_status' => 'published',
                    'marks' => 91.00,
                    'feedback' => 'Consistent accuracy on fraction operations.',
                ],
                [
                    'sub' => 'ENG',
                    'title' => 'Term 1 English Quiz',
                    'legacy' => '[Demo] Term 1 English Quiz',
                    'type' => 'Quiz',
                    'max' => 100,
                    'date' => '2026-11-28',
                    'batch_status' => 'published',
                    'marks' => 84.00,
                    'feedback' => 'Clear paragraph structure and vocabulary.',
                ],
                [
                    'sub' => 'BIO',
                    'title' => 'Term 1 Biology Quiz',
                    'legacy' => '[Demo] Term 1 Biology Quiz (Awaiting Publication)',
                    'type' => 'Quiz',
                    'max' => 100,
                    'date' => '2026-12-01',
                    'batch_status' => 'submitted',
                    'marks' => 78.00,
                    'feedback' => 'Submitted for Director review.',
                ],
            ];

            $assessmentsCount = 0;
            foreach ($assessmentSpecs as $spec) {
                $teacher = $subjectDefs[$spec['sub']]['teacher'];
                $isPublished = $spec['batch_status'] === 'published';

                $assessment = Assessment::query()
                    ->where('school_id', $school->id)
                    ->where('academic_year_id', $enrollment->academic_year_id)
                    ->where('section_id', $enrollment->section_id)
                    ->where('subject_id', $subjects[$spec['sub']]->id)
                    ->whereIn('title', [$spec['title'], $spec['legacy']])
                    ->first();

                if ($assessment instanceof Assessment) {
                    if ($assessment->title !== $spec['title'] || str_contains((string) $assessment->description, 'demonstration')) {
                        $assessment->forceFill([
                            'title' => $spec['title'],
                            'description' => 'Grade 6 Section B Term 1 assessment.',
                        ])->save();
                    }
                } else {
                    $assessment = Assessment::query()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'subject_id' => $subjects[$spec['sub']]->id,
                        'title' => $spec['title'],
                        'term_id' => $term1?->id,
                        'school_class_id' => $enrollment->school_class_id,
                        'teacher_id' => $teacher->id,
                        'created_by' => $teacher->user_id,
                        'type' => $spec['type'],
                        'description' => 'Grade 6 Section B Term 1 assessment.',
                        'maximum_marks' => $spec['max'],
                        'assessment_date' => $spec['date'],
                        'status' => $isPublished ? 'closed' : 'open',
                    ]);
                }
                $assessmentsCount++;

                $batch = AssessmentResultBatch::query()->firstOrCreate(
                    ['assessment_id' => $assessment->id],
                    [
                        'status' => $spec['batch_status'],
                        'submitted_by' => $teacher->user_id,
                        'submitted_at' => now()->subDays(3),
                        'reviewed_by' => $isPublished ? $director->id : null,
                        'reviewed_at' => $isPublished ? now()->subDays(2) : null,
                        'review_note' => $isPublished ? 'Approved for Term 1 release.' : null,
                        'published_by' => $isPublished ? $director->id : null,
                        'published_at' => $isPublished ? now()->subDay() : null,
                        'revision' => 1,
                    ],
                );
                if (str_contains((string) $batch->review_note, 'Demo')) {
                    $batch->forceFill(['review_note' => 'Approved for Term 1 release.'])->save();
                }

                $mark = AssessmentMark::query()->firstOrCreate(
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
                if (str_contains((string) $mark->feedback, 'Demo')) {
                    $mark->forceFill(['feedback' => $spec['feedback']])->save();
                }

                $submittedEvent = AssessmentWorkflowEvent::query()->firstOrCreate(
                    [
                        'assessment_id' => $assessment->id,
                        'event' => 'results_submitted',
                    ],
                    [
                        'assessment_result_batch_id' => $batch->id,
                        'actor_id' => $teacher->user_id,
                        'from_status' => 'draft',
                        'to_status' => 'submitted',
                        'note' => 'Submitted for review.',
                        'occurred_at' => now()->subDays(3),
                    ],
                );
                if (str_contains((string) $submittedEvent->note, 'Demo')) {
                    $submittedEvent->forceFill(['note' => 'Submitted for review.'])->save();
                }

                if ($isPublished) {
                    $approvedEvent = AssessmentWorkflowEvent::query()->firstOrCreate(
                        [
                            'assessment_id' => $assessment->id,
                            'event' => 'results_approved',
                        ],
                        [
                            'assessment_result_batch_id' => $batch->id,
                            'actor_id' => $director->id,
                            'from_status' => 'submitted',
                            'to_status' => 'approved',
                            'note' => 'Approved by Director.',
                            'occurred_at' => now()->subDays(2),
                        ],
                    );
                    if (str_contains((string) $approvedEvent->note, 'Demo')) {
                        $approvedEvent->forceFill(['note' => 'Approved by Director.'])->save();
                    }

                    $publishedEvent = AssessmentWorkflowEvent::query()->firstOrCreate(
                        [
                            'assessment_id' => $assessment->id,
                            'event' => 'results_published',
                        ],
                        [
                            'assessment_result_batch_id' => $batch->id,
                            'actor_id' => $director->id,
                            'from_status' => 'approved',
                            'to_status' => 'published',
                            'note' => 'Published to students and parents.',
                            'occurred_at' => now()->subDay(),
                        ],
                    );
                    if (str_contains((string) $publishedEvent->note, 'Demo')) {
                        $publishedEvent->forceFill(['note' => 'Published to students and parents.'])->save();
                    }
                }
            }

            // 5. Attendance Sessions & Records
            $attendanceSpecs = [
                ['date' => '2026-11-30', 'type' => 'daily', 'period' => 0, 'session_status' => 'approved', 'mark' => 'present', 'sub' => 'PHY', 'note' => null],
                ['date' => '2026-12-01', 'type' => 'daily', 'period' => 0, 'session_status' => 'approved', 'mark' => 'present', 'sub' => 'MATH', 'note' => null],
                ['date' => '2026-12-02', 'type' => 'periodic', 'period' => 1, 'session_status' => 'approved', 'mark' => 'late', 'sub' => 'PHY', 'note' => 'Arrived 10 minutes after Period 1 start.'],
                ['date' => '2026-12-03', 'type' => 'daily', 'period' => 0, 'session_status' => 'approved', 'mark' => 'excused', 'sub' => 'ENG', 'note' => 'Parent notice received.'],
                ['date' => '2026-12-04', 'type' => 'daily', 'period' => 0, 'session_status' => 'submitted', 'mark' => 'present', 'sub' => 'PHY', 'note' => null],
                ['date' => '2026-11-29', 'type' => 'daily', 'period' => 0, 'session_status' => 'draft', 'mark' => 'absent', 'sub' => 'PHY', 'note' => null],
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

                $record = AttendanceRecord::query()->firstOrCreate(
                    [
                        'attendance_session_id' => $session->id,
                        'student_enrollment_id' => $enrollment->id,
                    ],
                    [
                        'recorded_by' => $teacher->user_id,
                        'status' => $spec['mark'],
                        'notes' => $spec['note'],
                        'marked_at' => now()->subDay(),
                    ],
                );
                if (str_contains((string) $record->notes, 'Demo')) {
                    $record->forceFill(['notes' => $spec['note']])->save();
                }
            }

            // 6. Private Student Documents for Dawit Yohans (verified, pending, rejected; non-official sample PDF payload)
            $documentSpecs = [
                [
                    'type' => 'birth_certificate',
                    'file' => 'ugr-4343-19-birth-certificate.pdf',
                    'status' => 'verified',
                    'note' => null,
                ],
                [
                    'type' => 'previous_transcript',
                    'file' => 'ugr-4343-19-previous-transcript.pdf',
                    'status' => 'pending',
                    'note' => null,
                ],
                [
                    'type' => 'medical_record',
                    'file' => 'ugr-4343-19-medical-record.pdf',
                    'status' => 'rejected',
                    'note' => 'Clinic stamp is missing on page 1; please upload a signed copy.',
                ],
            ];

            $pdfPayload = "%PDF-1.4\n% Non-official sample student document generated for local EMS verification.\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
            $documentsCount = 0;
            foreach ($documentSpecs as $doc) {
                $storagePath = "student-documents/{$school->id}/{$student->id}/{$doc['file']}";
                if (! Storage::disk('local')->exists($storagePath)) {
                    Storage::disk('local')->put($storagePath, $pdfPayload);
                }

                StudentDocument::query()->firstOrCreate(
                    [
                        'student_id' => $student->id,
                        'school_id' => $school->id,
                        'original_name' => $doc['file'],
                    ],
                    [
                        'uploaded_by' => $recordOfficer->id,
                        'reviewed_by' => $doc['status'] === 'pending' ? null : $director->id,
                        'document_type' => $doc['type'],
                        'storage_path' => $storagePath,
                        'mime_type' => 'application/pdf',
                        'size_bytes' => strlen($pdfPayload),
                        'status' => $doc['status'],
                        'review_note' => $doc['note'],
                        'reviewed_at' => $doc['status'] === 'pending' ? null : now()->subDay(),
                    ],
                );
                $documentsCount++;
            }

            // 7. Student ID Cards for Dawit Yohans (replacement history + active card) + bulk active cards for DEMO-ST-016..020
            $idCardsCount = 0;
            StudentIdCard::query()->firstOrCreate(
                ['card_number' => sprintf('EMS-%d-UGR434319-R1', $school->id)],
                [
                    'student_id' => $student->id,
                    'school_id' => $school->id,
                    'issued_by' => $recordOfficer->id,
                    'issued_on' => '2026-09-10',
                    'expires_on' => '2027-07-31',
                    'status' => 'revoked',
                ],
            );
            $idCardsCount++;

            StudentIdCard::query()->firstOrCreate(
                ['card_number' => sprintf('EMS-%d-UGR434319-01', $school->id)],
                [
                    'student_id' => $student->id,
                    'school_id' => $school->id,
                    'issued_by' => $recordOfficer->id,
                    'issued_on' => '2026-10-01',
                    'expires_on' => '2027-07-31',
                    'status' => 'active',
                ],
            );
            $idCardsCount++;

            $bulkDemoStudents = Student::query()
                ->where('school_id', $school->id)
                ->whereIn('registration_number', ['DEMO-ST-016', 'DEMO-ST-017', 'DEMO-ST-018', 'DEMO-ST-019', 'DEMO-ST-020'])
                ->orderBy('registration_number')
                ->get();

            foreach ($bulkDemoStudents as $bulkStudent) {
                $suffix = substr($bulkStudent->registration_number, -3);
                StudentIdCard::query()->firstOrCreate(
                    ['card_number' => sprintf('EMS-%d-BULK-%s', $school->id, $suffix)],
                    [
                        'student_id' => $bulkStudent->id,
                        'school_id' => $school->id,
                        'issued_by' => $recordOfficer->id,
                        'issued_on' => '2026-10-05',
                        'expires_on' => '2027-07-31',
                        'status' => 'active',
                    ],
                );
                $idCardsCount++;
            }

            return [
                'class_subjects' => count($classSubjects),
                'timetables' => $timetablesCount,
                'exam_schedules' => $examsCount,
                'assignments' => $assignmentsCount,
                'submissions' => $submissionsCount,
                'assessments' => $assessmentsCount,
                'attendance_sessions' => $attendanceSessionsCount,
                'documents' => $documentsCount,
                'id_cards' => $idCardsCount,
            ];
        });
    }
}
