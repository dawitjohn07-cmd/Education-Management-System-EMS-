<?php

namespace Tests\Feature\Students;

use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentIdCard;
use App\Models\StudentParent;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class StudentRecordsTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
        Storage::fake('local');
    }

    public function test_record_officer_uploads_private_document_and_director_reviews_it(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $uploaded = $this->actingAs($officer, 'sanctum')
            ->withHeader('Accept', 'application/json')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'birth_certificate',
                'file' => UploadedFile::fake()->create('birth-certificate.pdf', 128, 'application/pdf'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.storage_path');

        $document = StudentDocument::query()->whereKey($uploaded->json('data.id'))->firstOrFail();
        Storage::disk('local')->assertExists($document->storage_path);
        $this->actingAs($officer, 'sanctum')->get('/api/student-documents/'.$document->id.'/download')->assertOk();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->get('/api/student-documents/'.$document->id.'/download')->assertOk();

        $unrelatedUser = User::factory()->create();
        $this->assignRole($unrelatedUser, 'student', 'Student');
        Student::factory()->for($scenario['school'])->create(['user_id' => $unrelatedUser->id]);
        $this->actingAs($unrelatedUser, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertNotFound();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($director, 'sanctum')->postJson('/api/student-documents/'.$document->id.'/review', [
            'decision' => 'verified',
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        $this->assertDatabaseHas('student_documents', [
            'id' => $document->id,
            'reviewed_by' => $director->id,
            'status' => 'verified',
        ]);
    }

    public function test_school_staff_cannot_read_or_issue_records_for_another_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($otherSchool['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $documentCount = StudentDocument::query()->count();
        $cardCount = StudentIdCard::query()->count();

        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertNotFound();
        $this->postJson('/api/students/'.$scenario['student']->id.'/id-card', [
            'issued_on' => today()->toDateString(),
            'expires_on' => today()->addYear()->toDateString(),
        ])->assertNotFound();

        $this->assertSame($documentCount, StudentDocument::query()->count());
        $this->assertSame($cardCount, StudentIdCard::query()->count());
    }

    public function test_id_card_issuance_revokes_the_previous_card_and_student_can_view_current_card(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $payload = ['issued_on' => today()->toDateString(), 'expires_on' => today()->addYear()->toDateString()];

        $firstCard = $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/'.$scenario['student']->id.'/id-card', $payload)
            ->assertCreated()->assertJsonPath('data.status', 'active')
            ->json('data.id');
        $secondCard = $this->postJson('/api/students/'.$scenario['student']->id.'/id-card', $payload)
            ->assertCreated()->assertJsonPath('data.status', 'active')
            ->json('data.id');

        $this->assertDatabaseHas('student_id_cards', ['id' => $firstCard, 'status' => 'revoked']);
        $this->assertDatabaseHas('student_id_cards', ['id' => $secondCard, 'status' => 'active']);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/id-card')
            ->assertOk()->assertJsonPath('data.id', $secondCard);
    }

    public function test_record_officer_bulk_id_card_list_contains_only_current_school_active_cards(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $currentCard = StudentIdCard::factory()->for($scenario['student'])->for($scenario['school'])->create();
        $expiredCard = StudentIdCard::factory()->for($scenario['student'])->for($scenario['school'])->create([
            'card_number' => 'EMS-EXPIRED000001',
            'expires_on' => today()->subDay()->toDateString(),
        ]);
        $foreignCard = StudentIdCard::factory()->for($otherSchool['student'])->for($otherSchool['school'])->create();

        $response = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $cardIds = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$currentCard->id], $cardIds);
        $this->assertSame($scenario['student']->registration_number, $response->json('data.0.student.registration_number'));
        $this->assertNotContains($expiredCard->id, $cardIds);
        $this->assertNotContains($foreignCard->id, $cardIds);
        $this->actingAs($officer, 'sanctum')->getJson('/api/schools/'.$otherSchool['school']->id.'/id-cards/bulk')->assertNotFound();
    }

    public function test_record_officer_bulk_issues_selected_school_cards_and_revokes_replacements(): void
    {
        $scenario = $this->createAttendanceScenario();
        $secondStudent = Student::factory()->for($scenario['school'])->create();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $previousCard = StudentIdCard::factory()->for($scenario['student'])->for($scenario['school'])->create();

        $response = $this->actingAs($officer, 'sanctum')
            ->postJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk', [
                'student_ids' => [$scenario['student']->id, $secondStudent->id],
                'issued_on' => today()->toDateString(),
                'expires_on' => today()->addYear()->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.issued_by.id', $officer->id);

        $this->assertDatabaseHas('student_id_cards', ['id' => $previousCard->id, 'status' => 'revoked']);
        $issuedCards = StudentIdCard::query()
            ->whereIn('student_id', [$scenario['student']->id, $secondStudent->id])
            ->where('status', 'active')
            ->get();
        $this->assertCount(2, $issuedCards);
        $this->assertCount(2, collect($response->json('data'))->pluck('card_number')->unique());
        $this->assertSame(2, $issuedCards->where('issued_by', $officer->id)->count());
    }

    public function test_bulk_id_card_issuance_rejects_a_cross_school_selection_without_partial_changes(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $cardCount = StudentIdCard::query()->count();

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk', [
                'student_ids' => [$scenario['student']->id, $otherSchool['student']->id],
                'issued_on' => today()->toDateString(),
            ])
            ->assertNotFound();

        $this->assertSame($cardCount, StudentIdCard::query()->count());
        $this->assertDatabaseMissing('student_id_cards', ['student_id' => $scenario['student']->id]);
    }

    public function test_director_cannot_use_record_officer_bulk_id_card_issuance(): void
    {
        $scenario = $this->createAttendanceScenario();
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($director, 'sanctum')
            ->postJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk', [
                'student_ids' => [$scenario['student']->id],
                'issued_on' => today()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_bulk_id_card_issuance_rejects_expiry_on_or_before_issue_date(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $cardCount = StudentIdCard::query()->count();

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk', [
                'student_ids' => [$scenario['student']->id],
                'issued_on' => today()->toDateString(),
                'expires_on' => today()->toDateString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expires_on');

        $this->assertSame($cardCount, StudentIdCard::query()->count());
    }

    public function test_student_can_upload_and_replace_private_id_card_photo_visible_only_to_authorized_card_viewers(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Linked',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($scenario['student']->id, ['relationship' => 'mother', 'is_primary_contact' => true]);

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        StudentIdCard::factory()->for($scenario['student'])->for($scenario['school'])->create([
            'issued_by' => $officer->id,
            'status' => 'active',
        ]);

        // Upload initial JPG photo as owning student
        $this->actingAs($studentUser, 'sanctum')
            ->withHeader('Accept', 'application/json')
            ->post('/api/students/'.$scenario['student']->id.'/photo', [
                'photo' => $this->fakeJpegFile('portrait.jpg'),
            ])
            ->assertOk()
            ->assertJsonPath('data.has_photo', true)
            ->assertJsonMissingPath('data.photo_storage_path');

        $firstPath = (string) $scenario['student']->fresh()->photo_storage_path;
        $this->assertNotSame('', $firstPath);
        Storage::disk('local')->assertExists($firstPath);

        // Replace with PNG photo and verify previous file is cleaned up
        $this->actingAs($studentUser, 'sanctum')
            ->withHeader('Accept', 'application/json')
            ->post('/api/students/'.$scenario['student']->id.'/photo', [
                'photo' => $this->fakePngFile('portrait-new.png'),
            ])
            ->assertOk()
            ->assertJsonPath('data.has_photo', true);

        $secondPath = (string) $scenario['student']->fresh()->photo_storage_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        // ID card payload exposes has_photo flag without leaking raw storage path
        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/id-card')
            ->assertOk()
            ->assertJsonPath('data.student.has_photo', true)
            ->assertJsonMissingPath('data.student.photo_storage_path');

        // Authorized ID card viewers (owning student, linked parent, school record officer, school director) can stream photo
        foreach ([$studentUser, $parentUser, $officer, $director] as $viewer) {
            $this->actingAs($viewer, 'sanctum')
                ->get('/api/students/'.$scenario['student']->id.'/photo')
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        // Unauthorized viewers are denied
        $otherStudentUser = User::factory()->create();
        $this->assignRole($otherStudentUser, 'student', 'Student');
        Student::factory()->for($scenario['school'])->create(['user_id' => $otherStudentUser->id]);

        $otherParentUser = User::factory()->create();
        $this->assignRole($otherParentUser, 'parent', 'Parent');
        StudentParent::query()->create(['user_id' => $otherParentUser->id, 'first_name' => 'Unlinked', 'last_name' => 'Parent']);

        $foreignOfficer = User::factory()->create();
        $this->assignRole($foreignOfficer, 'record_officer', 'Record Officer');
        $foreignOfficer->schools()->attach($otherSchool['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $foreignDirector = User::factory()->create();
        $this->assignRole($foreignDirector, 'director', 'Director');
        $foreignDirector->schools()->attach($otherSchool['school'], ['position' => 'Director', 'status' => 'active']);

        foreach ([$otherStudentUser, $otherParentUser, $foreignOfficer, $foreignDirector, $scenario['teacher_user']] as $deniedViewer) {
            $this->actingAs($deniedViewer, 'sanctum')
                ->get('/api/students/'.$scenario['student']->id.'/photo')
                ->assertNotFound();
        }

        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');
        $this->actingAs($systemAdmin, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/photo')
            ->assertForbidden();
    }

    public function test_student_photo_upload_validates_file_type_size_and_enforces_student_ownership(): void
    {
        $scenario = $this->createAttendanceScenario();
        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        // Reject invalid mime/extension
        $this->actingAs($studentUser, 'sanctum')
            ->withHeader('Accept', 'application/json')
            ->post('/api/students/'.$scenario['student']->id.'/photo', [
                'photo' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        // Reject oversized image (> 5120 KB)
        $this->actingAs($studentUser, 'sanctum')
            ->withHeader('Accept', 'application/json')
            ->post('/api/students/'.$scenario['student']->id.'/photo', [
                'photo' => UploadedFile::fake()->create('huge.jpg', 5500, 'image/jpeg'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        // Non-owners (another student, linked parent, record officer, director, teacher) cannot upload a student's photo
        $otherStudentUser = User::factory()->create();
        $this->assignRole($otherStudentUser, 'student', 'Student');
        Student::factory()->for($scenario['school'])->create(['user_id' => $otherStudentUser->id]);

        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create(['user_id' => $parentUser->id, 'first_name' => 'Linked', 'last_name' => 'Parent']);
        $parent->students()->attach($scenario['student']->id, ['relationship' => 'father', 'is_primary_contact' => true]);

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        foreach ([$otherStudentUser, $parentUser, $officer, $scenario['teacher_user']] as $nonOwner) {
            $this->actingAs($nonOwner, 'sanctum')
                ->withHeader('Accept', 'application/json')
                ->post('/api/students/'.$scenario['student']->id.'/photo', [
                    'photo' => $this->fakeJpegFile('portrait.jpg'),
                ])
                ->assertNotFound();
        }

        $this->assertNull($scenario['student']->fresh()->photo_storage_path);
    }

    public function test_student_can_upload_eligible_record_categories_and_cannot_duplicate_pending_or_verified_documents(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create(['user_id' => $parentUser->id, 'first_name' => 'Linked', 'last_name' => 'Parent']);
        $parent->students()->attach($scenario['student']->id, ['relationship' => 'mother', 'is_primary_contact' => true]);

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        // 1. Eligible categories start with the 3 known student record categories (never file formats)
        $initialDocs = $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertOk()
            ->assertJsonPath('can_upload', true)
            ->assertJsonCount(3, 'eligible_categories');
        $this->assertSame(
            ['birth_certificate', 'medical_record', 'previous_transcript'],
            collect($initialDocs->json('eligible_categories'))->pluck('code')->all(),
        );

        // 2. Reject invalid categories (e.g. file format names or staff-only categories) & invalid/oversized files
        $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'pdf',
            'file' => UploadedFile::fake()->create('birth.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('document_type');

        $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'identity_document',
            'file' => UploadedFile::fake()->create('id.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('document_type');

        $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'birth_certificate',
            'file' => UploadedFile::fake()->create('form.docx', 120, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'birth_certificate',
            'file' => UploadedFile::fake()->create('too-large.pdf', 10241, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');

        // 3. Valid upload ignores forged status/review_note/school_id, stores privately, and removes category from choices
        $uploaded = $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'birth_certificate',
            'status' => 'verified',
            'review_note' => 'Self approved',
            'school_id' => $otherSchool['school']->id,
            'file' => UploadedFile::fake()->create('birth-certificate.pdf', 256, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.review_note', null)
            ->assertJsonPath('data.category_label', 'Birth Certificate')
            ->assertJsonMissingPath('data.storage_path');

        $document = StudentDocument::query()->whereKey($uploaded->json('data.id'))->firstOrFail();
        $this->assertSame($scenario['school']->id, (int) $document->school_id);
        Storage::disk('local')->assertExists($document->storage_path);

        // Duplicate while pending is rejected and excluded from eligible_categories
        $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'birth_certificate',
            'file' => UploadedFile::fake()->create('birth-certificate-2.pdf', 256, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('document_type');

        $afterPending = $this->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertOk();
        $this->assertSame(
            ['medical_record', 'previous_transcript'],
            collect($afterPending->json('eligible_categories'))->pluck('code')->all(),
        );

        // Director verifies -> category stays ineligible & duplicate remains blocked
        $this->actingAs($director, 'sanctum')
            ->postJson('/api/student-documents/'.$document->id.'/review', ['decision' => 'verified'])
            ->assertOk();

        $this->actingAs($studentUser, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'birth_certificate',
                'file' => UploadedFile::fake()->create('birth-certificate-3.pdf', 256, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('document_type');

        // Authorized viewers can download privately
        foreach ([$studentUser, $parentUser, $officer, $director] as $viewer) {
            $this->actingAs($viewer, 'sanctum')
                ->get('/api/student-documents/'.$document->id.'/download')
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_rejected_document_category_becomes_eligible_again_while_preserving_history_and_enforcing_boundaries(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $otherStudentUser = User::factory()->create();
        $this->assignRole($otherStudentUser, 'student', 'Student');
        $otherStudent = Student::factory()->for($otherSchool['school'])->create(['user_id' => $otherStudentUser->id]);

        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create(['user_id' => $parentUser->id, 'first_name' => 'Linked', 'last_name' => 'Parent']);
        $parent->students()->attach($scenario['student']->id, ['relationship' => 'father', 'is_primary_contact' => true]);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $foreignOfficer = User::factory()->create();
        $this->assignRole($foreignOfficer, 'record_officer', 'Record Officer');
        $foreignOfficer->schools()->attach($otherSchool['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $firstUpload = $this->actingAs($studentUser, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'medical_record',
                'file' => UploadedFile::fake()->create('medical-old.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $firstDocId = (int) $firstUpload->json('data.id');

        // Student cannot review own document
        $this->postJson("/api/student-documents/{$firstDocId}/review", ['decision' => 'verified'])->assertForbidden();

        // Director rejects with reason
        $this->actingAs($director, 'sanctum')
            ->postJson("/api/student-documents/{$firstDocId}/review", [
                'decision' => 'rejected',
                'review_note' => 'Clinic stamp is missing.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        // Rejected category becomes eligible again and corrected upload succeeds while preserving rejected record + note
        $listAfterReject = $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertOk();
        $this->assertContains('medical_record', collect($listAfterReject->json('eligible_categories'))->pluck('code')->all());

        $this->post('/api/students/'.$scenario['student']->id.'/documents', [
            'document_type' => 'medical_record',
            'file' => UploadedFile::fake()->create('medical-signed.pdf', 140, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending');

        $history = $this->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->assertContains('Clinic stamp is missing.', collect($history->json('data'))->pluck('review_note')->all());

        // Cross-student, unauthorized roles, inactive student, and cross-school denial
        $this->actingAs($otherStudentUser, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'previous_transcript',
                'file' => UploadedFile::fake()->create('transcript.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertNotFound();
        $this->get('/api/student-documents/'.$firstDocId.'/download')->assertNotFound();

        $this->actingAs($parentUser, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'previous_transcript',
                'file' => UploadedFile::fake()->create('transcript.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertForbidden();

        $this->actingAs($foreignOfficer, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'previous_transcript',
                'file' => UploadedFile::fake()->create('transcript.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertNotFound();
        $this->get('/api/student-documents/'.$firstDocId.'/download')->assertNotFound();

        $scenario['student']->forceFill(['status' => 'inactive'])->save();
        $this->actingAs($studentUser, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'previous_transcript',
                'file' => UploadedFile::fake()->create('transcript.pdf', 120, 'application/pdf'),
            ], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertNotNull($otherStudent);
    }

    private function fakeJpegFile(string $name): UploadedFile
    {
        $bytes = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            true,
        );

        return UploadedFile::fake()->createWithContent($name, $bytes !== false ? $bytes : '');
    }

    private function fakePngFile(string $name): UploadedFile
    {
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            true,
        );

        return UploadedFile::fake()->createWithContent($name, $bytes !== false ? $bytes : '');
    }
}
