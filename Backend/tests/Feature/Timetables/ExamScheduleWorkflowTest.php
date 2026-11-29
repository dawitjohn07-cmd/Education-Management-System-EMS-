<?php

namespace Tests\Feature\Timetables;

use App\Models\AcademicYear;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class ExamScheduleWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_can_create_and_submit_exam_for_assigned_teacher_and_director_can_approve(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $payload = $this->payload($scenario, (int) $classSubject->subject_id, (int) $scenario['teacher']->id);

        $created = $this->actingAs($officer, 'sanctum')->postJson('/api/exam-schedules', $payload)
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $examId = (int) $created->json('data.id');
        $this->actingAs($officer, 'sanctum')->postJson('/api/exam-schedules/'.$examId.'/submit')
            ->assertOk()->assertJsonPath('data.status', 'pending');

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $this->actingAs($director, 'sanctum')->postJson('/api/exam-schedules/'.$examId.'/review', [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/exam-schedules')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_exam_schedule_rejects_unassigned_teacher_and_school_class_year_mismatch(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $unassignedUser = User::factory()->create();
        $unassignedTeacher = Teacher::factory()->for($unassignedUser, 'user')->for($scenario['school'])->create();

        $this->actingAs($officer, 'sanctum')->postJson('/api/exam-schedules', $this->payload(
            $scenario,
            (int) $classSubject->subject_id,
            (int) $unassignedTeacher->id,
        ))->assertUnprocessable()->assertJsonValidationErrors('section_id');

        $nextYear = now()->addYear();
        $otherYear = AcademicYear::factory()->for($scenario['school'])->create([
            'name' => (string) $nextYear->year,
            'starts_on' => $nextYear->copy()->startOfYear()->toDateString(),
            'ends_on' => $nextYear->copy()->endOfYear()->toDateString(),
        ]);
        $this->postJson('/api/exam-schedules', $this->payload(
            $scenario,
            (int) $classSubject->subject_id,
            (int) $scenario['teacher']->id,
            (int) $otherYear->id,
        ))->assertUnprocessable()->assertJsonValidationErrors('section_id');
    }

    /** @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function payload(array $scenario, int $subjectId, int $teacherId, ?int $academicYearId = null): array
    {
        return [
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $academicYearId ?? $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'title' => 'Term examination',
            'exam_date' => now()->addWeek()->toDateString(),
            'starts_at' => '09:00',
            'ends_at' => '10:00',
            'room' => 'Room 4',
        ];
    }
}
