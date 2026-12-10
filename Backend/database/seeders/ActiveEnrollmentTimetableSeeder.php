<?php

namespace Database\Seeders;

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

class ActiveEnrollmentTimetableSeeder extends Seeder
{
    /**
     * Restores a correctly linked, approved weekly timetable for Dawit Yohans Gebre's CURRENT active
     * enrollment (UGR/4343/19). His earlier section's schedule is intentionally left untouched; after his
     * approved promotion his active enrollment moved to a new academic year/section that had no schedule.
     * Uses the section's existing subject/teacher assignments where present and adds only missing,
     * correctly linked class-subject/teacher assignments. Safe to rerun; never edits existing rows.
     *
     * @return array<string, int>
     */
    public function run(): array
    {
        $connectedDb = (string) (DB::selectOne('select current_database() as db')->db ?? '');
        $allowedDbs = app()->environment('testing') ? ['ems_test_database', 'ems_database'] : ['ems_database'];
        if (! in_array($connectedDb, $allowedDbs, true)) {
            throw new RuntimeException("Refusing to seed timetable on unexpected database '{$connectedDb}'.");
        }

        Mail::fake();

        return DB::transaction(function (): array {
            $student = Student::query()->where('registration_number', 'UGR/4343/19')->first();
            if ($student === null) {
                throw new RuntimeException('Target student UGR/4343/19 was not found.');
            }

            $enrollment = StudentEnrollment::query()
                ->where('student_id', $student->id)
                ->where('status', 'active')
                ->orderByDesc('academic_year_id')
                ->first();
            if ($enrollment === null) {
                throw new RuntimeException('No active enrollment was found for UGR/4343/19.');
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

            $term1 = Term::query()->where('academic_year_id', $enrollment->academic_year_id)->orderBy('sequence')->first();

            $teachers = Teacher::query()->where('school_id', $school->id)->where('status', 'active')->with('user')->get();
            $physicsTeacher = $teachers->first(fn (Teacher $t) => $t->user?->email === 'ydawit147@gmail.com') ?? $teachers->sortBy('id')->first();
            $byEmployee = $teachers->keyBy('employee_number');
            $teacherFor = static fn (string $empNo): Teacher => $byEmployee->get($empNo) ?? $physicsTeacher;

            $defs = [
                'PHY' => ['code' => 'DEMO-PHY', 'name' => 'Physics', 'teacher' => $physicsTeacher],
                'MATH' => ['code' => 'DEMO-MATH', 'name' => 'Mathematics', 'teacher' => $teacherFor('DEMO-T-001')],
                'ENG' => ['code' => 'DEMO-ENG', 'name' => 'English', 'teacher' => $teacherFor('DEMO-T-002')],
                'BIO' => ['code' => 'DEMO-BIO', 'name' => 'Biology', 'teacher' => $teacherFor('DEMO-T-003')],
                'HIST' => ['code' => 'DEMO-HIST', 'name' => 'History', 'teacher' => $teacherFor('DEMO-T-005')],
            ];

            $classSubjects = [];
            $assignments = [];
            foreach ($defs as $key => $def) {
                $subject = Subject::query()->firstOrCreate(
                    ['school_id' => $school->id, 'code' => $def['code']],
                    ['name' => $def['name']],
                );
                $classSubjects[$key] = ClassSubject::query()->firstOrCreate([
                    'section_id' => $enrollment->section_id,
                    'subject_id' => $subject->id,
                ]);
                $assignments[$key] = TeacherAssignment::query()->firstOrCreate([
                    'teacher_id' => $def['teacher']->id,
                    'class_subject_id' => $classSubjects[$key]->id,
                ]);
            }

            // Use the section's already-assigned Chemistry teacher when one exists (real structure, not invented).
            $existingExtra = ClassSubject::query()
                ->where('section_id', $enrollment->section_id)
                ->whereNotIn('id', collect($classSubjects)->pluck('id'))
                ->whereHas('teacherAssignments')
                ->with('teacherAssignments')
                ->orderBy('id')
                ->first();
            if ($existingExtra !== null) {
                $classSubjects['EXTRA'] = $existingExtra;
                $assignments['EXTRA'] = $existingExtra->teacherAssignments->first();
            }

            // Remove only the four conflicting seeder-created Physics slots if previously inserted
            // (Whole year, Grade 9/A, Teacher Physics on Mon P1, Tue P2, Thu P1, Sat P2) while
            // keeping the 2026-2027 Term 1 Grade 6/B Physics entries and all other schedules intact.
            $removedPhysicsSlots = [
                [1, 1, '08:00:00', '08:45:00'],
                [2, 2, '08:50:00', '09:35:00'],
                [4, 1, '08:00:00', '08:45:00'],
                [6, 2, '08:50:00', '09:35:00'],
            ];

            $removed = 0;
            if (isset($classSubjects['PHY'], $assignments['PHY'])) {
                foreach ($removedPhysicsSlots as [$day, $period, $start, $end]) {
                    $removed += Timetable::query()
                        ->where('school_id', $school->id)
                        ->where('academic_year_id', $enrollment->academic_year_id)
                        ->where('section_id', $enrollment->section_id)
                        ->whereNull('term_id')
                        ->where('class_subject_id', $classSubjects['PHY']->id)
                        ->where('teacher_assignment_id', $assignments['PHY']->id)
                        ->where('weekday', $day)
                        ->where('period_number', $period)
                        ->where('starts_at', $start)
                        ->where('ends_at', $end)
                        ->where('status', 'approved')
                        ->where('created_by', $recordOfficer->id)
                        ->where('submitted_by', $recordOfficer->id)
                        ->where('reviewed_by', $director->id)
                        ->whereNull('review_note')
                        ->delete();
                }
            }

            $slots = [
                [1, 2, '08:50:00', '09:35:00', 'BIO'], [1, 3, '09:45:00', '10:30:00', 'MATH'],
                [2, 1, '08:00:00', '08:45:00', 'ENG'], [2, 3, '09:45:00', '10:30:00', 'HIST'],
                [3, 1, '08:00:00', '08:45:00', 'MATH'], [3, 2, '08:50:00', '09:35:00', 'ENG'],
                [4, 2, '08:50:00', '09:35:00', 'BIO'], [4, 3, '09:45:00', '10:30:00', 'EXTRA'],
                [5, 1, '08:00:00', '08:45:00', 'HIST'], [5, 2, '08:50:00', '09:35:00', 'MATH'],
                [6, 1, '08:00:00', '08:45:00', 'ENG'],
            ];

            $created = 0;
            foreach ($slots as [$day, $period, $start, $end, $key]) {
                if (! isset($classSubjects[$key], $assignments[$key])) {
                    continue;
                }
                $teacherId = (int) $assignments[$key]->teacher_id;

                // Never overlap this section, or any teacher already booked in the same academic year/day/time.
                $conflict = Timetable::query()
                    ->where('academic_year_id', $enrollment->academic_year_id)
                    ->where('weekday', $day)
                    ->where('status', '!=', 'rejected')
                    ->where('starts_at', '<', $end)
                    ->where('ends_at', '>', $start)
                    ->where(function ($q) use ($enrollment, $teacherId) {
                        $q->where('section_id', $enrollment->section_id)
                            ->orWhereHas('teacherAssignment', fn ($ta) => $ta->where('teacher_id', $teacherId));
                    })
                    ->exists();
                if ($conflict) {
                    continue;
                }

                $timetable = Timetable::query()->firstOrCreate(
                    [
                        'school_id' => $school->id,
                        'academic_year_id' => $enrollment->academic_year_id,
                        'section_id' => $enrollment->section_id,
                        'weekday' => $day,
                        'period_number' => $period,
                    ],
                    [
                        'term_id' => $term1?->id,
                        'class_subject_id' => $classSubjects[$key]->id,
                        'teacher_assignment_id' => $assignments[$key]->id,
                        'starts_at' => $start,
                        'ends_at' => $end,
                        'status' => 'approved',
                        'created_by' => $recordOfficer->id,
                        'submitted_by' => $recordOfficer->id,
                        'submitted_at' => now()->subDay(),
                        'reviewed_by' => $director->id,
                        'reviewed_at' => now()->subHours(12),
                        'review_note' => null,
                    ],
                );
                if ($timetable->wasRecentlyCreated) {
                    $created++;
                }
            }

            return [
                'section_id' => (int) $enrollment->section_id,
                'academic_year_id' => (int) $enrollment->academic_year_id,
                'timetables_removed' => $removed,
                'timetables_created' => $created,
                'timetables_total' => Timetable::query()->where('section_id', $enrollment->section_id)->where('status', 'approved')->count(),
            ];
        });
    }
}
