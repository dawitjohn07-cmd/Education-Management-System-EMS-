<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AssessmentResultBatch;
use App\Models\ClassSubject;
use App\Models\ExamSchedule;
use App\Models\GradeLevel;
use App\Models\GradingScale;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\StudentIdCard;
use App\Models\StudentMobilityRequest;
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
use Illuminate\Support\Str;
use RuntimeException;

class RecordOfficerDemoDatasetSeeder extends Seeder
{
    /** @return array<string, int> */
    public function run(): array
    {
        $databaseName = (string) DB::selectOne('select current_database() as db')->db;
        $allowedDatabases = app()->environment('testing')
            ? ['ems_test_database', 'ems_database']
            : ['ems_database'];

        if (! in_array($databaseName, $allowedDatabases, true)) {
            throw new RuntimeException("Refusing to seed demo dataset into unexpected database [{$databaseName}].");
        }

        // Prevent any real SMTP/email traffic during demo data seeding.
        Mail::fake();

        return DB::transaction(function (): array {
            $recordOfficer = User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'record_officer'))
                ->whereHas('schools', fn ($query) => $query->where('school_user.status', 'active'))
                ->orderBy('id')
                ->first();

            if (! $recordOfficer instanceof User) {
                throw new RuntimeException('No active Record Officer with an assigned school was found.');
            }

            $school = $recordOfficer->schools()->wherePivot('status', 'active')->orderBy('schools.id')->firstOrFail();

            $director = User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'director'))
                ->whereHas('schools', fn ($query) => $query->where('schools.id', $school->id)->where('school_user.status', 'active'))
                ->orderBy('id')
                ->first() ?? $recordOfficer;

            $teacherRole = Role::query()->where('name', 'teacher')->firstOrFail();
            $studentRole = Role::query()->where('name', 'student')->firstOrFail();
            $parentRole = Role::query()->where('name', 'parent')->firstOrFail();

            $demoPasswordHash = Hash::make(Str::password(32));

            // 1. Academic years & terms within the Record Officer's school
            $currentYear = $this->resolveCurrentAcademicYear($school);
            $previousYear = AcademicYear::query()->firstOrCreate(
                ['school_id' => $school->id, 'name' => '2025-2026'],
                ['starts_on' => '2025-09-05', 'ends_on' => '2026-06-30', 'is_current' => false, 'status' => 'closed'],
            );
            $nextYear = AcademicYear::query()->firstOrCreate(
                ['school_id' => $school->id, 'name' => '2027-2028'],
                ['starts_on' => '2027-09-05', 'ends_on' => '2028-06-30', 'is_current' => false, 'status' => 'active'],
            );

            $prevTerm = Term::query()->firstOrCreate(
                ['academic_year_id' => $previousYear->id, 'name' => 'Term 1'],
                ['sequence' => 1, 'starts_on' => '2025-09-05', 'ends_on' => '2026-01-31', 'status' => 'closed'],
            );
            $term1 = Term::query()->firstOrCreate(
                ['academic_year_id' => $currentYear->id, 'name' => 'Term 1'],
                ['sequence' => 1, 'starts_on' => '2026-09-05', 'ends_on' => '2027-01-31', 'status' => 'active'],
            );
            $term2 = Term::query()->firstOrCreate(
                ['academic_year_id' => $currentYear->id, 'name' => 'Term 2'],
                ['sequence' => 2, 'starts_on' => '2027-02-01', 'ends_on' => '2027-06-30', 'status' => 'active'],
            );

            // 2. Grade levels, classes, and sections (3 target active classes/sections for 30 students)
            $grade6 = $this->ensureGradeLevel($school, 'Grade 6', 6);
            $grade7 = $this->ensureGradeLevel($school, 'Grade 7', 7);
            $grade8 = $this->ensureGradeLevel($school, 'Grade 8', 8);
            $grade9 = $this->ensureGradeLevel($school, 'Grade 9', 9);
            $grade10 = $this->ensureGradeLevel($school, 'Grade 10', 10);

            $prevClass6 = $this->ensureClass($grade6, $previousYear, 'Class 6');
            $prevSection6A = $this->ensureSection($prevClass6, 'A');

            $class7 = $this->ensureClass($grade7, $currentYear, 'Class 7');
            $class8 = $this->ensureClass($grade8, $currentYear, 'Class 8');
            $class9 = $this->ensureClass($grade9, $currentYear, 'Class 9');

            $section7A = $this->ensureSection($class7, 'A');
            $section8A = $this->ensureSection($class8, 'A');
            $section9A = $this->ensureSection($class9, 'A');

            $nextClass8 = $this->ensureClass($grade8, $nextYear, 'Class 8');
            $nextClass9 = $this->ensureClass($grade9, $nextYear, 'Class 9');
            $nextClass10 = $this->ensureClass($grade10, $nextYear, 'Class 10');
            $this->ensureSection($nextClass8, 'A');
            $this->ensureSection($nextClass9, 'A');
            $this->ensureSection($nextClass10, 'A');

            $targetCohorts = [
                ['class' => $class7, 'section' => $section7A, 'grade_label' => 'Grade 7'],
                ['class' => $class8, 'section' => $section8A, 'grade_label' => 'Grade 8'],
                ['class' => $class9, 'section' => $section9A, 'grade_label' => 'Grade 9'],
            ];

            // 3. Five subjects & five teachers, assigned across the three sections
            $teacherBlueprints = [
                ['code' => 'DEMO-MATH', 'subject' => 'Mathematics', 'emp' => 'DEMO-T-001', 'first' => 'Abebe', 'last' => 'Kebede', 'email' => 'demo.teacher.math@ems-demo.test', 'phone' => '+251911200001'],
                ['code' => 'DEMO-ENG', 'subject' => 'English', 'emp' => 'DEMO-T-002', 'first' => 'Selam', 'last' => 'Tadesse', 'email' => 'demo.teacher.english@ems-demo.test', 'phone' => '+251911200002'],
                ['code' => 'DEMO-BIO', 'subject' => 'Biology', 'emp' => 'DEMO-T-003', 'first' => 'Dawit', 'last' => 'Mekonnen', 'email' => 'demo.teacher.biology@ems-demo.test', 'phone' => '+251911200003'],
                ['code' => 'DEMO-CHEM', 'subject' => 'Chemistry', 'emp' => 'DEMO-T-004', 'first' => 'Rahel', 'last' => 'Tesfaye', 'email' => 'demo.teacher.chemistry@ems-demo.test', 'phone' => '+251911200004'],
                ['code' => 'DEMO-HIST', 'subject' => 'History', 'emp' => 'DEMO-T-005', 'first' => 'Yohannes', 'last' => 'Alemu', 'email' => 'demo.teacher.history@ems-demo.test', 'phone' => '+251911200005'],
            ];

            $subjects = [];
            $teachers = [];
            $teacherUsers = [];
            $classSubjects = [];
            $teacherAssignments = [];

            foreach ($teacherBlueprints as $item) {
                $subject = Subject::query()->firstOrCreate(
                    ['school_id' => $school->id, 'code' => $item['code']],
                    ['name' => $item['subject']],
                );
                $subjects[$item['code']] = $subject;

                $teacherUser = $this->ensureDemoUser(
                    $item['email'],
                    $item['first'].' '.$item['last'],
                    $teacherRole,
                    $school,
                    'Teacher',
                    $demoPasswordHash,
                );
                $teacherUsers[$item['code']] = $teacherUser;

                $teacher = Teacher::query()->firstOrCreate(
                    ['school_id' => $school->id, 'employee_number' => $item['emp']],
                    [
                        'user_id' => $teacherUser->id,
                        'first_name' => $item['first'],
                        'last_name' => $item['last'],
                        'phone' => $item['phone'],
                        'status' => 'active',
                    ],
                );
                $teachers[$item['code']] = $teacher;

                foreach ($targetCohorts as $cohortIndex => $cohort) {
                    $section = $cohort['section'];
                    $classSubject = ClassSubject::query()->firstOrCreate([
                        'section_id' => $section->id,
                        'subject_id' => $subject->id,
                    ]);
                    $assignment = TeacherAssignment::query()->firstOrCreate([
                        'teacher_id' => $teacher->id,
                        'class_subject_id' => $classSubject->id,
                    ]);
                    $classSubjects[$cohortIndex][$item['code']] = $classSubject;
                    $teacherAssignments[$cohortIndex][$item['code']] = $assignment;
                }
            }

            // 4. 30 students (10 per class/section) with realistic synthetic attributes & enrollments
            $firstNames = [
                'Hana', 'Biniam', 'Mekdes', 'Samuel', 'Ruth', 'Daniel', 'Bethelhem', 'Abel', 'Tigist', 'Yosef',
                'Liya', 'Natnael', 'Sara', 'Elias', 'Meron', 'Kidus', 'Tsion', 'Henok', 'Mahlet', 'Bereket',
                'Helen', 'Robel', 'Saba', 'Nahom', 'Rediet', 'Solomon', 'Fikir', 'Eyasu', 'Wintana', 'Eyob',
            ];
            $middleNames = ['Tsegaye', 'Hailu', 'Kassa', 'Girma', 'Worku', 'Fekadu'];
            $lastNames = [
                'Bekele', 'Gebru', 'Desta', 'Assefa', 'Negash', 'Tefera', 'Tilahun', 'Wolde', 'Berhanu', 'Lemma',
            ];

            $students = [];
            $enrollments = [];

            for ($i = 1; $i <= 30; $i++) {
                $cohortIndex = intdiv($i - 1, 10); // 0 => Class 7A (1-10), 1 => Class 8A (11-20), 2 => Class 9A (21-30)
                $cohort = $targetCohorts[$cohortIndex];
                $regNo = sprintf('DEMO-ST-%03d', $i);
                $first = $firstNames[$i - 1];
                $middle = $middleNames[($i - 1) % count($middleNames)];
                $last = $lastNames[($i - 1) % count($lastNames)];
                $studentUserId = null;

                // Provide optional .test student accounts for the first 24 students; leave 6 without accounts.
                if ($i <= 24) {
                    $studentUser = $this->ensureDemoUser(
                        sprintf('demo.student.%03d@ems-demo.test', $i),
                        "{$first} {$middle} {$last}",
                        $studentRole,
                        $school,
                        'Student',
                        $demoPasswordHash,
                    );
                    $studentUserId = $studentUser->id;
                }

                $student = Student::query()->firstOrCreate(
                    ['school_id' => $school->id, 'registration_number' => $regNo],
                    [
                        'user_id' => $studentUserId,
                        'first_name' => $first,
                        'middle_name' => $middle,
                        'last_name' => $last,
                        'date_of_birth' => sprintf('%04d-%02d-%02d', 2013 - $cohortIndex, (($i - 1) % 12) + 1, (($i * 2) % 27) + 1),
                        'gender' => $i % 2 === 0 ? 'male' : 'female',
                        'status' => 'active',
                    ],
                );
                $students[$i] = $student;

                $enrollment = StudentEnrollment::query()->firstOrCreate(
                    ['student_id' => $student->id, 'academic_year_id' => $currentYear->id],
                    [
                        'school_class_id' => $cohort['class']->id,
                        'section_id' => $cohort['section']->id,
                        'enrolled_on' => '2026-09-07',
                        'status' => 'active',
                    ],
                );
                $enrollments[$i] = $enrollment;
            }

            // 5. 10 Parent accounts linked to 15 eligible students (5 parents x 2 students + 5 parents x 1 student; 15 students unlinked)
            $parentAssignments = [
                ['email' => 'demo.parent.01@ems-demo.test', 'first' => 'Almaz', 'last' => 'Bekele', 'phone' => '+251911300001', 'rel' => 'Mother', 'students' => [1, 2]],
                ['email' => 'demo.parent.02@ems-demo.test', 'first' => 'Getachew', 'last' => 'Gebru', 'phone' => '+251911300002', 'rel' => 'Father', 'students' => [3, 4]],
                ['email' => 'demo.parent.03@ems-demo.test', 'first' => 'Martha', 'last' => 'Desta', 'phone' => '+251911300003', 'rel' => 'Mother', 'students' => [5, 6]],
                ['email' => 'demo.parent.04@ems-demo.test', 'first' => 'Solomon', 'last' => 'Assefa', 'phone' => '+251911300004', 'rel' => 'Father', 'students' => [7, 8]],
                ['email' => 'demo.parent.05@ems-demo.test', 'first' => 'Aster', 'last' => 'Negash', 'phone' => '+251911300005', 'rel' => 'Guardian', 'students' => [9, 10]],
                ['email' => 'demo.parent.06@ems-demo.test', 'first' => 'Birhanu', 'last' => 'Tefera', 'phone' => '+251911300006', 'rel' => 'Father', 'students' => [11]],
                ['email' => 'demo.parent.07@ems-demo.test', 'first' => 'Tigist', 'last' => 'Tilahun', 'phone' => '+251911300007', 'rel' => 'Mother', 'students' => [12]],
                ['email' => 'demo.parent.08@ems-demo.test', 'first' => 'Mesfin', 'last' => 'Wolde', 'phone' => '+251911300008', 'rel' => 'Father', 'students' => [13]],
                ['email' => 'demo.parent.09@ems-demo.test', 'first' => 'Genet', 'last' => 'Berhanu', 'phone' => '+251911300009', 'rel' => 'Mother', 'students' => [14]],
                ['email' => 'demo.parent.10@ems-demo.test', 'first' => 'Kassahun', 'last' => 'Lemma', 'phone' => '+251911300010', 'rel' => 'Guardian', 'students' => [15]],
            ];

            $parents = [];
            foreach ($parentAssignments as $parentInfo) {
                $parentUser = $this->ensureDemoUser(
                    $parentInfo['email'],
                    $parentInfo['first'].' '.$parentInfo['last'],
                    $parentRole,
                    $school,
                    'Parent',
                    $demoPasswordHash,
                );
                $parent = StudentParent::query()->firstOrCreate(
                    ['user_id' => $parentUser->id],
                    [
                        'first_name' => $parentInfo['first'],
                        'last_name' => $parentInfo['last'],
                        'phone' => $parentInfo['phone'],
                    ],
                );
                $parents[] = $parent;

                foreach ($parentInfo['students'] as $studentIdx) {
                    $student = $students[$studentIdx];
                    if (! DB::table('parent_student')->where('student_id', $student->id)->exists()) {
                        $parent->students()->attach($student->id, [
                            'relationship' => $parentInfo['rel'],
                            'is_primary_contact' => true,
                        ]);
                    }
                }
            }

            // 6. Same-school promotions from 2025-2026 Grade 6 into 2026-2027 Grade 7 (students 1, 2, 3)
            foreach ([1, 2, 3] as $idx) {
                $student = $students[$idx];
                $fromEnrollment = StudentEnrollment::query()->firstOrCreate(
                    ['student_id' => $student->id, 'academic_year_id' => $previousYear->id],
                    [
                        'school_class_id' => $prevClass6->id,
                        'section_id' => $prevSection6A->id,
                        'enrolled_on' => '2025-09-07',
                        'status' => 'completed',
                    ],
                );

                StudentMobilityRequest::query()->firstOrCreate(
                    [
                        'student_id' => $student->id,
                        'from_enrollment_id' => $fromEnrollment->id,
                        'to_enrollment_id' => $enrollments[$idx]->id,
                        'type' => 'promotion',
                    ],
                    [
                        'from_school_id' => $school->id,
                        'to_school_id' => $school->id,
                        'to_academic_year_id' => $currentYear->id,
                        'to_school_class_id' => $class7->id,
                        'to_section_id' => $section7A->id,
                        'requested_by' => $recordOfficer->id,
                        'reviewed_by' => $recordOfficer->id,
                        'status' => 'approved',
                        'effective_on' => '2026-09-07',
                        'reason' => 'Promoted after completing Grade 6 in 2025-2026.',
                        'reviewed_at' => now(),
                    ],
                );
            }

            // 7. Grading scale (only create & activate if no active scale exists yet)
            if (! GradingScale::query()->where('school_id', $school->id)->where('is_active', true)->exists()) {
                $scale = GradingScale::query()->firstOrCreate(
                    ['school_id' => $school->id, 'name' => 'Menelik Standard Scale'],
                    ['created_by' => $recordOfficer->id, 'is_active' => true],
                );
                if (! $scale->items()->exists()) {
                    $scaleItems = [
                        ['grade' => 'A', 'minimum_percent' => 90, 'maximum_percent' => 100, 'grade_point' => 4.0, 'description' => 'Excellent', 'sort_order' => 0],
                        ['grade' => 'B', 'minimum_percent' => 80, 'maximum_percent' => 89.99, 'grade_point' => 3.5, 'description' => 'Very good', 'sort_order' => 1],
                        ['grade' => 'C', 'minimum_percent' => 70, 'maximum_percent' => 79.99, 'grade_point' => 3.0, 'description' => 'Good', 'sort_order' => 2],
                        ['grade' => 'D', 'minimum_percent' => 50, 'maximum_percent' => 69.99, 'grade_point' => 2.0, 'description' => 'Pass', 'sort_order' => 3],
                        ['grade' => 'F', 'minimum_percent' => 0, 'maximum_percent' => 49.99, 'grade_point' => 0.0, 'description' => 'Needs improvement', 'sort_order' => 4],
                    ];
                    foreach ($scaleItems as $item) {
                        $scale->items()->create($item);
                    }
                }
            }

            // 8. Assessments & Marks (Term 1 published across all 3 cohorts + Term 2 approved/submitted/draft)
            $publishedConfigs = [
                ['cohort' => 0, 'code' => 'DEMO-MATH', 'title' => 'Grade 7 Midterm Mathematics', 'legacy' => 'DEMO Grade 7 Midterm Mathematics', 'max' => 100, 'date' => '2026-11-10', 'skip_student' => null],
                ['cohort' => 0, 'code' => 'DEMO-ENG', 'title' => 'Grade 7 Midterm English', 'legacy' => 'DEMO Grade 7 Midterm English', 'max' => 100, 'date' => '2026-11-12', 'skip_student' => 10], // Student 10 missing 1 mark -> incomplete
                ['cohort' => 1, 'code' => 'DEMO-BIO', 'title' => 'Grade 8 Midterm Biology', 'legacy' => 'DEMO Grade 8 Midterm Biology', 'max' => 100, 'date' => '2026-11-11', 'skip_student' => 20], // Student 20 missing all marks -> no published marks
                ['cohort' => 1, 'code' => 'DEMO-HIST', 'title' => 'Grade 8 Midterm History', 'legacy' => 'DEMO Grade 8 Midterm History', 'max' => 100, 'date' => '2026-11-13', 'skip_student' => 20],
                ['cohort' => 2, 'code' => 'DEMO-MATH', 'title' => 'Grade 9 Midterm Mathematics', 'legacy' => 'DEMO Grade 9 Midterm Mathematics', 'max' => 100, 'date' => '2026-11-14', 'skip_student' => null],
                ['cohort' => 2, 'code' => 'DEMO-CHEM', 'title' => 'Grade 9 Midterm Chemistry', 'legacy' => 'DEMO Grade 9 Midterm Chemistry', 'max' => 100, 'date' => '2026-11-15', 'skip_student' => null],
            ];

            $assessmentCount = 0;
            foreach ($publishedConfigs as $cfg) {
                $cohort = $targetCohorts[$cfg['cohort']];
                $subject = $subjects[$cfg['code']];
                $teacher = $teachers[$cfg['code']];
                $teacherUser = $teacherUsers[$cfg['code']];

                $assessment = Assessment::query()
                    ->where('school_id', $school->id)
                    ->where('academic_year_id', $currentYear->id)
                    ->where('section_id', $cohort['section']->id)
                    ->where('subject_id', $subject->id)
                    ->whereIn('title', [$cfg['title'], $cfg['legacy']])
                    ->first();

                if ($assessment instanceof Assessment) {
                    if ($assessment->title !== $cfg['title']) {
                        $assessment->forceFill(['title' => $cfg['title']])->save();
                    }
                } else {
                    $assessment = Assessment::query()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $currentYear->id,
                        'section_id' => $cohort['section']->id,
                        'subject_id' => $subject->id,
                        'title' => $cfg['title'],
                        'term_id' => $term1->id,
                        'school_class_id' => $cohort['class']->id,
                        'teacher_id' => $teacher->id,
                        'created_by' => $teacherUser->id,
                        'type' => 'Midterm examination',
                        'maximum_marks' => $cfg['max'],
                        'assessment_date' => $cfg['date'],
                        'status' => 'closed',
                    ]);
                }
                $assessmentCount++;

                AssessmentResultBatch::query()->firstOrCreate(
                    ['assessment_id' => $assessment->id],
                    [
                        'status' => 'published',
                        'submitted_by' => $teacherUser->id,
                        'submitted_at' => now()->subDays(5),
                        'reviewed_by' => $director->id,
                        'reviewed_at' => now()->subDays(4),
                        'published_by' => $director->id,
                        'published_at' => now()->subDays(3),
                        'revision' => 1,
                    ],
                );

                $startIdx = ($cfg['cohort'] * 10) + 1;
                for ($sIdx = $startIdx; $sIdx < $startIdx + 10; $sIdx++) {
                    if ($cfg['skip_student'] === $sIdx) {
                        continue;
                    }
                    // Intentional tie in Grade 9 for students 21 and 22; varied marks for the rest
                    $offset = ($sIdx === 21 || $sIdx === 22) ? 0 : (($sIdx - $startIdx) * 3);
                    $score = max(48, min(97, 94 - $offset));
                    AssessmentMark::query()->firstOrCreate(
                        ['assessment_id' => $assessment->id, 'student_enrollment_id' => $enrollments[$sIdx]->id],
                        ['entered_by' => $teacherUser->id, 'marks_obtained' => $score, 'feedback' => $score >= 85 ? 'Strong mastery.' : 'Satisfactory progress.'],
                    );
                }
            }

            // Term 2 draft assessments (kept unsubmitted in 2026-2027 so full-year and Term 1 rankings both show 28 ranked / 2 unranked)
            // plus historical 2025-2026 approved and submitted batches on promoted Grade 6 enrollments.
            $draftTerm2Configs = [
                ['cohort' => 0, 'code' => 'DEMO-BIO', 'title' => 'Grade 7 Term 2 Quiz Draft', 'legacy' => 'DEMO Grade 7 Term 2 Quiz Draft'],
                ['cohort' => 1, 'code' => 'DEMO-CHEM', 'title' => 'Grade 8 Term 2 Lab Draft', 'legacy' => 'DEMO Grade 8 Term 2 Lab Draft'],
                ['cohort' => 2, 'code' => 'DEMO-ENG', 'title' => 'Grade 9 Term 2 Essay Draft', 'legacy' => 'DEMO Grade 9 Term 2 Essay Draft'],
            ];
            foreach ($draftTerm2Configs as $wCfg) {
                $cohort = $targetCohorts[$wCfg['cohort']];
                $draftAssessment = Assessment::query()
                    ->where('school_id', $school->id)
                    ->where('academic_year_id', $currentYear->id)
                    ->where('section_id', $cohort['section']->id)
                    ->where('subject_id', $subjects[$wCfg['code']]->id)
                    ->whereIn('title', [$wCfg['title'], $wCfg['legacy']])
                    ->first();

                if ($draftAssessment instanceof Assessment) {
                    if ($draftAssessment->title !== $wCfg['title']) {
                        $draftAssessment->forceFill(['title' => $wCfg['title']])->save();
                    }
                } else {
                    Assessment::query()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $currentYear->id,
                        'section_id' => $cohort['section']->id,
                        'subject_id' => $subjects[$wCfg['code']]->id,
                        'title' => $wCfg['title'],
                        'term_id' => $term2->id,
                        'school_class_id' => $cohort['class']->id,
                        'teacher_id' => $teachers[$wCfg['code']]->id,
                        'created_by' => $teacherUsers[$wCfg['code']]->id,
                        'type' => 'Quiz',
                        'maximum_marks' => 20,
                        'assessment_date' => '2027-02-15',
                        'status' => 'draft',
                    ]);
                }
                $assessmentCount++;
            }

            $historicalConfigs = [
                ['code' => 'DEMO-MATH', 'title' => 'Grade 6 Review Quiz', 'legacy' => 'DEMO Grade 6 Review Quiz', 'batch_status' => 'approved'],
                ['code' => 'DEMO-ENG', 'title' => 'Grade 6 Writing Task', 'legacy' => 'DEMO Grade 6 Writing Task', 'batch_status' => 'submitted'],
            ];
            foreach ($historicalConfigs as $hIdx => $hCfg) {
                $assessment = Assessment::query()
                    ->where('school_id', $school->id)
                    ->where('academic_year_id', $previousYear->id)
                    ->where('section_id', $prevSection6A->id)
                    ->where('subject_id', $subjects[$hCfg['code']]->id)
                    ->whereIn('title', [$hCfg['title'], $hCfg['legacy']])
                    ->first();

                if ($assessment instanceof Assessment) {
                    if ($assessment->title !== $hCfg['title']) {
                        $assessment->forceFill(['title' => $hCfg['title']])->save();
                    }
                } else {
                    $assessment = Assessment::query()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $previousYear->id,
                        'section_id' => $prevSection6A->id,
                        'subject_id' => $subjects[$hCfg['code']]->id,
                        'title' => $hCfg['title'],
                        'term_id' => $prevTerm->id,
                        'school_class_id' => $prevClass6->id,
                        'teacher_id' => $teachers[$hCfg['code']]->id,
                        'created_by' => $teacherUsers[$hCfg['code']]->id,
                        'type' => 'Quiz',
                        'maximum_marks' => 20,
                        'assessment_date' => '2026-01-15',
                        'status' => 'open',
                    ]);
                }
                $assessmentCount++;

                $teacherUser = $teacherUsers[$hCfg['code']];
                AssessmentResultBatch::query()->firstOrCreate(
                    ['assessment_id' => $assessment->id],
                    [
                        'status' => $hCfg['batch_status'],
                        'submitted_by' => $teacherUser->id,
                        'submitted_at' => now()->subDays(20),
                        'reviewed_by' => $hCfg['batch_status'] === 'approved' ? $director->id : null,
                        'reviewed_at' => $hCfg['batch_status'] === 'approved' ? now()->subDays(19) : null,
                        'revision' => 1,
                    ],
                );
                foreach ([1, 2, 3] as $pIdx) {
                    $prevEnr = StudentEnrollment::query()
                        ->where('student_id', $students[$pIdx]->id)
                        ->where('academic_year_id', $previousYear->id)
                        ->first();
                    if ($prevEnr !== null) {
                        AssessmentMark::query()->firstOrCreate(
                            ['assessment_id' => $assessment->id, 'student_enrollment_id' => $prevEnr->id],
                            ['entered_by' => $teacherUser->id, 'marks_obtained' => 18 - $hIdx - ($pIdx - 1)],
                        );
                    }
                }
            }

            // 9. Student Documents (pending, verified, rejected with real downloadable placeholder files)
            $documentBlueprints = [
                ['student_idx' => 1, 'type' => 'birth_certificate', 'file' => 'student-001-birth-certificate.pdf', 'legacy' => 'demo-st-001-birth-cert.pdf', 'status' => 'verified', 'note' => null],
                ['student_idx' => 2, 'type' => 'previous_transcript', 'file' => 'student-002-previous-transcript.pdf', 'legacy' => 'demo-st-002-transcript.pdf', 'status' => 'verified', 'note' => null],
                ['student_idx' => 3, 'type' => 'medical_record', 'file' => 'student-003-medical-record.pdf', 'legacy' => 'demo-st-003-medical.pdf', 'status' => 'pending', 'note' => null],
                ['student_idx' => 4, 'type' => 'identity_document', 'file' => 'student-004-identity-scan.pdf', 'legacy' => 'demo-st-004-id-scan.pdf', 'status' => 'rejected', 'note' => 'Scan is cropped; please upload full document.'],
                ['student_idx' => 11, 'type' => 'birth_certificate', 'file' => 'student-011-birth-certificate.pdf', 'legacy' => 'demo-st-011-birth-cert.pdf', 'status' => 'verified', 'note' => null],
                ['student_idx' => 12, 'type' => 'medical_record', 'file' => 'student-012-medical-record.pdf', 'legacy' => 'demo-st-012-medical.pdf', 'status' => 'pending', 'note' => null],
                ['student_idx' => 21, 'type' => 'previous_transcript', 'file' => 'student-021-previous-transcript.pdf', 'legacy' => 'demo-st-021-transcript.pdf', 'status' => 'pending', 'note' => null],
                ['student_idx' => 22, 'type' => 'other', 'file' => 'student-022-clearance.pdf', 'legacy' => 'demo-st-022-clearance.pdf', 'status' => 'rejected', 'note' => 'Missing school stamp on page 1.'],
            ];

            $pdfPayload = "%PDF-1.4\n% Non-official sample student document generated for local EMS demonstration.\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
            foreach ($documentBlueprints as $docInfo) {
                $student = $students[$docInfo['student_idx']];
                $existingDoc = StudentDocument::query()
                    ->where('student_id', $student->id)
                    ->where('school_id', $school->id)
                    ->whereIn('original_name', [$docInfo['file'], $docInfo['legacy']])
                    ->first();

                if ($existingDoc instanceof StudentDocument) {
                    if (! Storage::disk('local')->exists($existingDoc->storage_path)) {
                        Storage::disk('local')->put($existingDoc->storage_path, $pdfPayload);
                    }
                    if ($existingDoc->original_name !== $docInfo['file']) {
                        $existingDoc->forceFill(['original_name' => $docInfo['file']])->save();
                    }
                } else {
                    $storagePath = "student-documents/{$school->id}/{$student->id}/{$docInfo['file']}";
                    if (! Storage::disk('local')->exists($storagePath)) {
                        Storage::disk('local')->put($storagePath, $pdfPayload);
                    }

                    StudentDocument::query()->create([
                        'student_id' => $student->id,
                        'school_id' => $school->id,
                        'original_name' => $docInfo['file'],
                        'uploaded_by' => $recordOfficer->id,
                        'reviewed_by' => $docInfo['status'] === 'pending' ? null : $director->id,
                        'document_type' => $docInfo['type'],
                        'storage_path' => $storagePath,
                        'mime_type' => 'application/pdf',
                        'size_bytes' => strlen($pdfPayload),
                        'status' => $docInfo['status'],
                        'review_note' => $docInfo['note'],
                        'reviewed_at' => $docInfo['status'] === 'pending' ? null : now()->subDay(),
                    ]);
                }
            }

            // 10. Student ID Cards (active for students 1-15, plus 2 historical revoked cards; students 16-30 left unissued for bulk UI testing)
            for ($idx = 1; $idx <= 2; $idx++) {
                $cleanCardNo = sprintf('EMS-%d-2026-R%03d', $school->id, $idx);
                $legacyCardNo = sprintf('EMS-%d-DEMO-OLD-%03d', $school->id, $idx);
                $existingRevoked = StudentIdCard::query()
                    ->where('student_id', $students[$idx]->id)
                    ->where('school_id', $school->id)
                    ->whereIn('card_number', [$cleanCardNo, $legacyCardNo])
                    ->first();

                if ($existingRevoked instanceof StudentIdCard) {
                    if ($existingRevoked->card_number !== $cleanCardNo) {
                        $existingRevoked->forceFill(['card_number' => $cleanCardNo])->save();
                    }
                } else {
                    StudentIdCard::query()->create([
                        'card_number' => $cleanCardNo,
                        'student_id' => $students[$idx]->id,
                        'school_id' => $school->id,
                        'issued_by' => $recordOfficer->id,
                        'issued_on' => '2026-09-08',
                        'expires_on' => '2027-07-31',
                        'status' => 'revoked',
                    ]);
                }
            }
            for ($idx = 1; $idx <= 15; $idx++) {
                $cleanCardNo = sprintf('EMS-%d-2026-%03d', $school->id, $idx);
                $legacyCardNo = sprintf('EMS-%d-DEMO-%03d', $school->id, $idx);
                $existingActive = StudentIdCard::query()
                    ->where('student_id', $students[$idx]->id)
                    ->where('school_id', $school->id)
                    ->whereIn('card_number', [$cleanCardNo, $legacyCardNo])
                    ->first();

                if ($existingActive instanceof StudentIdCard) {
                    if ($existingActive->card_number !== $cleanCardNo) {
                        $existingActive->forceFill(['card_number' => $cleanCardNo])->save();
                    }
                } else {
                    StudentIdCard::query()->create([
                        'card_number' => $cleanCardNo,
                        'student_id' => $students[$idx]->id,
                        'school_id' => $school->id,
                        'issued_by' => $recordOfficer->id,
                        'issued_on' => '2026-09-15',
                        'expires_on' => '2027-07-31',
                        'status' => 'active',
                    ]);
                }
            }

            // 11. Timetable entries (Monday-Saturday only: weekday 1..6; conflict-free; varied statuses)
            $timetableEntries = [
                ['cohort' => 0, 'code' => 'DEMO-MATH', 'day' => 1, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'approved', 'note' => null],
                ['cohort' => 0, 'code' => 'DEMO-ENG', 'day' => 1, 'period' => 2, 'start' => '08:50', 'end' => '09:35', 'status' => 'approved', 'note' => null],
                ['cohort' => 0, 'code' => 'DEMO-BIO', 'day' => 2, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'pending', 'note' => null],
                ['cohort' => 0, 'code' => 'DEMO-HIST', 'day' => 6, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'draft', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-BIO', 'day' => 1, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'approved', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-MATH', 'day' => 1, 'period' => 2, 'start' => '08:50', 'end' => '09:35', 'status' => 'approved', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-CHEM', 'day' => 3, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'pending', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-ENG', 'day' => 4, 'period' => 3, 'start' => '09:45', 'end' => '10:30', 'status' => 'rejected', 'note' => 'Move English session to morning period.'],
                ['cohort' => 2, 'code' => 'DEMO-CHEM', 'day' => 1, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'approved', 'note' => null],
                ['cohort' => 2, 'code' => 'DEMO-HIST', 'day' => 1, 'period' => 2, 'start' => '08:50', 'end' => '09:35', 'status' => 'approved', 'note' => null],
                ['cohort' => 2, 'code' => 'DEMO-MATH', 'day' => 5, 'period' => 1, 'start' => '08:00', 'end' => '08:45', 'status' => 'draft', 'note' => null],
                ['cohort' => 2, 'code' => 'DEMO-BIO', 'day' => 5, 'period' => 2, 'start' => '08:50', 'end' => '09:35', 'status' => 'rejected', 'note' => 'Lab room occupied on Friday period 2.'],
            ];

            foreach ($timetableEntries as $tt) {
                $cohort = $targetCohorts[$tt['cohort']];
                $classSubject = $classSubjects[$tt['cohort']][$tt['code']];
                $assignment = $teacherAssignments[$tt['cohort']][$tt['code']];

                Timetable::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $currentYear->id,
                        'section_id' => $cohort['section']->id,
                        'weekday' => $tt['day'],
                        'period_number' => $tt['period'],
                    ],
                    [
                        'term_id' => $term1->id,
                        'class_subject_id' => $classSubject->id,
                        'teacher_assignment_id' => $assignment->id,
                        'starts_at' => $tt['start'],
                        'ends_at' => $tt['end'],
                        'status' => $tt['status'],
                        'created_by' => $recordOfficer->id,
                        'submitted_by' => in_array($tt['status'], ['pending', 'approved', 'rejected'], true) ? $recordOfficer->id : null,
                        'submitted_at' => in_array($tt['status'], ['pending', 'approved', 'rejected'], true) ? now()->subDays(3) : null,
                        'reviewed_by' => in_array($tt['status'], ['approved', 'rejected'], true) ? $director->id : null,
                        'reviewed_at' => in_array($tt['status'], ['approved', 'rejected'], true) ? now()->subDays(2) : null,
                        'review_note' => $tt['note'],
                    ],
                );
            }

            // 12. Exam Schedules (conflict-free across sections & teachers, varied statuses)
            $examEntries = [
                ['cohort' => 0, 'code' => 'DEMO-MATH', 'title' => 'Grade 7 Term 1 Mathematics Final', 'legacy' => 'DEMO Grade 7 Term 1 Math Final', 'date' => '2027-01-18', 'start' => '08:30', 'end' => '10:30', 'room' => 'Room 101', 'status' => 'approved', 'note' => null],
                ['cohort' => 0, 'code' => 'DEMO-ENG', 'title' => 'Grade 7 Term 1 English Final', 'legacy' => 'DEMO Grade 7 Term 1 English Final', 'date' => '2027-01-19', 'start' => '08:30', 'end' => '10:00', 'room' => 'Room 101', 'status' => 'pending', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-BIO', 'title' => 'Grade 8 Term 1 Biology Final', 'legacy' => 'DEMO Grade 8 Term 1 Biology Final', 'date' => '2027-01-18', 'start' => '08:30', 'end' => '10:30', 'room' => 'Lab A', 'status' => 'approved', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-HIST', 'title' => 'Grade 8 Term 1 History Final', 'legacy' => 'DEMO Grade 8 Term 1 History Final', 'date' => '2027-01-20', 'start' => '08:30', 'end' => '10:00', 'room' => 'Room 102', 'status' => 'draft', 'note' => null],
                ['cohort' => 2, 'code' => 'DEMO-CHEM', 'title' => 'Grade 9 Term 1 Chemistry Final', 'legacy' => 'DEMO Grade 9 Term 1 Chemistry Final', 'date' => '2027-01-18', 'start' => '08:30', 'end' => '10:30', 'room' => 'Lab B', 'status' => 'approved', 'note' => null],
                ['cohort' => 2, 'code' => 'DEMO-MATH', 'title' => 'Grade 9 Term 1 Mathematics Final', 'legacy' => 'DEMO Grade 9 Term 1 Math Final', 'date' => '2027-01-21', 'start' => '08:30', 'end' => '10:30', 'room' => 'Hall 1', 'status' => 'pending', 'note' => null],
                ['cohort' => 2, 'code' => 'DEMO-ENG', 'title' => 'Grade 9 Term 2 Midterm English', 'legacy' => 'DEMO Grade 9 Term 2 Midterm English', 'date' => '2027-03-10', 'start' => '09:00', 'end' => '10:30', 'room' => 'Room 201', 'status' => 'draft', 'note' => null],
                ['cohort' => 1, 'code' => 'DEMO-CHEM', 'title' => 'Grade 8 Term 2 Midterm Chemistry', 'legacy' => 'DEMO Grade 8 Term 2 Midterm Chemistry', 'date' => '2027-03-11', 'start' => '13:00', 'end' => '14:30', 'room' => 'Lab B', 'status' => 'rejected', 'note' => 'Reschedule to morning session.'],
            ];

            foreach ($examEntries as $ex) {
                $cohort = $targetCohorts[$ex['cohort']];
                $exam = ExamSchedule::query()
                    ->where('school_id', $school->id)
                    ->where('academic_year_id', $currentYear->id)
                    ->whereIn('title', [$ex['title'], $ex['legacy']])
                    ->first();

                if ($exam instanceof ExamSchedule) {
                    if ($exam->title !== $ex['title']) {
                        $exam->forceFill(['title' => $ex['title']])->save();
                    }
                } else {
                    ExamSchedule::query()->create([
                        'school_id' => $school->id,
                        'academic_year_id' => $currentYear->id,
                        'title' => $ex['title'],
                        'term_id' => str_contains($ex['title'], 'Term 2') ? $term2->id : $term1->id,
                        'school_class_id' => $cohort['class']->id,
                        'section_id' => $cohort['section']->id,
                        'subject_id' => $subjects[$ex['code']]->id,
                        'teacher_id' => $teachers[$ex['code']]->id,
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
                    ]);
                }
            }

            // 13. School announcements authored by Record Officer
            $announcements = [
                [
                    'title' => 'Term 1 Academic Schedule Published',
                    'legacy' => 'DEMO Term 1 Academic Schedule Published',
                    'body' => 'Welcome to Term 1 of the 2026-2027 academic year. Approved timetables and student ID cards are now available for Grades 6, 7, 8, and 9.',
                    'roles' => ['record_officer', 'teacher', 'director', 'student', 'parent'],
                ],
                [
                    'title' => 'Midterm Results & Provisional Ranking Update',
                    'legacy' => 'DEMO Midterm Results & Provisional Ranking Update',
                    'body' => 'Term 1 published assessment results can now be exported per grade level and section, and provisional rankings are open for staff review.',
                    'roles' => ['record_officer', 'director', 'teacher'],
                ],
                [
                    'title' => 'Student Document Verification Reminder',
                    'legacy' => 'DEMO Student Document Verification Reminder',
                    'body' => 'Please verify pending birth certificates and medical records in the Documents & ID cards workspace.',
                    'roles' => ['record_officer', 'director'],
                ],
            ];
            foreach ($announcements as $idx => $ann) {
                $existingAnnouncement = Announcement::query()
                    ->where('school_id', $school->id)
                    ->whereIn('title', [$ann['title'], $ann['legacy']])
                    ->first();

                if ($existingAnnouncement instanceof Announcement) {
                    if ($existingAnnouncement->title !== $ann['title']) {
                        $existingAnnouncement->forceFill(['title' => $ann['title'], 'body' => $ann['body']])->save();
                    }
                } else {
                    Announcement::query()->create([
                        'school_id' => $school->id,
                        'title' => $ann['title'],
                        'created_by' => $recordOfficer->id,
                        'body' => $ann['body'],
                        'audience_roles' => $ann['roles'],
                        'published_at' => now()->subHours(12 - ($idx * 3)),
                    ]);
                }
            }

            return [
                'school_id' => (int) $school->id,
                'teachers' => count($teachers),
                'subjects' => count($subjects),
                'students' => count($students),
                'parents' => count($parents),
                'assessments' => $assessmentCount,
                'documents' => count($documentBlueprints),
                'timetables' => count($timetableEntries),
                'exam_schedules' => count($examEntries),
            ];
        });
    }

    private function resolveCurrentAcademicYear(School $school): AcademicYear
    {
        $existing = AcademicYear::query()
            ->where('school_id', $school->id)
            ->where('is_current', true)
            ->where('status', 'active')
            ->first();

        if ($existing instanceof AcademicYear) {
            return $existing;
        }

        return AcademicYear::query()->firstOrCreate(
            ['school_id' => $school->id, 'name' => '2026-2027'],
            ['starts_on' => '2026-09-05', 'ends_on' => '2027-06-30', 'is_current' => true, 'status' => 'active'],
        );
    }

    private function ensureGradeLevel(School $school, string $name, int $sequence): GradeLevel
    {
        return GradeLevel::query()
            ->where('school_id', $school->id)
            ->where('sequence', $sequence)
            ->first()
            ?? GradeLevel::query()->create([
                'school_id' => $school->id,
                'name' => $name,
                'sequence' => $sequence,
            ]);
    }

    private function ensureClass(GradeLevel $gradeLevel, AcademicYear $academicYear, string $defaultName): SchoolClass
    {
        return SchoolClass::query()
            ->where('grade_level_id', $gradeLevel->id)
            ->where('academic_year_id', $academicYear->id)
            ->orderBy('id')
            ->first()
            ?? SchoolClass::query()->create([
                'grade_level_id' => $gradeLevel->id,
                'academic_year_id' => $academicYear->id,
                'name' => $defaultName,
            ]);
    }

    private function ensureSection(SchoolClass $schoolClass, string $name): Section
    {
        return Section::query()
            ->where('school_class_id', $schoolClass->id)
            ->where('name', $name)
            ->first()
            ?? Section::query()->create([
                'school_class_id' => $schoolClass->id,
                'name' => $name,
                'capacity' => 40,
            ]);
    }

    private function ensureDemoUser(
        string $email,
        string $name,
        Role $role,
        School $school,
        string $position,
        string $passwordHash,
    ): User {
        $existing = User::query()->where('email', $email)->first();
        if ($existing instanceof User) {
            return $existing;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $passwordHash,
            'temporary_password' => null,
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->roles()->attach($role->id);
        $user->schools()->attach($school->id, ['position' => $position, 'status' => 'active']);

        return $user;
    }
}
