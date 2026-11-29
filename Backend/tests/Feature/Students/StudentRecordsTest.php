<?php

namespace Tests\Feature\Students;

use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentIdCard;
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
}
