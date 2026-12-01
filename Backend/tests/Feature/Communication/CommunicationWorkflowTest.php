<?php

namespace Tests\Feature\Communication;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class CommunicationWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_notifications_response_contains_an_iterable_page_inside_the_data_envelope(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $this->assertIsArray($response->json('data.data'));
    }

    public function test_teacher_can_message_assigned_student_and_only_participants_can_read_it(): void
    {
        $scenario = $this->createAttendanceScenario();
        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/communication/messages', [
            'student_id' => $scenario['student']->id,
            'recipient_id' => $studentUser->id,
            'body' => 'Please review the assignment feedback.',
        ])->assertCreated()->assertJsonPath('data.body', 'Please review the assignment feedback.');

        $this->actingAs($studentUser, 'sanctum')->getJson('/api/communication/messages')
            ->assertOk()->assertJsonCount(1, 'data');

        $other = $this->createAttendanceScenario();
        $this->actingAs($other['teacher_user'], 'sanctum')->getJson('/api/communication/messages')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_record_officer_publishes_school_announcement_and_linked_student_can_read_it(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $this->actingAs($officer, 'sanctum')->postJson('/api/communication/announcements', [
            'school_id' => $scenario['school']->id,
            'title' => 'School calendar update',
            'body' => 'The term calendar has been updated.',
            'audience_roles' => ['student', 'parent'],
        ])->assertCreated();

        $this->actingAs($studentUser, 'sanctum')->getJson('/api/communication/announcements')
            ->assertOk()->assertJsonPath('data.0.title', 'School calendar update');

        $unrelatedStudent = User::factory()->create();
        $this->assignRole($unrelatedStudent, 'student', 'Student');
        Student::factory()->create(['user_id' => $unrelatedStudent->id]);
        $this->actingAs($unrelatedStudent, 'sanctum')->getJson('/api/communication/announcements')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_teacher_cannot_publish_school_announcements_even_if_permission_is_granted(): void
    {
        $scenario = $this->createAttendanceScenario();
        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/communication/announcements', [
            'school_id' => $scenario['school']->id,
            'title' => 'Teacher announcement',
            'body' => 'Not authorized for teacher publishing.',
            'audience_roles' => ['student'],
        ])->assertForbidden();

        $permission = Permission::query()->where('name', 'announcements.manage')->firstOrFail();
        Role::query()->where('name', 'teacher')->firstOrFail()->permissions()->syncWithoutDetaching([$permission->id]);
        $this->assertTrue($scenario['teacher_user']->hasPermissionTo('announcements.manage'));
        $this->actingAs($scenario['teacher_user']->fresh(), 'sanctum')->postJson('/api/communication/announcements', [
            'school_id' => $scenario['school']->id,
            'title' => 'Teacher announcement',
            'body' => 'The role allowlist still blocks publication.',
            'audience_roles' => ['student'],
        ])->assertForbidden();
    }
}
