<?php

namespace Tests\Feature\Assignments;

use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class AssignmentWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_teacher_publishes_assignment_student_submits_and_teacher_grades(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $draft = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'title' => 'Fractions practice',
            'instructions' => 'Show your working for each question.',
            'due_at' => now()->addDay()->toIso8601String(),
            'maximum_score' => 10,
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $assignmentId = $draft->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments/'.$assignmentId.'/publish')
            ->assertOk()->assertJsonPath('data.status', 'published');

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $submission = $this->actingAs($studentUser, 'sanctum')->postJson('/api/assignments/'.$assignmentId.'/submissions', [
            'answer' => 'Each numerator is multiplied by the same factor.',
        ])->assertCreated();
        $submissionId = $submission->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments/'.$assignmentId.'/submissions/'.$submissionId.'/grade', [
            'score' => 9,
            'feedback' => 'Clear working.',
        ])->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', '9.00');

        $this->actingAs($studentUser, 'sanctum')->getJson('/api/assignments')
            ->assertOk()->assertJsonPath('data.0.id', $assignmentId)
            ->assertJsonPath('data.0.submissions.0.feedback', 'Clear working.');
    }

    public function test_unrelated_teacher_cannot_view_or_manage_another_school_assignment(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'title' => 'Private class work',
            'instructions' => 'Complete the exercise.',
            'due_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated();

        $this->actingAs($otherSchool['teacher_user'], 'sanctum')->getJson('/api/assignments')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_record_officer_has_no_assignment_permissions_and_is_denied_all_assignment_endpoints(): void
    {
        $recordOfficerRole = Role::query()->where('name', 'record_officer')->firstOrFail();
        $viewSchoolPermission = Permission::query()->where('name', 'assignments.view_school')->firstOrFail();
        // Verify reseeding detaches prior assignment permissions from record_officer while preserving unrelated ones.
        $recordOfficerRole->permissions()->syncWithoutDetaching([$viewSchoolPermission->id]);
        $this->seed(EmsAccessControlSeeder::class);

        $this->assertFalse($recordOfficerRole->permissions()->where('name', 'assignments.view_school')->exists());
        $this->assertFalse($recordOfficerRole->permissions()->where('name', 'assignments.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'students.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'timetables.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'reports.view_school')->exists());

        $teacherRole = Role::query()->where('name', 'teacher')->firstOrFail();
        $directorRole = Role::query()->where('name', 'director')->firstOrFail();
        $this->assertTrue($teacherRole->permissions()->where('name', 'assignments.manage')->exists());
        $this->assertTrue($directorRole->permissions()->where('name', 'assignments.view_school')->exists());

        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $draftResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'title' => 'Geometry homework',
            'instructions' => 'Solve exercises 1 to 5.',
            'due_at' => now()->addDay()->toIso8601String(),
            'maximum_score' => 20,
        ])->assertCreated();
        $assignmentId = (int) $draftResponse->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/publish")
            ->assertOk();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $submissionResponse = $this->actingAs($studentUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Completed all five geometry proofs.',
            ])
            ->assertCreated();
        $submissionId = (int) $submissionResponse->json('data.id');

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $payload = [
            'academic_year_id' => $scenario['academic_year']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'title' => 'Unauthorized officer work',
            'instructions' => 'Should be forbidden.',
            'due_at' => now()->addDay()->toIso8601String(),
        ];

        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/assignments')->assertForbidden();
        $this->postJson('/api/assignments', $payload)->assertForbidden();
        $this->putJson("/api/assignments/{$assignmentId}", $payload)->assertForbidden();
        $this->deleteJson("/api/assignments/{$assignmentId}")->assertForbidden();
        $this->postJson("/api/assignments/{$assignmentId}/publish")->assertForbidden();
        $this->getJson("/api/assignments/{$assignmentId}/submissions")->assertForbidden();
        $this->postJson("/api/assignments/{$assignmentId}/submissions", ['answer' => 'No access'])->assertForbidden();
        $this->postJson("/api/assignments/{$assignmentId}/submissions/{$submissionId}/grade", [
            'score' => 15,
            'feedback' => 'Should be forbidden',
        ])->assertForbidden();

        // Director, Teacher, and Student retain authorized access
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($director, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assignmentId);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $submissionId);

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assignmentId);
    }

    public function test_student_can_submit_answer_with_private_file_and_teacher_and_director_can_retrieve_it(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $scenario = $this->createAttendanceScenario();
        $assignmentId = $this->createPublishedAssignment($scenario);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $pdfFile = UploadedFile::fake()->create('algorithms-solution.pdf', 120, 'application/pdf');
        $submitResponse = $this->actingAs($studentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'See my attached pseudocode explanation.',
                'attachment' => $pdfFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.answer', 'See my attached pseudocode explanation.')
            ->assertJsonPath('data.attachment.original_name', 'algorithms-solution.pdf')
            ->assertJsonMissingPath('data.attachment.storage_path')
            ->assertJsonMissingPath('data.attachment.url')
            ->assertJsonMissingPath('data.attachment.public_url');

        $submissionId = (int) $submitResponse->json('data.id');
        $submission = AssignmentSubmission::query()->findOrFail($submissionId);
        $firstPath = (string) $submission->attachment_storage_path;

        $this->assertNotSame('', $firstPath);
        Storage::disk('local')->assertExists($firstPath);
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Assigned teacher can view submission metadata and privately download the attachment
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.attachment.original_name', 'algorithms-solution.pdf');

        $teacherDownload = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment");
        $teacherDownload->assertOk();
        $teacherDownload->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('algorithms-solution.pdf', (string) $teacherDownload->headers->get('content-disposition'));

        // Authorized school staff (Director in the same school) can privately download the attachment
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $this->actingAs($director, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertOk();

        // Submitting student can privately download their own attachment
        $this->actingAs($studentUser, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertOk();

        // File-only resubmission before deadline succeeds and replaces the old private file cleanly
        $replacementFile = UploadedFile::fake()->create('revised-notes.txt', 24, 'text/plain');
        $this->actingAs($studentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'attachment' => $replacementFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.answer', null)
            ->assertJsonPath('data.attachment.original_name', 'revised-notes.txt');

        $submission->refresh();
        $secondPath = (string) $submission->attachment_storage_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);
    }

    public function test_student_submission_rejects_invalid_files_oversized_files_and_empty_submissions(): void
    {
        Storage::fake('local');

        $scenario = $this->createAttendanceScenario();
        $assignmentId = $this->createPublishedAssignment($scenario);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        // Disallowed file type
        $invalidFile = UploadedFile::fake()->create('malicious.php', 10, 'application/x-httpd-php');
        $this->actingAs($studentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Attempting disallowed upload.',
                'attachment' => $invalidFile,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment']);

        // Oversized file (> 10 MB)
        $oversizedFile = UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf');
        $this->actingAs($studentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'attachment' => $oversizedFile,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment']);

        // Empty submission (neither text nor file)
        $this->actingAs($studentUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions", [
                'answer' => '   ',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['answer']);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_unauthorized_users_and_other_students_cannot_submit_or_download_submission_attachments(): void
    {
        Storage::fake('local');

        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $assignmentId = $this->createPublishedAssignment($scenario);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $otherStudentUser = User::factory()->create();
        $this->assignRole($otherStudentUser, 'student', 'Student');
        $otherSchool['student']->forceFill(['user_id' => $otherStudentUser->id])->save();

        // Unenrolled student cannot upload a file to this assignment, and no file is stored
        $unauthorizedUpload = UploadedFile::fake()->create('sneaky.pdf', 20, 'application/pdf');
        $this->actingAs($otherStudentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'attachment' => $unauthorizedUpload,
            ], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Enrolled student uploads a valid file
        $validFile = UploadedFile::fake()->create('student-work.pdf', 50, 'application/pdf');
        $submissionId = (int) $this->actingAs($studentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'My work',
                'attachment' => $validFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        // Another student cannot download this submission's file
        $this->actingAs($otherStudentUser, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertForbidden();

        // Unrelated teacher from another school cannot download
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertForbidden();

        // Director from another school cannot download
        $otherDirector = User::factory()->create();
        $this->assignRole($otherDirector, 'director', 'Director');
        $otherDirector->schools()->attach($otherSchool['school'], ['position' => 'Director', 'status' => 'active']);
        $this->actingAs($otherDirector, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertForbidden();

        // Record officer in the same school cannot download
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $this->actingAs($recordOfficer, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertForbidden();

        // Unauthenticated request is rejected
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertUnauthorized();
    }

    /** @param array<string, mixed> $scenario */
    private function createPublishedAssignment(array $scenario): int
    {
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $draft = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'title' => 'Algorithms homework',
            'instructions' => 'Submit your pseudocode or attach a document.',
            'due_at' => now()->addDay()->toIso8601String(),
            'maximum_score' => 20,
        ])->assertCreated();

        $assignmentId = (int) $draft->json('data.id');
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/publish")
            ->assertOk();

        return $assignmentId;
    }
}
