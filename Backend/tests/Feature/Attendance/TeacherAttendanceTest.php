<?php

namespace Tests\Feature\Attendance;

use App\Models\TeacherAttendanceRecord;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class TeacherAttendanceTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_cannot_view_or_record_teacher_attendance(): void
    {
        $scenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $this->actingAs($recordOfficer, 'sanctum')
            ->getJson('/api/attendance/teachers')
            ->assertForbidden();

        $this->actingAs($recordOfficer, 'sanctum')
            ->postJson('/api/attendance/teachers', [
                'teacher_id' => $scenario['teacher']->id,
                'attendance_date' => now()->toDateString(),
                'status' => 'late',
                'check_in_at' => now()->setTime(8, 15)->toIso8601String(),
                'notes' => 'Arrived after the morning bell.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('teacher_attendance_records', 0);
    }

    public function test_director_and_teacher_retain_read_access_to_teacher_attendance_records(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchoolScenario = $this->createAttendanceScenario();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], [
            'position' => 'Director',
            'status' => 'active',
        ]);

        $ownRecord = TeacherAttendanceRecord::query()->create([
            'school_id' => $scenario['school']->id,
            'teacher_id' => $scenario['teacher']->id,
            'recorded_by' => $director->id,
            'attendance_date' => now()->toDateString(),
            'status' => 'present',
        ]);

        $otherRecord = TeacherAttendanceRecord::query()->create([
            'school_id' => $otherSchoolScenario['school']->id,
            'teacher_id' => $otherSchoolScenario['teacher']->id,
            'recorded_by' => $otherSchoolScenario['teacher_user']->id,
            'attendance_date' => now()->toDateString(),
            'status' => 'late',
        ]);

        $this->actingAs($director, 'sanctum')
            ->getJson('/api/attendance/teachers')
            ->assertOk()
            ->assertJsonFragment(['id' => $ownRecord->id])
            ->assertJsonMissing(['id' => $otherRecord->id]);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson('/api/attendance/teachers')
            ->assertOk()
            ->assertJsonFragment(['id' => $ownRecord->id])
            ->assertJsonMissing(['id' => $otherRecord->id]);
    }
}
