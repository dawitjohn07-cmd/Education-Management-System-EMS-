<?php

namespace Tests\Feature\Attendance;

use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class ReadStudentAttendanceTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    public function test_parent_can_read_attendance_for_a_linked_child(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];

        $recordResponse = $this->actingAs($teacher, 'web')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ]);
        $recordResponse->assertCreated();
        $sessionId = $recordResponse->json('data.id');
        $this->postJson("/api/attendance/sessions/{$sessionId}/submit")->assertOk();

        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Test',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($scenario['student'], [
            'relationship' => 'parent',
            'is_primary_contact' => true,
        ]);

        $response = $this->actingAs($parentUser, 'web')
            ->getJson("/api/attendance/students/{$scenario['student']->id}/records");

        $response->assertOk();
        $response->assertJsonPath('data.0.status', 'present');
        $response->assertJsonMissingPath('data.0.notes');
    }

    public function test_parent_cannot_read_attendance_for_an_unlinked_student(): void
    {
        $scenario = $this->createAttendanceScenario();
        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Test',
            'last_name' => 'Parent',
        ]);

        $this->actingAs($parentUser, 'web')
            ->getJson("/api/attendance/students/{$scenario['student']->id}/records")
            ->assertNotFound();
    }

    public function test_linked_student_account_requires_the_student_role(): void
    {
        $scenario = $this->createAttendanceScenario();
        $user = User::factory()->create();
        $student = Student::factory()
            ->for($user, 'user')
            ->for($scenario['school'])
            ->create();

        $this->actingAs($user, 'web')
            ->getJson("/api/attendance/students/{$student->id}/records")
            ->assertNotFound();

        $this->assignRole($user, 'student', 'Student');

        $this->getJson("/api/attendance/students/{$student->id}/records")
            ->assertOk()
            ->assertJsonPath('data', []);
    }
}
