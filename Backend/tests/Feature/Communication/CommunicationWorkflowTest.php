<?php

namespace Tests\Feature\Communication;

use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use App\Notifications\AssessmentWorkflowNotification;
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

        // Non-targeted role in the same school cannot view the student/parent-only announcement; targeted director/parent can
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/communication/announcements')
            ->assertOk()->assertJsonCount(0, 'data');

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $this->actingAs($director, 'sanctum')->postJson('/api/communication/announcements', [
            'school_id' => $scenario['school']->id,
            'title' => 'Staff briefing',
            'body' => 'Faculty meeting at 3 PM.',
            'audience_roles' => ['teacher'],
        ])->assertCreated();

        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/communication/announcements')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Staff briefing');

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

    public function test_unread_counts_notification_sources_read_updates_and_role_boundaries(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();

        $studentUser = User::factory()->create(['name' => 'Dawit Student']);
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $officer = User::factory()->create(['name' => 'Record Officer One']);
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $otherStudentUser = User::factory()->create();
        $this->assignRole($otherStudentUser, 'student', 'Student');
        Student::factory()->for($scenario['school'])->create(['user_id' => $otherStudentUser->id]);

        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');

        // 1. Direct message from teacher to student increments recipient unread message + notification counts, not sender's
        $messageResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/communication/messages', [
            'student_id' => $scenario['student']->id,
            'recipient_id' => $studentUser->id,
            'body' => 'Bring your lab workbook tomorrow.',
        ])->assertCreated();
        $messageId = (int) $messageResponse->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson('/api/communication/unread-counts')
            ->assertOk()
            ->assertJsonPath('data.unread_messages', 0)
            ->assertJsonPath('data.unread_notifications', 0);

        // 2. Announcement, Assignment, and Assessment notifications also reach Student with distinct source labels
        $this->actingAs($officer, 'sanctum')->postJson('/api/communication/announcements', [
            'school_id' => $scenario['school']->id,
            'title' => 'Science fair notice',
            'body' => 'Projects are due Friday.',
            'audience_roles' => ['student'],
        ])->assertCreated();

        $assignment = Assignment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $scenario['teacher']->assignments()->firstOrFail()->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Motion Worksheet',
            'instructions' => 'Solve questions 1-5.',
            'due_at' => now()->addDays(3),
            'maximum_score' => 20,
            'status' => 'draft',
        ]);
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson('/api/assignments/'.$assignment->id.'/publish')
            ->assertOk();

        $assessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Unit 2 Quiz',
            'type' => 'Quiz',
            'maximum_marks' => 25,
            'status' => 'closed',
        ]);
        $studentUser->notify(new AssessmentWorkflowNotification(
            'results_published',
            (int) $assessment->id,
            $assessment->title,
            'Results have been published for '.$assessment->title.'.',
        ));

        // 3. Unread counts endpoint & messages/notifications list reflect exact counts and source classification
        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/communication/unread-counts')
            ->assertOk()
            ->assertJsonPath('data.unread_messages', 1)
            ->assertJsonPath('data.unread_notifications', 4);

        $this->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $notifResponse = $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 4)
            ->assertJsonCount(4, 'data.data');

        $sources = collect($notifResponse->json('data.data'))->pluck('source_label')->all();
        $this->assertEqualsCanonicalizing(['Message', 'Announcement', 'Assignment', 'Assessment'], $sources);

        $this->getJson('/api/notifications?source=assignment')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.source', 'assignment')
            ->assertJsonPath('data.data.0.source_label', 'Assignment');

        // 4. Cross-user & System Admin boundaries enforced
        $firstNotificationId = (string) $notifResponse->json('data.data.0.id');
        $this->actingAs($otherStudentUser, 'sanctum')
            ->postJson("/api/communication/messages/{$messageId}/read")
            ->assertNotFound();
        $this->actingAs($otherStudentUser, 'sanctum')
            ->postJson("/api/notifications/{$firstNotificationId}/read")
            ->assertNotFound();

        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/communication/unread-counts')->assertForbidden();
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/notifications')->assertForbidden();
        $this->actingAs($systemAdmin, 'sanctum')->postJson('/api/notifications/read-all')->assertForbidden();

        // 5. Marking message & notifications read updates unread counts accurately
        $this->actingAs($studentUser, 'sanctum')
            ->postJson("/api/communication/messages/{$messageId}/read")
            ->assertOk()
            ->assertJsonPath('unread_messages', 0);

        $this->postJson("/api/notifications/{$firstNotificationId}/read")
            ->assertOk()
            ->assertJsonPath('unread_notifications', 3);

        $this->postJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('unread_notifications', 0);

        $this->getJson('/api/communication/unread-counts')
            ->assertOk()
            ->assertJsonPath('data.unread_messages', 0)
            ->assertJsonPath('data.unread_notifications', 0);
    }

    public function test_student_can_message_and_receive_replies_from_own_active_school_director_only(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();

        $directorA = User::factory()->create(['name' => 'Director Alpha']);
        $this->assignRole($directorA, 'director', 'Director');
        $directorA->schools()->attach($schoolA['school'], ['position' => 'Director', 'status' => 'active']);

        $inactiveDirectorA = User::factory()->create(['name' => 'Former Director Alpha']);
        $this->assignRole($inactiveDirectorA, 'director', 'Director');
        $inactiveDirectorA->schools()->attach($schoolA['school'], ['position' => 'Director', 'status' => 'inactive']);

        $directorB = User::factory()->create(['name' => 'Director Beta']);
        $this->assignRole($directorB, 'director', 'Director');
        $directorB->schools()->attach($schoolB['school'], ['position' => 'Director', 'status' => 'active']);

        $studentAUser = User::factory()->create(['name' => 'Student Alpha']);
        $this->assignRole($studentAUser, 'student', 'Student');
        $schoolA['student']->forceFill(['user_id' => $studentAUser->id])->save();

        $studentBUser = User::factory()->create(['name' => 'Student Beta']);
        $this->assignRole($studentBUser, 'student', 'Student');
        $schoolB['student']->forceFill(['user_id' => $studentBUser->id])->save();

        // Student sees only own active school's active director + assigned teacher (never other-school or inactive directors)
        $recipientsResponse = $this->actingAs($studentAUser, 'sanctum')
            ->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)
            ->assertOk()
            ->assertJsonPath('student.school_id', $schoolA['school']->id)
            ->assertJsonFragment(['id' => $directorA->id, 'role' => 'director'])
            ->assertJsonFragment(['id' => $schoolA['teacher_user']->id, 'role' => 'teacher']);

        $recipientIds = collect($recipientsResponse->json('data'))->pluck('id')->all();
        $this->assertNotContains($directorB->id, $recipientIds);
        $this->assertNotContains($inactiveDirectorA->id, $recipientIds);

        // Spoofing another student's ID fails even to fetch recipients or send messages
        $this->getJson('/api/communication/recipients?student_id='.$schoolB['student']->id)->assertNotFound();
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolB['student']->id,
            'recipient_id' => $directorB->id,
            'body' => 'Spoofed student attempt',
        ])->assertNotFound();

        // Cross-school director recipient is denied
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $directorB->id,
            'body' => 'Cross school attempt',
        ])->assertNotFound();

        // Spoofed school_id in request payload is ignored; backend persists student's actual active school
        $sentToDirector = $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $directorA->id,
            'school_id' => $schoolB['school']->id,
            'body' => 'Requesting an official enrollment letter.',
        ])->assertCreated()
            ->assertJsonPath('data.school_id', $schoolA['school']->id)
            ->assertJsonPath('data.student_id', $schoolA['student']->id)
            ->assertJsonPath('data.recipient.id', $directorA->id);

        $messageId = (int) $sentToDirector->json('data.id');

        // School B Director never sees School A's messages or unread count, and cannot read or reply to them
        $this->actingAs($directorB, 'sanctum')
            ->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson('/api/communication/unread-counts')
            ->assertOk()
            ->assertJsonPath('data.unread_messages', 0);
        $this->postJson("/api/communication/messages/{$messageId}/read")->assertNotFound();
        $this->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)->assertNotFound();
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $studentAUser->id,
            'body' => 'Cross-school reply attempt',
        ])->assertNotFound();

        // School A Director sees the message, marks it read, and replies through the messaging workflow
        $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.body', 'Requesting an official enrollment letter.');

        $this->postJson("/api/communication/messages/{$messageId}/read")
            ->assertOk()
            ->assertJsonPath('unread_messages', 0);

        $this->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $studentAUser->id, 'role' => 'student']);

        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $studentAUser->id,
            'body' => 'Please collect your letter tomorrow morning.',
        ])->assertCreated()
            ->assertJsonPath('data.school_id', $schoolA['school']->id);

        $this->actingAs($studentAUser, 'sanctum')
            ->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('unread_count', 1);

        // Inactive student cannot message their previous school's Director
        $schoolA['student']->forceFill(['status' => 'inactive'])->save();
        $this->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)->assertNotFound();
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $directorA->id,
            'body' => 'Inactive student message',
        ])->assertNotFound();
    }

    public function test_parent_with_children_in_different_schools_can_message_each_director_and_receive_replies(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $schoolC = $this->createAttendanceScenario();

        $directorA = User::factory()->create(['name' => 'Director School A']);
        $this->assignRole($directorA, 'director', 'Director');
        $directorA->schools()->attach($schoolA['school'], ['position' => 'Director', 'status' => 'active']);

        $directorB = User::factory()->create(['name' => 'Director School B']);
        $this->assignRole($directorB, 'director', 'Director');
        $directorB->schools()->attach($schoolB['school'], ['position' => 'Director', 'status' => 'active']);

        $directorC = User::factory()->create(['name' => 'Director School C']);
        $this->assignRole($directorC, 'director', 'Director');
        $directorC->schools()->attach($schoolC['school'], ['position' => 'Director', 'status' => 'active']);

        $parentUser = User::factory()->create(['name' => 'Multi-School Parent']);
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Multi',
            'last_name' => 'Parent',
        ]);
        $schoolA['student']->parents()->attach($parent->id, ['relationship' => 'mother', 'is_primary_contact' => true]);
        $schoolB['student']->parents()->attach($parent->id, ['relationship' => 'mother', 'is_primary_contact' => false]);

        $recordOfficerA = User::factory()->create();
        $this->assignRole($recordOfficerA, 'record_officer', 'Record Officer');
        $recordOfficerA->schools()->attach($schoolA['school'], ['position' => 'Record Officer', 'status' => 'active']);

        // Linked children include school metadata so UI clearly distinguishes schools
        $childrenResponse = $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/results/children')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $childSchoolNames = collect($childrenResponse->json('data'))->pluck('school.name')->all();
        $this->assertEqualsCanonicalizing([$schoolA['school']->name, $schoolB['school']->name], $childSchoolNames);

        // Recipients for child A include Director A only; child B includes Director B only
        $recipientsA = $this->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)
            ->assertOk()
            ->assertJsonPath('student.school_id', $schoolA['school']->id)
            ->assertJsonFragment(['id' => $directorA->id, 'role' => 'director']);
        $this->assertNotContains($directorB->id, collect($recipientsA->json('data'))->pluck('id')->all());
        $this->assertNotContains($directorC->id, collect($recipientsA->json('data'))->pluck('id')->all());

        $recipientsB = $this->getJson('/api/communication/recipients?student_id='.$schoolB['student']->id)
            ->assertOk()
            ->assertJsonPath('student.school_id', $schoolB['school']->id)
            ->assertJsonFragment(['id' => $directorB->id, 'role' => 'director']);
        $this->assertNotContains($directorA->id, collect($recipientsB->json('data'))->pluck('id')->all());
        $this->assertNotContains($directorC->id, collect($recipientsB->json('data'))->pluck('id')->all());

        // Unlinked child in School C is rejected
        $this->getJson('/api/communication/recipients?student_id='.$schoolC['student']->id)->assertNotFound();

        // Cross-school child/director pairing is denied
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $directorB->id,
            'body' => 'Wrong school director for child A',
        ])->assertNotFound();

        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolC['student']->id,
            'recipient_id' => $directorC->id,
            'body' => 'Unlinked child message',
        ])->assertNotFound();

        // Parent messages Director A about Child A and Director B about Child B
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $directorA->id,
            'body' => 'Question regarding Child A at School A.',
        ])->assertCreated()
            ->assertJsonPath('data.school_id', $schoolA['school']->id)
            ->assertJsonPath('data.student_id', $schoolA['student']->id);

        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolB['student']->id,
            'recipient_id' => $directorB->id,
            'body' => 'Question regarding Child B at School B.',
        ])->assertCreated()
            ->assertJsonPath('data.school_id', $schoolB['school']->id)
            ->assertJsonPath('data.student_id', $schoolB['student']->id);

        // Director A sees only Child A's message and replies; Director B sees only Child B's message and replies
        $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_id', $schoolA['student']->id);
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $parentUser->id,
            'body' => 'Director A reply to Child A parent.',
        ])->assertCreated();
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolB['student']->id,
            'recipient_id' => $parentUser->id,
            'body' => 'Director A cross-school attempt for Child B',
        ])->assertNotFound();

        $this->actingAs($directorB, 'sanctum')
            ->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_id', $schoolB['student']->id);
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolB['student']->id,
            'recipient_id' => $parentUser->id,
            'body' => 'Director B reply to Child B parent.',
        ])->assertCreated();

        // Existing role restrictions remain preserved
        $this->actingAs($schoolA['teacher_user'], 'sanctum')
            ->postJson('/api/communication/messages', [
                'student_id' => $schoolA['student']->id,
                'recipient_id' => $directorA->id,
                'body' => 'Teacher cannot message director through student/parent path',
            ])->assertNotFound();
        $this->actingAs($recordOfficerA, 'sanctum')
            ->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)
            ->assertForbidden();
        $this->postJson('/api/communication/messages', [
            'student_id' => $schoolA['student']->id,
            'recipient_id' => $directorA->id,
            'body' => 'Record officer denied direct messaging',
        ])->assertForbidden();
    }
}
