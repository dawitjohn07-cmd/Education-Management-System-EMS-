<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class ReviewAttendanceTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    public function test_director_can_approve_submitted_attendance_for_their_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
            ->assertCreated();

        $attendanceSession = AttendanceSession::query()->firstOrFail();
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/attendance/sessions/{$attendanceSession->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantAttendanceReview($director);
        $director->schools()->attach($scenario['school'], [
            'position' => 'Director',
            'status' => 'active',
        ]);

        $this->actingAs($director, 'sanctum');
        $this->assertSame($director->id, auth('sanctum')->id());
        $this->assertSame($director->id, auth()->id());

        $this->postJson("/api/attendance/sessions/{$attendanceSession->id}/review", [
            'decision' => 'approved',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('attendance_sessions', [
            'id' => $attendanceSession->id,
            'status' => 'approved',
            'reviewed_by' => $director->id,
        ]);
    }

    public function test_record_officer_cannot_approve_attendance(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];

        $this->actingAs($teacher, 'sanctum')->postJson('/api/attendance/sessions', [
            'section_id' => $scenario['section']->id,
            'attendance_date' => now()->toDateString(),
            'session_type' => 'daily',
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'present',
            ]],
        ])->assertCreated();

        $attendanceSession = AttendanceSession::query()->firstOrFail();
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/attendance/sessions/{$attendanceSession->id}/submit")
            ->assertOk();

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $this->actingAs($recordOfficer, 'sanctum')
            ->postJson("/api/attendance/sessions/{$attendanceSession->id}/review", [
                'decision' => 'approved',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('attendance_sessions', [
            'id' => $attendanceSession->id,
            'status' => 'submitted',
            'reviewed_by' => null,
        ]);
    }

    public function test_rejection_requires_a_review_note(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];

        $this->actingAs($teacher, 'sanctum')->postJson('/api/attendance/sessions', [
            'section_id' => $scenario['section']->id,
            'attendance_date' => now()->toDateString(),
            'session_type' => 'daily',
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'present',
            ]],
        ])->assertCreated();

        $attendanceSession = AttendanceSession::query()->firstOrFail();
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/attendance/sessions/{$attendanceSession->id}/submit")
            ->assertOk();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], [
            'position' => 'Director',
            'status' => 'active',
        ]);

        $this->actingAs($director, 'sanctum')
            ->postJson("/api/attendance/sessions/{$attendanceSession->id}/review", [
                'decision' => 'rejected',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('review_note');
    }

    private function grantAttendanceReview(User $user): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'attendance.review'],
            ['label' => 'Review attendance', 'module' => 'attendance'],
        );
        $directorRole = Role::query()->where('name', 'director')->firstOrFail();
        $directorRole->permissions()->syncWithoutDetaching([$permission->id]);

        $this->assertTrue($user->hasPermissionTo('attendance.review'));
    }
}
