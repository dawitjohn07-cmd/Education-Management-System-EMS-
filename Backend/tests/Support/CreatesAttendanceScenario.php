<?php

namespace Tests\Support;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\GradeLevel;
use App\Models\Region;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;

trait CreatesAttendanceScenario
{
    /**
     * @return array{
     *     teacher_user: User,
     *     teacher: Teacher,
     *     school: School,
     *     academic_year: AcademicYear,
     *     section: Section,
     *     student: Student,
     *     enrollment: StudentEnrollment
     * }
     */
    protected function createAttendanceScenario(): array
    {
        $region = Region::factory()->create();
        $school = School::factory()->for($region)->create();
        $teacherUser = User::factory()->create();
        $teacherRole = Role::query()->firstOrCreate(
            ['name' => 'teacher'],
            ['label' => 'Teacher'],
        );
        $teacherUser->roles()->attach($teacherRole);
        $teacherUser->schools()->attach($school, [
            'position' => 'Teacher',
            'status' => 'active',
        ]);

        $teacher = Teacher::factory()->for($teacherUser, 'user')->for($school)->create();
        $academicYear = AcademicYear::factory()->for($school)->create();
        $gradeLevel = GradeLevel::factory()->for($school)->create([
            'name' => 'Grade 7',
            'sequence' => 7,
        ]);
        $schoolClass = SchoolClass::factory()
            ->for($gradeLevel, 'gradeLevel')
            ->for($academicYear, 'academicYear')
            ->create();
        $section = Section::factory()->for($schoolClass, 'schoolClass')->create();
        $subject = Subject::factory()->for($school)->create();
        $classSubject = ClassSubject::factory()
            ->for($section)
            ->for($subject)
            ->create();
        TeacherAssignment::factory()
            ->for($teacher)
            ->for($classSubject)
            ->create();

        $student = Student::factory()->for($school)->create();
        $enrollment = StudentEnrollment::factory()
            ->for($student)
            ->for($academicYear)
            ->for($schoolClass, 'schoolClass')
            ->for($section)
            ->create();

        return [
            'teacher_user' => $teacherUser,
            'teacher' => $teacher,
            'school' => $school,
            'academic_year' => $academicYear,
            'section' => $section,
            'student' => $student,
            'enrollment' => $enrollment,
        ];
    }

    protected function assignRole(User $user, string $roleName, string $label): void
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            ['label' => $label],
        );

        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
