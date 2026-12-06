<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AssessmentResultBatch;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\ExamSchedule;
use App\Models\Message;
use App\Models\Role;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\StudentIdCard;
use App\Models\StudentParent;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class QaBrowserTestUsersSeeder extends Seeder
{
    public function run(): void
    {
        $dbName = (string) (DB::selectOne('select current_database() as db')->db ?? '');
        if (! in_array($dbName, ['ems_database', 'ems_test_database'], true)) {
            throw new RuntimeException("Refusing to seed unexpected database [{$dbName}].");
        }

        Mail::fake();

        DB::transaction(function (): void {
            $school = School::query()->findOrFail(5);
            $academicYear = AcademicYear::query()->findOrFail(242);
            $section = Section::query()->findOrFail(281);

            $recordOfficer = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'record_officer'))
                ->whereHas('schools', fn ($q) => $q->where('schools.id', $school->id))
                ->firstOrFail();

            $director = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', 'director'))
                ->whereHas('schools', fn ($q) => $q->where('schools.id', $school->id))
                ->firstOrFail();

            $term1 = Term::query()->firstOrCreate(
                ['academic_year_id' => $academicYear->id, 'sequence' => 1],
                [
                    'name' => 'Term 1',
                    'starts_on' => '2027-09-05',
                    'ends_on' => '2028-01-31',
                    'status' => 'active',
                ]
            );
            Term::query()->firstOrCreate(
                ['academic_year_id' => $academicYear->id, 'sequence' => 2],
                [
                    'name' => 'Term 2',
                    'starts_on' => '2028-02-01',
                    'ends_on' => '2028-06-30',
                    'status' => 'active',
                ]
            );

            $passwordHash = Hash::make('QaPass#2027!');

            // 1. QA Teacher
            $teacherUser = $this->upsertQaUser('qa.teacher@ems-demo.test', 'QA Teacher', $passwordHash, 'teacher', $school);
            $teacher = Teacher::query()->firstOrCreate(
                ['user_id' => $teacherUser->id, 'school_id' => $school->id],
                [
                    'employee_number' => 'QA-T-001',
                    'first_name' => 'QA',
                    'last_name' => 'Teacher',
                    'phone' => '+251900009000',
                    'status' => 'active',
                ]
            );

            // 2. QA Student in Grade 9 / Class 9 / A (section 281)
            $studentUser = $this->upsertQaUser('qa.student@ems-demo.test', 'QA Student', $passwordHash, 'student', $school);
            $student = Student::query()->firstOrCreate(
                ['registration_number' => 'QA/9001/19'],
                [
                    'user_id' => $studentUser->id,
                    'school_id' => $school->id,
                    'first_name' => 'QA',
                    'last_name' => 'Student',
                    'gender' => 'male',
                    'date_of_birth' => '2011-05-15',
                    'status' => 'active',
                ]
            );
            $qaEnrollment = StudentEnrollment::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'academic_year_id' => $academicYear->id,
                    'section_id' => $section->id,
                ],
                [
                    'school_class_id' => $section->school_class_id,
                    'enrolled_on' => '2027-09-05',
                    'status' => 'active',
                ]
            );

            // 3. QA Parent linked to QA Student
            $parentUser = $this->upsertQaUser('qa.parent@ems-demo.test', 'QA Parent', $passwordHash, 'parent', $school);
            $parent = StudentParent::query()->firstOrCreate(
                ['user_id' => $parentUser->id],
                [
                    'first_name' => 'QA',
                    'last_name' => 'Parent',
                    'phone' => '+251900009001',
                ]
            );
            if (! $parent->students()->where('students.id', $student->id)->exists()) {
                $parent->students()->attach($student->id, ['relationship' => 'parent', 'is_primary_contact' => true]);
            }

            // 4. Subject, ClassSubject, TeacherAssignment, Timetable in section 281
            $subject = Subject::query()->firstOrCreate(
                ['school_id' => $school->id, 'code' => 'QA-CS'],
                ['name' => 'Computer Science']
            );
            $classSubject = ClassSubject::query()->firstOrCreate(
                ['section_id' => $section->id, 'subject_id' => $subject->id]
            );
            $teacherAssignment = TeacherAssignment::query()->firstOrCreate(
                ['teacher_id' => $teacher->id, 'class_subject_id' => $classSubject->id]
            );

            Timetable::query()->firstOrCreate(
                [
                    'academic_year_id' => $academicYear->id,
                    'section_id' => $section->id,
                    'weekday' => 6,
                    'period_number' => 3,
                ],
                [
                    'school_id' => $school->id,
                    'term_id' => $term1->id,
                    'class_subject_id' => $classSubject->id,
                    'teacher_assignment_id' => $teacherAssignment->id,
                    'starts_at' => '10:30:00',
                    'ends_at' => '11:15:00',
                    'status' => 'approved',
                    'created_by' => $recordOfficer->id,
                    'submitted_by' => $recordOfficer->id,
                    'submitted_at' => now()->subDays(2),
                    'reviewed_by' => $director->id,
                    'reviewed_at' => now()->subDay(),
                    'review_note' => 'Approved Grade 9 CS slot',
                ]
            );

            // 5. Exam Schedule (approved)
            ExamSchedule::query()->firstOrCreate(
                [
                    'school_id' => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'section_id' => $section->id,
                    'title' => 'Grade 9 Term 1 Computer Science Midterm',
                ],
                [
                    'term_id' => $term1->id,
                    'school_class_id' => $section->school_class_id,
                    'subject_id' => $subject->id,
                    'teacher_id' => $teacher->id,
                    'exam_date' => '2027-11-15',
                    'starts_at' => '09:00',
                    'ends_at' => '10:30',
                    'room' => 'Lab 101',
                    'status' => 'approved',
                    'created_by' => $recordOfficer->id,
                    'submitted_by' => $recordOfficer->id,
                    'submitted_at' => now()->subDays(2),
                    'reviewed_by' => $director->id,
                    'reviewed_at' => now()->subDay(),
                    'review_note' => 'Approved midterm exam',
                ]
            );

            // 6. Published Assignment
            Assignment::query()->firstOrCreate(
                [
                    'school_id' => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'section_id' => $section->id,
                    'title' => 'Grade 9 Computer Science — Algorithms Intro',
                ],
                [
                    'term_id' => $term1->id,
                    'class_subject_id' => $classSubject->id,
                    'teacher_assignment_id' => $teacherAssignment->id,
                    'created_by' => $teacher->user_id,
                    'instructions' => 'Write pseudocode for finding the maximum value in an array.',
                    'due_at' => now()->addDays(5)->setTime(16, 0),
                    'maximum_score' => 20,
                    'status' => 'published',
                    'published_at' => now()->subDay(),
                ]
            );

            // 7. Published Assessment & Marks
            $assessment = Assessment::query()->firstOrCreate(
                [
                    'school_id' => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'term_id' => $term1->id,
                    'section_id' => $section->id,
                    'title' => 'CS Quiz 1',
                ],
                [
                    'school_class_id' => $section->school_class_id,
                    'subject_id' => $subject->id,
                    'teacher_id' => $teacher->id,
                    'created_by' => $teacher->user_id,
                    'type' => 'quiz',
                    'description' => 'Algorithms & flowcharts quiz.',
                    'maximum_marks' => 100,
                    'assessment_date' => '2027-10-15',
                    'status' => 'published',
                ]
            );

            AssessmentResultBatch::query()->firstOrCreate(
                ['assessment_id' => $assessment->id],
                [
                    'status' => 'published',
                    'submitted_by' => $teacher->user_id,
                    'submitted_at' => now()->subDays(2),
                    'reviewed_by' => $director->id,
                    'reviewed_at' => now()->subDay(),
                    'published_by' => $director->id,
                    'published_at' => now()->subDay(),
                    'revision' => 1,
                ]
            );

            $dawitEnrollment = StudentEnrollment::query()
                ->where('student_id', 257)
                ->where('section_id', $section->id)
                ->where('status', 'active')
                ->first();

            foreach (array_filter([$qaEnrollment, $dawitEnrollment]) as $targetEnrollment) {
                AssessmentMark::query()->firstOrCreate(
                    [
                        'assessment_id' => $assessment->id,
                        'student_enrollment_id' => $targetEnrollment->id,
                    ],
                    [
                        'marks_obtained' => 88.00,
                        'feedback' => 'Strong algorithmic thinking.',
                        'entered_by' => $teacher->user_id,
                    ]
                );
            }

            // 8. Approved Attendance Session
            $session = AttendanceSession::query()->firstOrCreate(
                [
                    'school_id' => $school->id,
                    'academic_year_id' => $academicYear->id,
                    'section_id' => $section->id,
                    'attendance_date' => '2027-10-18',
                    'session_type' => 'daily',
                ],
                [
                    'recorded_by' => $teacher->user_id,
                    'status' => 'approved',
                    'submitted_at' => now()->subDay(),
                    'reviewed_by' => $director->id,
                    'reviewed_at' => now()->subHours(12),
                ]
            );

            foreach (array_filter([$qaEnrollment, $dawitEnrollment]) as $targetEnrollment) {
                AttendanceRecord::query()->firstOrCreate(
                    [
                        'attendance_session_id' => $session->id,
                        'student_enrollment_id' => $targetEnrollment->id,
                    ],
                    [
                        'recorded_by' => $teacher->user_id,
                        'status' => 'present',
                        'notes' => 'On time',
                        'marked_at' => now()->subDay(),
                    ]
                );
            }

            // 9. Student Document & Active ID Card for QA Student
            $docPath = "student-documents/{$student->id}/qa-report-card.pdf";
            if (! Storage::disk('local')->exists($docPath)) {
                Storage::disk('local')->put($docPath, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
            }

            StudentDocument::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'original_name' => 'qa-report-card.pdf',
                ],
                [
                    'school_id' => $school->id,
                    'document_type' => 'transfer_certificate',
                    'mime_type' => 'application/pdf',
                    'size_bytes' => 45,
                    'storage_path' => $docPath,
                    'status' => 'verified',
                    'uploaded_by' => $recordOfficer->id,
                    'reviewed_by' => $director->id,
                    'reviewed_at' => now()->subDay(),
                ]
            );

            StudentIdCard::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'card_number' => "EMS-{$school->id}-QA900119-01",
                ],
                [
                    'school_id' => $school->id,
                    'status' => 'active',
                    'issued_on' => '2027-09-10',
                    'expires_on' => '2028-09-10',
                    'issued_by' => $recordOfficer->id,
                ]
            );

            // 10. Announcement & Message
            Announcement::query()->firstOrCreate(
                [
                    'school_id' => $school->id,
                    'title' => 'Grade 9 Term 1 Orientation Notice',
                ],
                [
                    'created_by' => $director->id,
                    'audience_roles' => ['teacher', 'student', 'parent'],
                    'body' => 'Welcome to the 2027-2028 academic year. Please review your class timetable and exam schedules.',
                    'published_at' => now()->subDay(),
                ]
            );

            Message::query()->firstOrCreate(
                [
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'section_id' => $section->id,
                    'sender_id' => $teacherUser->id,
                    'recipient_id' => $parentUser->id,
                ],
                [
                    'body' => 'Hello! Looking forward to working with QA Student this term.',
                ]
            );
        });
    }

    private function upsertQaUser(string $email, string $name, string $passwordHash, string $roleName, School $school): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => $passwordHash,
            'temporary_password' => null,
            'must_change_password' => false,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $role = Role::query()->where('name', $roleName)->firstOrFail();
        if (! $user->roles()->where('roles.id', $role->id)->exists()) {
            $user->roles()->attach($role->id);
        }

        if (! $user->schools()->where('schools.id', $school->id)->exists()) {
            $user->schools()->attach($school->id, [
                'position' => ucfirst($roleName),
                'status' => 'active',
            ]);
        }

        return $user;
    }
}
