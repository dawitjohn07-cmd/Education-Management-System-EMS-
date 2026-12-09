<?php

namespace Tests\Feature\Assignments;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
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

    public function test_teacher_can_attach_replace_and_publish_private_assignment_files_only_for_assigned_classes(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        // Disallowed file type is rejected with 422 and never stored
        $badFile = UploadedFile::fake()->create('exploit.php', 12, 'application/x-httpd-php');
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $scenario['academic_year']->id,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'title' => 'Bad attachment',
                'instructions' => 'Should fail validation.',
                'due_at' => now()->addDay()->toIso8601String(),
                'attachment' => $badFile,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment']);

        // Oversized file (> 10 MB) is rejected
        $hugeFile = UploadedFile::fake()->create('huge-worksheet.pdf', 11000, 'application/pdf');
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $scenario['academic_year']->id,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'title' => 'Huge attachment',
                'instructions' => 'Should fail size validation.',
                'due_at' => now()->addDay()->toIso8601String(),
                'attachment' => $hugeFile,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attachment']);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Another school's teacher cannot create an assignment for this class/subject
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $scenario['academic_year']->id,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'title' => 'Hijacked class',
                'instructions' => 'Should be denied.',
                'due_at' => now()->addDay()->toIso8601String(),
                'attachment' => UploadedFile::fake()->create('worksheet.pdf', 30, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Assigned teacher creates a draft with a private PDF attachment (client-supplied school/status ignored)
        $firstPdf = UploadedFile::fake()->create('chapter-4-worksheet.pdf', 80, 'application/pdf');
        $draftResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $scenario['academic_year']->id,
                'term_id' => null,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'school_id' => $otherSchool['school']->id,
                'status' => 'published',
                'title' => 'Chapter 4 Worksheet',
                'instructions' => 'Read the attached worksheet and complete questions 1-5.',
                'due_at' => now()->addDays(2)->toIso8601String(),
                'maximum_score' => 25,
                'attachment' => $firstPdf,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.school_id', $scenario['school']->id)
            ->assertJsonPath('data.attachment.original_name', 'chapter-4-worksheet.pdf')
            ->assertJsonMissingPath('data.attachment.storage_path')
            ->assertJsonMissingPath('data.attachment.url')
            ->assertJsonMissingPath('data.attachment.public_url');

        $assignmentId = (int) $draftResponse->json('data.id');
        $assignment = Assignment::query()->findOrFail($assignmentId);
        $firstPath = (string) $assignment->attachment_storage_path;
        Storage::disk('local')->assertExists($firstPath);
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Draft is hidden from enrolled student and cannot be downloaded until published
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/assignments')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($studentUser, 'sanctum')->get("/api/assignments/{$assignmentId}/attachment")->assertForbidden();
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')->get("/api/assignments/{$assignmentId}/attachment")->assertForbidden();

        // Owning teacher can download draft attachment
        $teacherDownload = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/attachment");
        $teacherDownload->assertOk();
        $teacherDownload->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('chapter-4-worksheet.pdf', (string) $teacherDownload->headers->get('content-disposition'));

        // Owning teacher replaces draft attachment cleanly via multipart PUT override
        $revisedPdf = UploadedFile::fake()->create('chapter-4-revised.pdf', 95, 'application/pdf');
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->post("/api/assignments/{$assignmentId}", [
                '_method' => 'PUT',
                'academic_year_id' => $scenario['academic_year']->id,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'title' => 'Chapter 4 Worksheet (Revised)',
                'instructions' => 'Use the revised worksheet attached.',
                'due_at' => now()->addDays(2)->toIso8601String(),
                'maximum_score' => 25,
                'attachment' => $revisedPdf,
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.attachment.original_name', 'chapter-4-revised.pdf');

        $assignment->refresh();
        $secondPath = (string) $assignment->attachment_storage_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        // Publish assignment -> enrolled student can now see and download it, and submit work
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assignmentId)
            ->assertJsonPath('data.0.attachment.original_name', 'chapter-4-revised.pdf');

        $studentDownload = $this->actingAs($studentUser, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/attachment");
        $studentDownload->assertOk();
        $studentDownload->assertHeader('X-Content-Type-Options', 'nosniff');

        // Deleting a separate draft removes its stored private file cleanly
        $disposableDraftId = (int) $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $scenario['academic_year']->id,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'title' => 'Disposable draft',
                'instructions' => 'Will be deleted.',
                'due_at' => now()->addDays(3)->toIso8601String(),
                'attachment' => UploadedFile::fake()->create('temp-notes.txt', 10, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
        $disposablePath = (string) Assignment::query()->findOrFail($disposableDraftId)->attachment_storage_path;
        Storage::disk('local')->assertExists($disposablePath);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->deleteJson("/api/assignments/{$disposableDraftId}")
            ->assertOk();
        Storage::disk('local')->assertMissing($disposablePath);
    }

    public function test_parent_has_read_only_linked_child_scoped_access_and_cross_school_access_is_denied(): void
    {
        Storage::fake('local');

        $schoolOne = $this->createAttendanceScenario();
        $schoolTwo = $this->createAttendanceScenario();

        // Link Parent 1 to Student 1 (School 1) and Parent 2 to Student 2 (School 2)
        $parentOneUser = User::factory()->create();
        $this->assignRole($parentOneUser, 'parent', 'Parent');
        $parentOne = StudentParent::query()->create([
            'user_id' => $parentOneUser->id,
            'first_name' => 'Almaz',
            'last_name' => 'Bekele',
            'phone' => '0911000001',
        ]);
        $parentOne->students()->attach($schoolOne['student']->id, ['relationship' => 'mother']);

        $parentTwoUser = User::factory()->create();
        $this->assignRole($parentTwoUser, 'parent', 'Parent');
        $parentTwo = StudentParent::query()->create([
            'user_id' => $parentTwoUser->id,
            'first_name' => 'Kebede',
            'last_name' => 'Tadesse',
            'phone' => '0911000002',
        ]);
        $parentTwo->students()->attach($schoolTwo['student']->id, ['relationship' => 'father']);

        $studentOneUser = User::factory()->create();
        $this->assignRole($studentOneUser, 'student', 'Student');
        $schoolOne['student']->forceFill(['user_id' => $studentOneUser->id])->save();

        // School 1: one draft (with file) + one published (with file)
        $csOne = ClassSubject::query()->where('section_id', $schoolOne['section']->id)->firstOrFail();
        $taOne = $schoolOne['teacher']->assignments()->where('class_subject_id', $csOne->id)->firstOrFail();

        $draftOneId = (int) $this->actingAs($schoolOne['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $schoolOne['academic_year']->id,
                'class_subject_id' => $csOne->id,
                'teacher_assignment_id' => $taOne->id,
                'title' => 'School 1 Unpublished Draft',
                'instructions' => 'Draft instructions.',
                'due_at' => now()->addDays(2)->toIso8601String(),
                'attachment' => UploadedFile::fake()->create('draft-secret.pdf', 30, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $publishedOneId = (int) $this->actingAs($schoolOne['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $schoolOne['academic_year']->id,
                'class_subject_id' => $csOne->id,
                'teacher_assignment_id' => $taOne->id,
                'title' => 'School 1 Published Lab',
                'instructions' => 'Complete the lab guide.',
                'due_at' => now()->addDays(2)->toIso8601String(),
                'maximum_score' => 20,
                'attachment' => UploadedFile::fake()->create('lab-guide.pdf', 40, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
        $this->actingAs($schoolOne['teacher_user'], 'sanctum')->postJson("/api/assignments/{$publishedOneId}/publish")->assertOk();

        // School 2: one published (with file)
        $csTwo = ClassSubject::query()->where('section_id', $schoolTwo['section']->id)->firstOrFail();
        $taTwo = $schoolTwo['teacher']->assignments()->where('class_subject_id', $csTwo->id)->firstOrFail();

        $publishedTwoId = (int) $this->actingAs($schoolTwo['teacher_user'], 'sanctum')
            ->post('/api/assignments', [
                'academic_year_id' => $schoolTwo['academic_year']->id,
                'class_subject_id' => $csTwo->id,
                'teacher_assignment_id' => $taTwo->id,
                'title' => 'School 2 Published Essay',
                'instructions' => 'Write an essay.',
                'due_at' => now()->addDays(2)->toIso8601String(),
                'attachment' => UploadedFile::fake()->create('school2-essay.pdf', 35, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');
        $this->actingAs($schoolTwo['teacher_user'], 'sanctum')->postJson("/api/assignments/{$publishedTwoId}/publish")->assertOk();

        // Student 1 submits a file to School 1 published assignment
        $submissionOneId = (int) $this->actingAs($studentOneUser, 'sanctum')
            ->post("/api/assignments/{$publishedOneId}/submissions", [
                'answer' => 'Completed lab guide.',
                'attachment' => UploadedFile::fake()->create('student1-lab.pdf', 25, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        // Parent 1 sees ONLY School 1 published assignment, with linked_children metadata
        $parentOneList = $this->actingAs($parentOneUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publishedOneId)
            ->assertJsonPath('data.0.attachment.original_name', 'lab-guide.pdf')
            ->assertJsonPath('data.0.linked_children.0.id', $schoolOne['student']->id)
            ->assertJsonPath('data.0.linked_children.0.registration_number', $schoolOne['student']->registration_number);
        $this->assertNotEmpty($parentOneList->json('data.0.linked_children.0.name'));

        // Parent 1 passing another school_id or section_id cannot bypass scoping
        $this->actingAs($parentOneUser, 'sanctum')
            ->getJson('/api/assignments?school_id='.$schoolTwo['school']->id.'&section_id='.$schoolTwo['section']->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Parent 1 passing an unlinked student_id is denied (403)
        $this->actingAs($parentOneUser, 'sanctum')
            ->getJson('/api/assignments?student_id='.$schoolTwo['student']->id)
            ->assertForbidden();

        // Parent 1 can download linked child's published assignment file and linked child's submission file
        $this->actingAs($parentOneUser, 'sanctum')->get("/api/assignments/{$publishedOneId}/attachment")->assertOk();
        $this->actingAs($parentOneUser, 'sanctum')->get("/api/assignments/{$publishedOneId}/submissions/{$submissionOneId}/attachment")->assertOk();

        // Parent 1 cannot download draft file or cross-school published file
        $this->actingAs($parentOneUser, 'sanctum')->get("/api/assignments/{$draftOneId}/attachment")->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->get("/api/assignments/{$publishedTwoId}/attachment")->assertForbidden();

        // Parent 2 (unlinked, cross-school) cannot download School 1 assignment or Student 1 submission
        $this->actingAs($parentTwoUser, 'sanctum')->get("/api/assignments/{$publishedOneId}/attachment")->assertForbidden();
        $this->actingAs($parentTwoUser, 'sanctum')->get("/api/assignments/{$publishedOneId}/submissions/{$submissionOneId}/attachment")->assertForbidden();

        // Student 1 cannot download cross-school published assignment file
        $this->actingAs($studentOneUser, 'sanctum')->get("/api/assignments/{$publishedTwoId}/attachment")->assertForbidden();

        // Parent 1 is strictly read-only: denied create, edit, publish, delete, submit, view all submissions, grade
        $mutationPayload = [
            'academic_year_id' => $schoolOne['academic_year']->id,
            'class_subject_id' => $csOne->id,
            'teacher_assignment_id' => $taOne->id,
            'title' => 'Parent unauthorized write',
            'instructions' => 'Must be forbidden.',
            'due_at' => now()->addDay()->toIso8601String(),
        ];
        $this->actingAs($parentOneUser, 'sanctum')->postJson('/api/assignments', $mutationPayload)->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->putJson("/api/assignments/{$draftOneId}", $mutationPayload)->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->postJson("/api/assignments/{$draftOneId}/publish")->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->deleteJson("/api/assignments/{$draftOneId}")->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->postJson("/api/assignments/{$publishedOneId}/submissions", ['answer' => 'Parent submit'])->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->getJson("/api/assignments/{$publishedOneId}/submissions")->assertForbidden();
        $this->actingAs($parentOneUser, 'sanctum')->postJson("/api/assignments/{$publishedOneId}/submissions/{$submissionOneId}/grade", ['score' => 20])->assertForbidden();
    }

    public function test_teacher_receives_reviews_grades_and_student_views_only_own_grade_while_unrelated_users_are_denied(): void
    {
        Storage::fake('local');

        $scenario = $this->createAttendanceScenario();
        $otherTeacherScenario = $this->createAttendanceScenario();
        $assignmentId = $this->createPublishedAssignment($scenario);

        // Two students actively enrolled in the SAME assigned section
        $studentAUser = User::factory()->create();
        $this->assignRole($studentAUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentAUser->id])->save();

        $studentB = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Second',
            'last_name' => 'Learner',
        ]);
        StudentEnrollment::factory()
            ->for($studentB)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);
        $studentBUser = User::factory()->create();
        $this->assignRole($studentBUser, 'student', 'Student');
        $studentB->forceFill(['user_id' => $studentBUser->id])->save();

        // Student A submits answer + file
        $subAId = (int) $this->actingAs($studentAUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Student A algorithm explanation',
                'attachment' => UploadedFile::fake()->create('student-a.pdf', 30, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        // Student B submits text only
        $subBId = (int) $this->actingAs($studentBUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Student B alternative answer',
            ])
            ->assertCreated()
            ->json('data.id');

        // Assigned teacher sees BOTH submissions in list & /submissions endpoint, and can download Student A's file
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assignmentId)
            ->assertJsonCount(2, 'data.0.submissions');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['answer' => 'Student A algorithm explanation'])
            ->assertJsonFragment(['answer' => 'Student B alternative answer']);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$subAId}/attachment")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Unrelated teacher cannot view submissions, download files, or grade
        $this->actingAs($otherTeacherScenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertNotFound();
        $this->actingAs($otherTeacherScenario['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$subAId}/attachment")
            ->assertForbidden();
        $this->actingAs($otherTeacherScenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$subAId}/grade", [
                'score' => 15,
                'feedback' => 'Unauthorized',
            ])
            ->assertNotFound();

        // Grading rejects empty payload, negative score, and score above maximum (20)
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$subAId}/grade", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['score']);
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$subAId}/grade", ['score' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['score']);
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$subAId}/grade", ['score' => 25])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['score']);

        // Assigned teacher grades Student A's submission only
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$subAId}/grade", [
                'score' => 18.5,
                'feedback' => 'Clear proof and clean diagram.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'graded')
            ->assertJsonPath('data.score', '18.50')
            ->assertJsonPath('data.feedback', 'Clear proof and clean diagram.');

        // Student A sees ONLY their own graded submission; Student B sees ONLY their own ungraded submission
        $studentAResponse = $this->actingAs($studentAUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonCount(1, 'data.0.submissions')
            ->assertJsonPath('data.0.submissions.0.id', $subAId)
            ->assertJsonPath('data.0.submissions.0.score', '18.50')
            ->assertJsonPath('data.0.submissions.0.feedback', 'Clear proof and clean diagram.');
        $this->assertStringNotContainsString('Student B alternative answer', $studentAResponse->getContent());

        $studentBResponse = $this->actingAs($studentBUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonCount(1, 'data.0.submissions')
            ->assertJsonPath('data.0.submissions.0.id', $subBId)
            ->assertJsonPath('data.0.submissions.0.score', null)
            ->assertJsonPath('data.0.submissions.0.feedback', null);
        $this->assertStringNotContainsString('Clear proof and clean diagram.', $studentBResponse->getContent());

        // Students cannot access teacher submissions endpoint or grade submissions
        $this->actingAs($studentAUser, 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertForbidden();
        $this->actingAs($studentBUser, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$subAId}/attachment")
            ->assertForbidden();
        $this->actingAs($studentAUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$subAId}/grade", ['score' => 20])
            ->assertForbidden();
    }

    public function test_submissions_list_calculates_late_status_across_grading_supports_protected_inline_open_and_excludes_out_of_scope_enrollments(): void
    {
        Storage::fake('local');

        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $dueAt = now()->addHours(2)->startOfSecond();

        $draft = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'title' => 'Lab Report 3',
            'instructions' => 'Submit your lab report before the deadline.',
            'due_at' => $dueAt->toIso8601String(),
            'maximum_score' => 20,
        ])->assertCreated();
        $assignmentId = (int) $draft->json('data.id');
        $assignmentModel = Assignment::query()->findOrFail($assignmentId);
        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson("/api/assignments/{$assignmentId}/publish")->assertOk();

        // Enrolled Student A submits on time (with PDF attachment)
        $studentAUser = User::factory()->create();
        $this->assignRole($studentAUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentAUser->id])->save();

        $onTimeSubmission = $this->actingAs($studentAUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Completed on time.',
                'attachment' => UploadedFile::fake()->create('on-time-report.pdf', 30, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.is_late', false);
        $onTimeId = (int) $onTimeSubmission->json('data.id');

        // Enrolled Student B submits after the deadline (text only)
        $studentB = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Late',
            'last_name' => 'Learner',
        ]);
        StudentEnrollment::factory()
            ->for($studentB)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);
        $studentBUser = User::factory()->create();
        $this->assignRole($studentBUser, 'student', 'Student');
        $studentB->forceFill(['user_id' => $studentBUser->id])->save();

        // Enrolled Student C is in the section but never submits -> must not appear in list
        $nonSubmittingStudent = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Quiet',
            'last_name' => 'Observer',
        ]);
        StudentEnrollment::factory()
            ->for($nonSubmittingStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);

        // Out-of-section submission in same school (tampered/stale enrollment) must stay hidden & blocked
        $otherSection = Section::factory()->for($scenario['section']->schoolClass, 'schoolClass')->create(['name' => 'Alt-B']);
        $otherSectionStudent = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Wrong',
            'last_name' => 'Section',
        ]);
        $otherEnrollment = StudentEnrollment::factory()
            ->for($otherSectionStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($otherSection)
            ->create(['status' => 'active']);
        $outOfScopePath = 'assignment-submissions/'.$scenario['school']->id.'/'.$assignmentId.'/'.$otherEnrollment->id.'/out-of-scope.pdf';
        Storage::disk('local')->put($outOfScopePath, 'out-of-scope');
        $outOfScopeSubmission = AssignmentSubmission::query()->create([
            'assignment_id' => $assignmentModel->id,
            'student_enrollment_id' => $otherEnrollment->id,
            'answer' => 'Wrong section answer',
            'attachment_original_name' => 'out-of-scope.pdf',
            'attachment_storage_path' => $outOfScopePath,
            'attachment_mime_type' => 'application/pdf',
            'attachment_size_bytes' => 12,
            'status' => 'submitted',
            'submitted_at' => $dueAt->copy()->subMinutes(10),
        ]);

        // Travel past deadline for Student B submission
        $this->travelTo($dueAt->copy()->addMinutes(20));
        try {
            $lateSubmission = $this->actingAs($studentBUser, 'sanctum')
                ->postJson("/api/assignments/{$assignmentId}/submissions", [
                    'answer' => 'Submitted twenty minutes late.',
                ])
                ->assertCreated()
                ->assertJsonPath('data.status', 'late')
                ->assertJsonPath('data.is_late', true);
            $lateId = (int) $lateSubmission->json('data.id');
        } finally {
            $this->travelBack();
        }

        // Submissions list includes ONLY real active-enrollment submissions for this section
        $listResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $rows = collect($listResponse->json('data'))->keyBy('id');
        $this->assertFalse($rows->get($onTimeId)['is_late']);
        $this->assertTrue($rows->get($lateId)['is_late']);
        $this->assertStringNotContainsString($nonSubmittingStudent->registration_number, $listResponse->getContent());
        $this->assertStringNotContainsString('Wrong Section', $listResponse->getContent());

        // Grading the late submission preserves is_late = true while updating status to graded
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$lateId}/grade", [
                'score' => 16,
                'feedback' => 'Submitted late, good reasoning.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'graded')
            ->assertJsonPath('data.is_late', true)
            ->assertJsonPath('data.score', '16.00');

        $afterGradeList = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk();
        $afterRows = collect($afterGradeList->json('data'))->keyBy('id');
        $this->assertSame('graded', $afterRows->get($lateId)['status']);
        $this->assertTrue($afterRows->get($lateId)['is_late']);
        $this->assertFalse($afterRows->get($onTimeId)['is_late']);

        // Assigned teacher can Open (inline) and Download student submission files through protected routes
        $inlineOpen = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$onTimeId}/attachment?disposition=inline");
        $inlineOpen->assertOk();
        $inlineOpen->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $inlineOpen->headers->get('content-disposition'));

        // Out-of-section submission cannot be graded or downloaded even by the assignment teacher
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$outOfScopeSubmission->id}/grade", [
                'score' => 10,
            ])
            ->assertNotFound();
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$outOfScopeSubmission->id}/attachment")
            ->assertForbidden();
    }

    public function test_same_school_other_class_teacher_and_cross_school_teacher_are_denied_submission_list_files_and_grading(): void
    {
        Storage::fake('local');

        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $assignmentId = $this->createPublishedAssignment($scenario);

        // Create a second teacher in the SAME school assigned ONLY to another section (cross-class)
        $otherSection = Section::factory()->for($scenario['section']->schoolClass, 'schoolClass')->create(['name' => 'Alt-B']);
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $otherClassSubject = ClassSubject::factory()
            ->for($otherSection)
            ->for($classSubject->subject)
            ->create();
        $sameSchoolOtherTeacherUser = User::factory()->create();
        $this->assignRole($sameSchoolOtherTeacherUser, 'teacher', 'Teacher');
        $sameSchoolOtherTeacherUser->schools()->attach($scenario['school'], [
            'position' => 'Teacher',
            'status' => 'active',
        ]);
        $sameSchoolOtherTeacher = Teacher::factory()->for($sameSchoolOtherTeacherUser, 'user')->for($scenario['school'])->create();
        TeacherAssignment::factory()->for($sameSchoolOtherTeacher)->for($otherClassSubject)->create();

        // Student submits text and PDF attachment
        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $submissionId = (int) $this->actingAs($studentUser, 'sanctum')
            ->post("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Cross-class privacy check',
                'attachment' => UploadedFile::fake()->create('private-work.pdf', 20, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        // Same-school cross-class teacher is denied viewing list, opening/downloading attachment, or grading
        $this->actingAs($sameSchoolOtherTeacherUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($sameSchoolOtherTeacherUser, 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertNotFound();
        $this->actingAs($sameSchoolOtherTeacherUser, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertForbidden();
        $this->actingAs($sameSchoolOtherTeacherUser, 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment?disposition=inline")
            ->assertForbidden();
        $this->actingAs($sameSchoolOtherTeacherUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$submissionId}/grade", [
                'score' => 15,
                'feedback' => 'Cross-class attempt',
            ])
            ->assertNotFound();

        // Cross-school teacher is likewise denied
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertNotFound();
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->get("/api/assignments/{$assignmentId}/submissions/{$submissionId}/attachment")
            ->assertForbidden();
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$submissionId}/grade", [
                'score' => 15,
                'feedback' => 'Cross-school attempt',
            ])
            ->assertNotFound();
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
