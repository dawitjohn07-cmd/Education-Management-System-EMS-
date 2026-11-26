<?php

namespace Tests\Feature\Attendance;

use App\Models\TeacherAttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class TeacherAttendanceTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    public function test_record_officer_records_teacher_attendance_in_their_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $response = $this->actingAs($recordOfficer, 'web')
            ->postJson('/api/attendance/teachers', [
                'teacher_id' => $scenario['teacher']->id,
                'attendance_date' => now()->toDateString(),
                'status' => 'late',
                'check_in_at' => now()->setTime(8, 15)->toIso8601String(),
                'notes' => 'Arrived after the morning bell.',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', 'late');
        $this->assertDatabaseHas('teacher_attendance_records', [
            'teacher_id' => $scenario['teacher']->id,
            'school_id' => $scenario['school']->id,
            'recorded_by' => $recordOfficer->id,
            'status' => 'late',
        ]);
    }

    public function test_record_officer_cannot_record_for_a_teacher_in_another_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchoolScenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $this->actingAs($recordOfficer, 'web')
            ->postJson('/api/attendance/teachers', [
                'teacher_id' => $otherSchoolScenario['teacher']->id,
                'attendance_date' => now()->toDateString(),
                'status' => 'present',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('teacher_attendance_records', 0);
    }

    public function test_teacher_attendance_is_unique_per_teacher_and_date(): void
    {
        $scenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);
        $payload = [
            'teacher_id' => $scenario['teacher']->id,
            'attendance_date' => now()->toDateString(),
            'status' => 'present',
        ];

        $this->actingAs($recordOfficer, 'web')
            ->postJson('/api/attendance/teachers', $payload)
            ->assertCreated();
        $this->postJson('/api/attendance/teachers', $payload)->assertUnprocessable();

        $this->assertSame(1, TeacherAttendanceRecord::query()->count());
    }

    public function test_teacher_check_out_must_follow_check_in(): void
    {
        $scenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $this->actingAs($recordOfficer, 'web')
            ->postJson('/api/attendance/teachers', [
                'teacher_id' => $scenario['teacher']->id,
                'attendance_date' => now()->toDateString(),
                'status' => 'present',
                'check_in_at' => now()->setTime(9, 0)->toIso8601String(),
                'check_out_at' => now()->setTime(8, 0)->toIso8601String(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('check_out_at');

        $this->assertDatabaseCount('teacher_attendance_records', 0);
    }
}
