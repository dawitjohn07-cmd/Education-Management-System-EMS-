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
}
