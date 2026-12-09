<?php

namespace Tests\Feature\Timetables;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\GradeLevel;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class TimetableWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_creates_conflict_checked_schedule_and_director_approves_it(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $secondSection = Section::factory()->for($scenario['section']->schoolClass, 'schoolClass')->create(['name' => 'Other section']);
        $secondClassSubject = ClassSubject::factory()->for($secondSection)->for($classSubject->subject)->create();
        $secondAssignment = TeacherAssignment::factory()->for($scenario['teacher'])->for($secondClassSubject)->create();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $payload = [
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $secondSection->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $secondAssignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ];

        $created = $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', $payload)
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $timetableId = $created->json('data.id');

        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables/'.$timetableId.'/submit')
            ->assertOk()->assertJsonPath('data.status', 'pending');

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $this->actingAs($director, 'sanctum')->postJson('/api/timetables/'.$timetableId.'/review', [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('timetables', ['id' => $timetableId, 'status' => 'approved']);
    }

    public function test_timetable_rejects_teacher_time_overlap_even_in_a_different_section(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $secondSection = Section::factory()->for($scenario['section']->schoolClass, 'schoolClass')->create(['name' => 'Other section']);
        $secondClassSubject = ClassSubject::factory()->for($secondSection)->for($classSubject->subject)->create();
        $secondAssignment = TeacherAssignment::factory()->for($scenario['teacher'])->for($secondClassSubject)->create();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        Timetable::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $secondSection->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $secondAssignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
            'status' => 'approved',
            'created_by' => $officer->id,
        ]);

        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '08:30',
            'ends_at' => '09:15',
        ])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    }

    public function test_teacher_only_sees_their_approved_timetable_entries(): void
    {
        $assigned = $this->createAttendanceScenario();
        $unrelated = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $assigned['section']->id)->firstOrFail();
        $assignment = $assigned['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $manager = User::factory()->create();
        $this->assignRole($manager, 'record_officer', 'Record Officer');
        $manager->schools()->attach($assigned['school'], ['position' => 'Record Officer', 'status' => 'active']);
        Timetable::query()->create([
            'school_id' => $assigned['school']->id,
            'academic_year_id' => $assigned['academic_year']->id,
            'section_id' => $assigned['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 2,
            'period_number' => 1,
            'starts_at' => '09:00',
            'ends_at' => '09:45',
            'status' => 'approved',
            'created_by' => $manager->id,
        ]);

        $this->actingAs($unrelated['teacher_user'], 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_record_officer_timetable_options_and_writes_derive_school_scope_and_reject_sunday(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $school = $scenario['school'];

        $term = Term::query()->create([
            'academic_year_id' => $scenario['academic_year']->id,
            'name' => 'Term 1',
            'sequence' => 1,
            'starts_on' => $scenario['academic_year']->starts_on->toDateString(),
            'ends_on' => $scenario['academic_year']->ends_on->toDateString(),
            'status' => 'active',
        ]);

        // Second academic year in the same school to verify dependent year filtering data
        $secondYear = AcademicYear::factory()->for($school)->create(['name' => '2027-2028', 'is_current' => false]);
        $secondClass = SchoolClass::factory()
            ->for($scenario['section']->schoolClass->gradeLevel, 'gradeLevel')
            ->for($secondYear, 'academicYear')
            ->create(['name' => 'Future Class']);
        $secondSection = Section::factory()->for($secondClass, 'schoolClass')->create(['name' => 'F']);
        $secondSubject = Subject::factory()->for($school)->create(['name' => 'Chemistry', 'code' => 'CHEM']);
        $secondClassSubject = ClassSubject::factory()->for($secondSection)->for($secondSubject)->create();
        TeacherAssignment::factory()->for($scenario['teacher'])->for($secondClassSubject)->create();

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        // Options endpoint derives school from authenticated Record Officer and returns real school-scoped data
        $optionsResponse = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/timetables/options')
            ->assertOk()
            ->assertJsonPath('data.school.id', $school->id)
            ->assertJsonPath('data.teachers.0.id', $scenario['teacher']->id);

        $yearIds = collect($optionsResponse->json('data.academic_years'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$scenario['academic_year']->id, $secondYear->id], $yearIds);
        $this->assertNotContains($otherSchool['academic_year']->id, $yearIds);

        $classSubjectIds = collect($optionsResponse->json('data.class_subjects'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$classSubject->id, $secondClassSubject->id], $classSubjectIds);
        $this->assertSame($term->id, $optionsResponse->json('data.academic_years.0.terms.0.id') ?? $optionsResponse->json('data.academic_years.1.terms.0.id'));

        // A section with no assigned subjects yet is still returned in options.classes so the Class and section dropdown shows it
        $unassignedSection = Section::factory()->for($scenario['section']->schoolClass, 'schoolClass')->create(['name' => 'NoSubj']);
        $optionsWithUnassigned = $this->actingAs($officer, 'sanctum')->getJson('/api/timetables/options')->assertOk();
        $allSectionIds = collect($optionsWithUnassigned->json('data.classes'))->flatMap(fn (array $cls) => collect($cls['sections'] ?? [])->pluck('id'))->all();
        $this->assertContains($unassignedSection->id, $allSectionIds);

        // Subject belonging to another section cannot be submitted against the selected section
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertUnprocessable()->assertJsonValidationErrors('class_subject_id');

        // Teacher not authorized to teach that class_subject cannot be submitted even in same school
        $otherTeacher = Teacher::factory()->for($school)->create();
        $otherTeacherAssignment = TeacherAssignment::factory()->for($otherTeacher)->for($secondClassSubject)->create();
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $otherTeacherAssignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertUnprocessable()->assertJsonValidationErrors('teacher_assignment_id');

        // Out-of-school school_id on options is rejected; Teacher cannot access Record Officer options
        $this->getJson('/api/timetables/options?school_id='.$otherSchool['school']->id)->assertNotFound();
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/timetables/options')->assertForbidden();

        // Sunday (weekday = 7) is rejected on create
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 7,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertUnprocessable()->assertJsonValidationErrors('weekday');

        // Client-supplied school_id for another school is rejected on create
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'school_id' => $otherSchool['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertNotFound();

        // Create succeeds without sending school_id (derived from Record Officer assignment)
        $created = $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 6, // Saturday remains valid
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated()
            ->assertJsonPath('data.school_id', $school->id)
            ->assertJsonPath('data.weekday', 6);
        $timetableId = (int) $created->json('data.id');

        // Sunday (weekday = 7) is rejected on update
        $this->actingAs($officer, 'sanctum')->putJson("/api/timetables/{$timetableId}", [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 7,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertUnprocessable()->assertJsonValidationErrors('weekday');

        // Existing historical Sunday timetable record remains preserved and readable
        $historicalSunday = Timetable::query()->create([
            'school_id' => $school->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'weekday' => 7,
            'period_number' => 2,
            'starts_at' => '09:00',
            'ends_at' => '09:45',
            'status' => 'approved',
            'created_by' => $officer->id,
        ]);

        $this->actingAs($officer, 'sanctum')->getJson('/api/timetables')
            ->assertOk()
            ->assertJsonFragment(['id' => $historicalSunday->id, 'weekday' => 7]);
    }

    public function test_teacher_conflict_validation_blocks_overlaps_across_classes_and_allows_non_overlapping_days_terms_and_rejected(): void
    {
        $scenario = $this->createAttendanceScenario();
        $school = $scenario['school'];
        $year = $scenario['academic_year'];

        $termOne = Term::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Term 1',
            'sequence' => 1,
            'starts_on' => $year->starts_on->toDateString(),
            'ends_on' => $year->starts_on->copy()->addMonths(4)->toDateString(),
            'status' => 'active',
        ]);
        $termTwo = Term::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Term 2',
            'sequence' => 2,
            'starts_on' => $year->starts_on->copy()->addMonths(5)->toDateString(),
            'ends_on' => $year->ends_on->toDateString(),
            'status' => 'active',
        ]);

        $classSubjectA = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignmentA = $scenario['teacher']->assignments()->where('class_subject_id', $classSubjectA->id)->firstOrFail();

        // Separate school class & section taught by the same teacher
        $secondClass = SchoolClass::factory()
            ->for($scenario['section']->schoolClass->gradeLevel, 'gradeLevel')
            ->for($year, 'academicYear')
            ->create(['name' => 'Class B']);
        $sectionB = Section::factory()->for($secondClass, 'schoolClass')->create(['name' => 'B']);
        $subjectB = Subject::factory()->for($school)->create(['name' => 'Physics', 'code' => 'PHY2']);
        $classSubjectB = ClassSubject::factory()->for($sectionB)->for($subjectB)->create();
        $assignmentB = TeacherAssignment::factory()->for($scenario['teacher'])->for($classSubjectB)->create();

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        // Base entry: Monday 08:00-08:45 in Section A (Term 1)
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'term_id' => $termOne->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubjectA->id,
            'teacher_assignment_id' => $assignmentA->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated();

        // Exact, partial, contained, and enclosing overlaps in Class B / Section B must all be rejected
        foreach ([
            ['08:00', '08:45'],
            ['08:30', '09:15'],
            ['08:10', '08:30'],
            ['07:45', '09:00'],
        ] as [$start, $end]) {
            $response = $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
                'academic_year_id' => $year->id,
                'term_id' => $termOne->id,
                'section_id' => $sectionB->id,
                'class_subject_id' => $classSubjectB->id,
                'teacher_assignment_id' => $assignmentB->id,
                'weekday' => 1,
                'period_number' => 2,
                'starts_at' => $start,
                'ends_at' => $end,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['teacher_assignment_id', 'starts_at']);

            $teacherError = (string) $response->json('errors.teacher_assignment_id.0');
            $this->assertStringContainsString('Monday', $teacherError);
            $this->assertStringContainsString('08:00–08:45', $teacherError);
            $this->assertStringContainsString($scenario['teacher']->first_name, $teacherError);
            $this->assertStringContainsString('Section '.$scenario['section']->name, $teacherError);
        }

        // Whole-year entry (term_id = null) overlapping Term 1 must also be rejected
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'term_id' => null,
            'section_id' => $sectionB->id,
            'class_subject_id' => $classSubjectB->id,
            'teacher_assignment_id' => $assignmentB->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertUnprocessable()->assertJsonValidationErrors(['teacher_assignment_id', 'starts_at']);

        // Back-to-back non-overlapping time on the same day (08:45-09:30) is allowed
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'term_id' => $termOne->id,
            'section_id' => $sectionB->id,
            'class_subject_id' => $classSubjectB->id,
            'teacher_assignment_id' => $assignmentB->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '08:45',
            'ends_at' => '09:30',
        ])->assertCreated();

        // Same time (08:00-08:45) on a different day (Tuesday) is allowed
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'term_id' => $termOne->id,
            'section_id' => $sectionB->id,
            'class_subject_id' => $classSubjectB->id,
            'teacher_assignment_id' => $assignmentB->id,
            'weekday' => 2,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated();

        // Same day and time in a different term (Term 2) is allowed
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'term_id' => $termTwo->id,
            'section_id' => $sectionB->id,
            'class_subject_id' => $classSubjectB->id,
            'teacher_assignment_id' => $assignmentB->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated();

        // A rejected timetable entry does not block scheduling the teacher at that slot
        Timetable::query()->create([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'term_id' => $termOne->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubjectA->id,
            'teacher_assignment_id' => $assignmentA->id,
            'weekday' => 1,
            'period_number' => 4,
            'starts_at' => '10:30',
            'ends_at' => '11:15',
            'status' => 'rejected',
            'created_by' => $officer->id,
        ]);

        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'term_id' => $termOne->id,
            'section_id' => $sectionB->id,
            'class_subject_id' => $classSubjectB->id,
            'teacher_assignment_id' => $assignmentB->id,
            'weekday' => 1,
            'period_number' => 4,
            'starts_at' => '10:30',
            'ends_at' => '11:15',
        ])->assertCreated();
    }

    public function test_teacher_conflict_validation_on_update_excludes_self_and_preserves_cross_school_isolation(): void
    {
        $schoolOne = $this->createAttendanceScenario();
        $schoolTwo = $this->createAttendanceScenario();

        $csOneA = ClassSubject::query()->where('section_id', $schoolOne['section']->id)->firstOrFail();
        $taOneA = $schoolOne['teacher']->assignments()->where('class_subject_id', $csOneA->id)->firstOrFail();

        $sectionOneB = Section::factory()->for($schoolOne['section']->schoolClass, 'schoolClass')->create(['name' => 'Section B']);
        $csOneB = ClassSubject::factory()->for($sectionOneB)->for($csOneA->subject)->create();
        $taOneB = TeacherAssignment::factory()->for($schoolOne['teacher'])->for($csOneB)->create();

        $officerOne = User::factory()->create();
        $this->assignRole($officerOne, 'record_officer', 'Record Officer');
        $officerOne->schools()->attach($schoolOne['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $officerTwo = User::factory()->create();
        $this->assignRole($officerTwo, 'record_officer', 'Record Officer');
        $officerTwo->schools()->attach($schoolTwo['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $draftAId = (int) $this->actingAs($officerOne, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $schoolOne['academic_year']->id,
            'section_id' => $schoolOne['section']->id,
            'class_subject_id' => $csOneA->id,
            'teacher_assignment_id' => $taOneA->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated()->json('data.id');

        $draftBId = (int) $this->actingAs($officerOne, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $schoolOne['academic_year']->id,
            'section_id' => $sectionOneB->id,
            'class_subject_id' => $csOneB->id,
            'teacher_assignment_id' => $taOneB->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '09:00',
            'ends_at' => '09:45',
        ])->assertCreated()->json('data.id');

        // Updating draft A to overlap its own previous slot succeeds (self excluded)
        $this->actingAs($officerOne, 'sanctum')->putJson("/api/timetables/{$draftAId}", [
            'academic_year_id' => $schoolOne['academic_year']->id,
            'section_id' => $schoolOne['section']->id,
            'class_subject_id' => $csOneA->id,
            'teacher_assignment_id' => $taOneA->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:10',
            'ends_at' => '08:55',
        ])->assertOk()->assertJsonPath('data.starts_at', '08:10');

        // Updating draft B into overlap with draft A fails with clear day/time error
        $updateConflict = $this->actingAs($officerOne, 'sanctum')->putJson("/api/timetables/{$draftBId}", [
            'academic_year_id' => $schoolOne['academic_year']->id,
            'section_id' => $sectionOneB->id,
            'class_subject_id' => $csOneB->id,
            'teacher_assignment_id' => $taOneB->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '08:40',
            'ends_at' => '09:25',
        ])->assertUnprocessable()->assertJsonValidationErrors(['teacher_assignment_id', 'starts_at']);
        $this->assertStringContainsString('Monday', (string) $updateConflict->json('errors.teacher_assignment_id.0'));
        $this->assertStringContainsString('08:10–08:55', (string) $updateConflict->json('errors.teacher_assignment_id.0'));

        // Cross-school isolation: School 2 creates an identical Monday 08:10-08:55 slot independently
        $csTwo = ClassSubject::query()->where('section_id', $schoolTwo['section']->id)->firstOrFail();
        $taTwo = $schoolTwo['teacher']->assignments()->where('class_subject_id', $csTwo->id)->firstOrFail();
        $this->actingAs($officerTwo, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $schoolTwo['academic_year']->id,
            'section_id' => $schoolTwo['section']->id,
            'class_subject_id' => $csTwo->id,
            'teacher_assignment_id' => $taTwo->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:10',
            'ends_at' => '08:55',
        ])->assertCreated();

        // School 2 officer cannot update School 1's entry
        $this->actingAs($officerTwo, 'sanctum')->putJson("/api/timetables/{$draftAId}", [
            'academic_year_id' => $schoolTwo['academic_year']->id,
            'section_id' => $schoolTwo['section']->id,
            'class_subject_id' => $csTwo->id,
            'teacher_assignment_id' => $taTwo->id,
            'weekday' => 2,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertNotFound();
    }

    public function test_non_overlapping_times_on_same_period_and_weekday_are_not_blocked_as_conflicts(): void
    {
        $scenario = $this->createAttendanceScenario();
        $school = $scenario['school'];
        $year = $scenario['academic_year'];
        $section = $scenario['section'];
        $csMath = ClassSubject::query()->where('section_id', $section->id)->firstOrFail();
        $taMath = $scenario['teacher']->assignments()->where('class_subject_id', $csMath->id)->firstOrFail();

        $secondSubject = Subject::factory()->for($school)->create(['name' => 'Algorithms', 'code' => 'ALG']);
        $csAlg = ClassSubject::factory()->for($section)->for($secondSubject)->create();
        $secondTeacher = Teacher::factory()->for($school)->create(['first_name' => 'Selam', 'last_name' => 'Tadesse']);
        $taAlg = TeacherAssignment::factory()->for($secondTeacher)->for($csAlg)->create();

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        // Existing saved Monday Period 1 (08:00-08:45)
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'section_id' => $section->id,
            'class_subject_id' => $csMath->id,
            'teacher_assignment_id' => $taMath->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated();

        // Saving Monday Period 1 at a completely different non-overlapping time (02:00-04:45) MUST succeed
        $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'section_id' => $section->id,
            'class_subject_id' => $csAlg->id,
            'teacher_assignment_id' => $taAlg->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '02:00',
            'ends_at' => '04:45',
        ])->assertCreated()->assertJsonPath('data.starts_at', '02:00')->assertJsonPath('data.ends_at', '04:45');

        // Truly overlapping Monday time (07:30-08:15) MUST still fail with actual conflicting section, teacher, day, and time
        $conflict = $this->actingAs($officer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'section_id' => $section->id,
            'class_subject_id' => $csAlg->id,
            'teacher_assignment_id' => $taAlg->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '07:30',
            'ends_at' => '08:15',
        ])->assertUnprocessable()->assertJsonValidationErrors(['starts_at']);

        $message = (string) $conflict->json('errors.starts_at.0');
        $this->assertStringContainsString('Section '.$section->name, $message);
        $this->assertStringContainsString($csMath->subject->name, $message);
        $this->assertStringContainsString($scenario['teacher']->first_name, $message);
        $this->assertStringContainsString('Monday', $message);
        $this->assertStringContainsString('08:00–08:45', $message);
    }

    public function test_saved_and_approved_timetable_reaches_every_authorized_role_and_stays_isolated(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherScenario = $this->createAttendanceScenario();
        $school = $scenario['school'];
        $year = $scenario['academic_year'];
        $sectionA = $scenario['section'];
        $csSubjectA = ClassSubject::query()->with('subject')->where('section_id', $sectionA->id)->firstOrFail();
        $taAssigned = $scenario['teacher']->assignments()->where('class_subject_id', $csSubjectA->id)->firstOrFail();

        // Record Officer & Director in the target school
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($school, ['position' => 'Director', 'status' => 'active']);

        // Unrelated teacher in the SAME school (teaching a different subject in section A)
        $otherSubject = Subject::factory()->for($school)->create(['name' => 'Biology', 'code' => 'BIO-X']);
        $csBiology = ClassSubject::factory()->for($sectionA)->for($otherSubject)->create();
        $otherTeacherUser = User::factory()->create();
        $this->assignRole($otherTeacherUser, 'teacher', 'Teacher');
        $otherTeacherUser->schools()->attach($school, ['position' => 'Teacher', 'status' => 'active']);
        $otherTeacher = Teacher::factory()->for($otherTeacherUser, 'user')->for($school)->create();
        TeacherAssignment::factory()->for($otherTeacher)->for($csBiology)->create();

        // Active student & linked parent in section A
        $activeStudentUser = User::factory()->create();
        $this->assignRole($activeStudentUser, 'student', 'Student');
        $activeStudentUser->schools()->attach($school, ['position' => 'Student', 'status' => 'active']);
        $scenario['student']->forceFill(['user_id' => $activeStudentUser->id])->save();

        $linkedParentUser = User::factory()->create();
        $this->assignRole($linkedParentUser, 'parent', 'Parent');
        $linkedParentProfile = StudentParent::query()->create([
            'user_id' => $linkedParentUser->id,
            'first_name' => 'Linked',
            'last_name' => 'Parent',
            'phone' => '0911000001',
        ]);
        $linkedParentProfile->students()->attach($scenario['student']->id, ['relationship' => 'parent', 'is_primary_contact' => true]);

        // Second section in the same school with an active student, a transferred student (previously section A), and an unlinked parent
        $sectionB = Section::factory()->for($sectionA->schoolClass, 'schoolClass')->create(['name' => 'Other-'.uniqid()]);
        $otherSectionStudentUser = User::factory()->create();
        $this->assignRole($otherSectionStudentUser, 'student', 'Student');
        $otherSectionStudentUser->schools()->attach($school, ['position' => 'Student', 'status' => 'active']);
        $otherSectionStudent = Student::factory()->for($school)->create(['user_id' => $otherSectionStudentUser->id]);
        StudentEnrollment::factory()
            ->for($otherSectionStudent)
            ->for($year)
            ->for($sectionA->schoolClass, 'schoolClass')
            ->for($sectionB)
            ->create(['status' => 'active']);

        $transferredStudentUser = User::factory()->create();
        $this->assignRole($transferredStudentUser, 'student', 'Student');
        $transferredStudentUser->schools()->attach($school, ['position' => 'Student', 'status' => 'active']);
        $transferredStudent = Student::factory()->for($school)->create(['user_id' => $transferredStudentUser->id]);
        StudentEnrollment::factory()
            ->for($transferredStudent)
            ->for($year)
            ->for($sectionA->schoolClass, 'schoolClass')
            ->for($sectionA)
            ->create(['status' => 'transferred']);

        $transferredParentUser = User::factory()->create();
        $this->assignRole($transferredParentUser, 'parent', 'Parent');
        $transferredParent = StudentParent::query()->create([
            'user_id' => $transferredParentUser->id,
            'first_name' => 'Transferred',
            'last_name' => 'Parent',
            'phone' => '0911000002',
        ]);
        $transferredParent->students()->attach($transferredStudent->id, ['relationship' => 'parent', 'is_primary_contact' => true]);

        $unlinkedParentUser = User::factory()->create();
        $this->assignRole($unlinkedParentUser, 'parent', 'Parent');
        StudentParent::query()->create([
            'user_id' => $unlinkedParentUser->id,
            'first_name' => 'Unlinked',
            'last_name' => 'Parent',
            'phone' => '0911000003',
        ]);

        // Education officers: regional (matching school region), school (matching school), out-of-region (other school's region)
        $regionalEo = User::factory()->create();
        $this->assignRole($regionalEo, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $regionalEo->id,
            'region_id' => $school->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-REG-'.uniqid(),
        ]);

        $schoolEo = User::factory()->create();
        $this->assignRole($schoolEo, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $schoolEo->id,
            'region_id' => $school->region_id,
            'school_id' => $school->id,
            'access_level' => 'school',
            'employee_number' => 'EO-SCH-'.uniqid(),
        ]);

        $outOfRegionEo = User::factory()->create();
        $this->assignRole($outOfRegionEo, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $outOfRegionEo->id,
            'region_id' => $otherScenario['school']->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-OUT-'.uniqid(),
        ]);

        // Other school roles & system admin
        $otherDirector = User::factory()->create();
        $this->assignRole($otherDirector, 'director', 'Director');
        $otherDirector->schools()->attach($otherScenario['school'], ['position' => 'Director', 'status' => 'active']);

        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');

        // 1. Record Officer saves two draft entries (entry 1 will be approved; entry 2 stays draft)
        $targetResp = $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'section_id' => $sectionA->id,
            'class_subject_id' => $csSubjectA->id,
            'teacher_assignment_id' => $taAssigned->id,
            'weekday' => 3,
            'period_number' => 2,
            'starts_at' => '10:00',
            'ends_at' => '10:45',
        ])->assertCreated();
        $targetId = (int) $targetResp->json('data.id');

        $draftResp = $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year->id,
            'section_id' => $sectionA->id,
            'class_subject_id' => $csSubjectA->id,
            'teacher_assignment_id' => $taAssigned->id,
            'weekday' => 4,
            'period_number' => 3,
            'starts_at' => '11:00',
            'ends_at' => '11:45',
        ])->assertCreated();
        $draftId = (int) $draftResp->json('data.id');

        // Drafts visible ONLY to same-school Record Officer & Director; hidden from everyone else
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($director, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(2, 'data');
        foreach ([$scenario['teacher_user'], $activeStudentUser, $linkedParentUser, $regionalEo, $schoolEo] as $viewer) {
            $this->actingAs($viewer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }

        // 2. Submit -> reject -> resubmit keeps entry hidden from non-managers until approved
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$targetId}/submit")
            ->assertOk()->assertJsonPath('data.status', 'pending');
        foreach ([$scenario['teacher_user'], $activeStudentUser, $linkedParentUser, $regionalEo] as $viewer) {
            $this->actingAs($viewer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }

        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$targetId}/review", [
            'decision' => 'rejected',
            'review_note' => 'Shift to approved slot',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');
        foreach ([$scenario['teacher_user'], $activeStudentUser, $linkedParentUser, $regionalEo] as $viewer) {
            $this->actingAs($viewer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }

        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$targetId}/submit")
            ->assertOk()->assertJsonPath('data.status', 'pending');
        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$targetId}/review", [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        // 3. Approved entry immediately reaches every authorized role with accurate persisted payload (draft2 stays hidden from non-managers)
        foreach ([
            $scenario['teacher_user'],
            $activeStudentUser,
            $linkedParentUser,
            $regionalEo,
            $schoolEo,
        ] as $authorizedViewer) {
            $this->actingAs($authorizedViewer, 'sanctum')->getJson('/api/timetables')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $targetId)
                ->assertJsonPath('data.0.status', 'approved')
                ->assertJsonPath('data.0.section_id', $sectionA->id)
                ->assertJsonPath('data.0.subject', $csSubjectA->subject->name)
                ->assertJsonPath('data.0.teacher.id', $scenario['teacher']->id)
                ->assertJsonPath('data.0.weekday', 3)
                ->assertJsonPath('data.0.starts_at', '10:00')
                ->assertJsonPath('data.0.ends_at', '10:45');
        }

        // Parent query with explicit linked child works; unlinked student returns 404
        $this->actingAs($linkedParentUser, 'sanctum')->getJson('/api/timetables?student_id='.$scenario['student']->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $targetId);
        $this->actingAs($linkedParentUser, 'sanctum')->getJson('/api/timetables?student_id='.$otherSectionStudent->id)
            ->assertNotFound();

        // Authorized Record Officer & Director retain both the approved entry and the draft
        foreach ([$recordOfficer, $director] as $manager) {
            $managerRows = $this->actingAs($manager, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(2, 'data');
            $ids = collect($managerRows->json('data'))->pluck('id')->all();
            $this->assertContains($targetId, $ids);
            $this->assertContains($draftId, $ids);
        }

        // 4. Strictly isolated from non-assigned teachers, other sections, transferred students, unlinked parents, out-of-scope EOs, other schools, and system_admin
        foreach ([
            $otherTeacherUser,
            $otherSectionStudentUser,
            $transferredStudentUser,
            $transferredParentUser,
            $unlinkedParentUser,
            $outOfRegionEo,
            $otherDirector,
            $otherScenario['teacher_user'],
        ] as $excludedViewer) {
            $this->actingAs($excludedViewer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }

        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/timetables')->assertForbidden();
    }

    public function test_term1_grade9_section_a_requires_approval_and_matches_active_enrollment_year_and_linked_parent(): void
    {
        $scenario = $this->createAttendanceScenario();
        $school = $scenario['school'];

        $year2026 = $scenario['academic_year'];
        $year2026->forceFill(['name' => '2026-2027', 'is_current' => true, 'status' => 'active'])->save();
        $term1_2026 = Term::query()->create([
            'academic_year_id' => $year2026->id,
            'name' => 'Term 1',
            'sequence' => 1,
            'starts_on' => $year2026->starts_on->toDateString(),
            'ends_on' => $year2026->ends_on->toDateString(),
            'status' => 'active',
        ]);

        $year2027 = AcademicYear::factory()->for($school)->create([
            'name' => '2027-2028',
            'is_current' => false,
            'status' => 'active',
            'starts_on' => $year2026->starts_on->copy()->addYear()->toDateString(),
            'ends_on' => $year2026->ends_on->copy()->addYear()->toDateString(),
        ]);
        $term1_2027 = Term::query()->create([
            'academic_year_id' => $year2027->id,
            'name' => 'Term 1',
            'sequence' => 1,
            'starts_on' => $year2027->starts_on->toDateString(),
            'ends_on' => $year2027->ends_on->toDateString(),
            'status' => 'active',
        ]);

        $grade6 = GradeLevel::factory()->for($school)->create(['name' => 'Grade 6', 'sequence' => 6]);
        $grade9 = GradeLevel::factory()->for($school)->create(['name' => 'Grade 9', 'sequence' => 9]);

        $class6_2026 = SchoolClass::factory()->for($grade6, 'gradeLevel')->for($year2026, 'academicYear')->create(['name' => 'Class 6']);
        $section6B_2026 = Section::factory()->for($class6_2026, 'schoolClass')->create(['name' => 'B']);

        $class9_2026 = SchoolClass::factory()->for($grade9, 'gradeLevel')->for($year2026, 'academicYear')->create(['name' => 'Class 9']);
        $sec9A_2026 = Section::factory()->for($class9_2026, 'schoolClass')->create(['name' => 'A']);
        $sec9B_2026 = Section::factory()->for($class9_2026, 'schoolClass')->create(['name' => 'B']);

        $class9_2027 = SchoolClass::factory()->for($grade9, 'gradeLevel')->for($year2027, 'academicYear')->create(['name' => 'Class 9']);
        $sec9A_2027 = Section::factory()->for($class9_2027, 'schoolClass')->create(['name' => 'A']);

        $chemistry = Subject::factory()->for($school)->create(['name' => 'Chemistry', 'code' => 'CHEM-9']);
        $cs2026 = ClassSubject::factory()->for($sec9A_2026)->for($chemistry)->create();
        $cs2027 = ClassSubject::factory()->for($sec9A_2027)->for($chemistry)->create();

        $chemTeacherUser = User::factory()->create();
        $this->assignRole($chemTeacherUser, 'teacher', 'Teacher');
        $chemTeacherUser->schools()->attach($school, ['position' => 'Teacher', 'status' => 'active']);
        $chemTeacher = Teacher::factory()->for($chemTeacherUser, 'user')->for($school)->create([
            'first_name' => 'Rahel',
            'last_name' => 'Tesfaye',
        ]);
        $ta2026 = TeacherAssignment::factory()->for($chemTeacher)->for($cs2026)->create();
        $ta2027 = TeacherAssignment::factory()->for($chemTeacher)->for($cs2027)->create();

        // Unassigned teacher in the same school
        $otherTeacherUser = $scenario['teacher_user'];

        // Student enrolled in 2026-2027 Grade 9/A + linked Parent
        $stu2026User = User::factory()->create();
        $this->assignRole($stu2026User, 'student', 'Student');
        $stu2026User->schools()->attach($school, ['position' => 'Student', 'status' => 'active']);
        $stu2026 = Student::factory()->for($school)->create(['user_id' => $stu2026User->id]);
        StudentEnrollment::factory()->for($stu2026)->for($year2026)->for($class9_2026, 'schoolClass')->for($sec9A_2026)->create(['status' => 'active']);
        $parent2026User = User::factory()->create();
        $this->assignRole($parent2026User, 'parent', 'Parent');
        $parent2026Profile = StudentParent::query()->create(['user_id' => $parent2026User->id, 'first_name' => 'Parent', 'last_name' => 'Cohort2026', 'phone' => '0911111111']);
        $parent2026Profile->students()->attach($stu2026->id, ['relationship' => 'parent', 'is_primary_contact' => true]);

        // Student promoted out of 2026-2027 Grade 6/B (completed) into 2027-2028 Grade 9/A (active) + linked Parent
        $stu2027User = User::factory()->create();
        $this->assignRole($stu2027User, 'student', 'Student');
        $stu2027User->schools()->attach($school, ['position' => 'Student', 'status' => 'active']);
        $stu2027 = Student::factory()->for($school)->create(['user_id' => $stu2027User->id]);
        StudentEnrollment::factory()->for($stu2027)->for($year2026)->for($class6_2026, 'schoolClass')->for($section6B_2026)->create(['status' => 'completed']);
        StudentEnrollment::factory()->for($stu2027)->for($year2027)->for($class9_2027, 'schoolClass')->for($sec9A_2027)->create(['status' => 'active']);
        $parent2027User = User::factory()->create();
        $this->assignRole($parent2027User, 'parent', 'Parent');
        $parent2027Profile = StudentParent::query()->create(['user_id' => $parent2027User->id, 'first_name' => 'Parent', 'last_name' => 'Cohort2027', 'phone' => '0922222222']);
        $parent2027Profile->students()->attach($stu2027->id, ['relationship' => 'parent', 'is_primary_contact' => true]);

        // Wrong-section student (2026-2027 Grade 9/B) and unlinked parent
        $secBStudentUser = User::factory()->create();
        $this->assignRole($secBStudentUser, 'student', 'Student');
        $secBStudent = Student::factory()->for($school)->create(['user_id' => $secBStudentUser->id]);
        StudentEnrollment::factory()->for($secBStudent)->for($year2026)->for($class9_2026, 'schoolClass')->for($sec9B_2026)->create(['status' => 'active']);
        $unlinkedParentUser = User::factory()->create();
        $this->assignRole($unlinkedParentUser, 'parent', 'Parent');
        StudentParent::query()->create(['user_id' => $unlinkedParentUser->id, 'first_name' => 'Unlinked', 'last_name' => 'Parent', 'phone' => '0933333333']);

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($school, ['position' => 'Director', 'status' => 'active']);

        // Options expose active student counts on both Grade 9 Section A records
        $optionsResp = $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/timetables/options')->assertOk();
        $classes = collect($optionsResp->json('data.classes'));
        $optSec2026 = collect($classes->firstWhere('id', $class9_2026->id)['sections'] ?? [])->firstWhere('id', $sec9A_2026->id);
        $optSec2027 = collect($classes->firstWhere('id', $class9_2027->id)['sections'] ?? [])->firstWhere('id', $sec9A_2027->id);
        $this->assertSame(1, $optSec2026['active_students_count'] ?? null);
        $this->assertSame(1, $optSec2027['active_students_count'] ?? null);

        // Record Officer saves Term 1, 2026-2027, Grade 9 Section A draft
        $draft2026Id = (int) $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year2026->id,
            'term_id' => $term1_2026->id,
            'section_id' => $sec9A_2026->id,
            'class_subject_id' => $cs2026->id,
            'teacher_assignment_id' => $ta2026->id,
            'weekday' => 2,
            'period_number' => 1,
            'starts_at' => '10:00',
            'ends_at' => '11:45',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        // Draft and pending entries stay hidden from students, parents, and teachers
        foreach ([$stu2026User, $parent2026User, $stu2027User, $parent2027User, $chemTeacherUser] as $user) {
            $this->actingAs($user, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$draft2026Id}/submit")->assertOk()->assertJsonPath('data.status', 'pending');
        foreach ([$stu2026User, $parent2026User, $chemTeacherUser] as $user) {
            $this->actingAs($user, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }

        // After Director approval, 2026-2027 Grade 9/A student, linked parent, and assigned teacher see it
        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$draft2026Id}/review", ['decision' => 'approved'])->assertOk();
        foreach ([$stu2026User, $parent2026User, $chemTeacherUser] as $user) {
            $this->actingAs($user, 'sanctum')->getJson('/api/timetables')
                ->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $draft2026Id)
                ->assertJsonPath('data.0.academic_year', '2026-2027')
                ->assertJsonPath('data.0.term', 'Term 1')
                ->assertJsonPath('data.0.section_id', $sec9A_2026->id)
                ->assertJsonPath('data.0.status', 'approved');
        }
        $this->actingAs($parent2026User, 'sanctum')->getJson('/api/timetables?student_id='.$stu2026->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $draft2026Id);

        // Must stay hidden from 2027-2028 student/parent, Section B student, unlinked parent, and unassigned teacher
        foreach ([$stu2027User, $parent2027User, $secBStudentUser, $unlinkedParentUser, $otherTeacherUser] as $excluded) {
            $this->actingAs($excluded, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        }
        $this->actingAs($parent2026User, 'sanctum')->getJson('/api/timetables?student_id='.$stu2027->id)->assertNotFound();

        // Saving, submitting, and approving the 2027-2028 Term 1 Grade 9/A slot reaches stu2027 & parent2027 without leaking to 2026-2027 student
        $draft2027Id = (int) $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $year2027->id,
            'term_id' => $term1_2027->id,
            'section_id' => $sec9A_2027->id,
            'class_subject_id' => $cs2027->id,
            'teacher_assignment_id' => $ta2027->id,
            'weekday' => 3,
            'period_number' => 1,
            'starts_at' => '09:55',
            'ends_at' => '10:45',
        ])->assertCreated()->json('data.id');
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$draft2027Id}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$draft2027Id}/review", ['decision' => 'approved'])->assertOk();

        $this->actingAs($stu2027User, 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $draft2027Id);
        $this->actingAs($parent2027User, 'sanctum')->getJson('/api/timetables?student_id='.$stu2027->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $draft2027Id);
        $this->actingAs($stu2026User, 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $draft2026Id);
        $this->actingAs($chemTeacherUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(2, 'data');
    }
}
