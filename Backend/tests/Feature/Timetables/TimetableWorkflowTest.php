<?php

namespace Tests\Feature\Timetables;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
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
}
