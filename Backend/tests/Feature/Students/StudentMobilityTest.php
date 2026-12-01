<?php

namespace Tests\Feature\Students;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class StudentMobilityTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_can_promote_student_within_their_school_and_keep_history(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $year = AcademicYear::factory()->for($scenario['school'])->create([
            'name' => 'Next year '.uniqid(), 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'is_current' => false,
        ]);
        $grade = GradeLevel::factory()->for($scenario['school'])->create(['name' => 'Grade 8', 'sequence' => 8]);
        $class = SchoolClass::factory()->for($grade, 'gradeLevel')->for($year, 'academicYear')->create();
        $section = Section::factory()->for($class, 'schoolClass')->create();

        $this->actingAs($officer, 'sanctum')->postJson('/api/students/'.$scenario['student']->id.'/promotions', [
            'from_enrollment_id' => $scenario['enrollment']->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'effective_on' => '2027-01-01',
        ])->assertCreated()->assertJsonPath('data.type', 'promotion');

        $this->assertDatabaseHas('student_enrollments', ['id' => $scenario['enrollment']->id, 'status' => 'completed']);
        $this->assertDatabaseHas('student_mobility_requests', ['student_id' => $scenario['student']->id, 'status' => 'approved']);
    }

    public function test_transfer_requires_source_school_director_approval_before_changing_school(): void
    {
        $source = $this->createAttendanceScenario();
        $destination = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($source['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($source['school'], ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->getJson('/api/student-mobility/destinations')
            ->assertOk()->assertJsonPath('data.0.id', $destination['school']->id);
        $this->getJson('/api/student-mobility/destinations/'.$destination['school']->id.'/academic-options')
            ->assertOk()->assertJsonPath('data.school.id', $destination['school']->id);
        $outsideOptions = $this->getJson('/api/schools/'.$destination['school']->id.'/academic-options');
        $this->assertContains($outsideOptions->status(), [403, 404]);

        $request = $this->actingAs($officer, 'sanctum')->postJson('/api/students/'.$source['student']->id.'/transfers', [
            'to_school_id' => $destination['school']->id,
            'from_enrollment_id' => $source['enrollment']->id,
            'academic_year_id' => $destination['academic_year']->id,
            'school_class_id' => $destination['section']->school_class_id,
            'section_id' => $destination['section']->id,
            'effective_on' => now()->toDateString(),
            'reason' => 'Family relocation',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $mobilityId = $request->json('data.id');
        $this->assertDatabaseHas('students', ['id' => $source['student']->id, 'school_id' => $source['school']->id]);
        $this->actingAs($director, 'sanctum')->postJson('/api/student-mobility/'.$mobilityId.'/review', [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('students', ['id' => $source['student']->id, 'school_id' => $destination['school']->id]);
        $this->assertDatabaseHas('student_enrollments', ['id' => $source['enrollment']->id, 'status' => 'transferred']);
    }
}
