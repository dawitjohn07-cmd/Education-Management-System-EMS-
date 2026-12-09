<?php

namespace Tests\Feature\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class StudentRankingTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_can_view_section_ranking_and_students_without_marks_are_not_ranked(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=section&section_id='.$scenario['section']->id)
            ->assertOk()
            ->assertJsonPath('policy.status', 'provisional')
            ->assertJsonCount(0, 'ranked_students')
            ->assertJsonPath('unranked_students.0.reason', 'not ranked: no published marks');
    }

    public function test_ranking_requires_a_matching_scope_filter_and_respects_school_scope(): void
    {
        $scenario = $this->createAttendanceScenario();
        $other = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=section')
            ->assertUnprocessable()->assertJsonValidationErrors('section_id');

        $this->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$other['academic_year']->id.'&scope=school')
            ->assertNotFound();

        $this->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=school')
            ->assertOk()
            ->assertJsonPath('policy.status', 'provisional')
            ->assertJsonPath('policy.status', 'provisional');
    }

    public function test_section_preview_uses_published_marks_without_assigning_official_tie_ranks(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $secondStudent = Student::factory()->for($scenario['school'])->create();
        $secondEnrollment = StudentEnrollment::factory()->for($secondStudent)
            ->for($scenario['academic_year'])->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])->create();
        $assessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Published ranking assessment',
            'type' => 'Test',
            'maximum_marks' => 100,
            'status' => 'closed',
        ]);
        $assessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 92,
        ]);
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $secondEnrollment->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 92,
        ]);

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=section&section_id='.$scenario['section']->id)
            ->assertOk()
            ->assertJsonCount(2, 'ranked_students')
            ->assertJsonMissingPath('ranked_students.0.rank')
            ->assertJsonMissingPath('ranked_students.1.rank')
            ->assertJsonCount(0, 'unranked_students');
        $this->assertEqualsCanonicalizing(
            [$scenario['student']->id, $secondStudent->id],
            collect($response->json('ranked_students'))->pluck('student_id')->all(),
        );
        $this->assertEqualsCanonicalizing([92.0, 92.0], collect($response->json('ranked_students'))->pluck('percentage')->all());
    }

    public function test_students_missing_a_mark_for_any_published_assessment_are_excluded_from_preview(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $secondStudent = Student::factory()->for($scenario['school'])->create();
        $secondEnrollment = StudentEnrollment::factory()->for($secondStudent)
            ->for($scenario['academic_year'])->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])->create();
        $first = $this->createPublishedAssessment($scenario, $classSubject->subject_id, 'Published 1');
        $second = $this->createPublishedAssessment($scenario, $classSubject->subject_id, 'Published 2');
        foreach ([[$first, $scenario['enrollment'], 90], [$first, $secondEnrollment, 80], [$second, $scenario['enrollment'], 88]] as [$assessment, $enrollment, $mark]) {
            AssessmentMark::query()->create([
                'assessment_id' => $assessment->id,
                'student_enrollment_id' => $enrollment->id,
                'entered_by' => $scenario['teacher_user']->id,
                'marks_obtained' => $mark,
            ]);
        }

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=section&section_id='.$scenario['section']->id)
            ->assertOk()
            ->assertJsonCount(1, 'ranked_students')
            ->assertJsonPath('ranked_students.0.student_id', $scenario['student']->id)
            ->assertJsonCount(1, 'unranked_students')
            ->assertJsonPath('unranked_students.0.student_id', $secondStudent->id)
            ->assertJsonPath('unranked_students.0.reason', 'not ranked: published results are incomplete for the selected assessment set');
    }

    /** @param array<string, mixed> $scenario */
    private function createPublishedAssessment(array $scenario, int $subjectId, string $title): Assessment
    {
        $assessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $subjectId,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => $title,
            'type' => 'Test',
            'maximum_marks' => 100,
            'status' => 'closed',
        ]);
        $assessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);

        return $assessment;
    }

    public function test_director_can_view_provisional_rankings_for_assigned_school_only_and_excludes_soft_deleted_students(): void
    {
        $scenario = $this->createAttendanceScenario();
        $sameRegionOther = $this->createAttendanceScenario();
        $sameRegionOther['school']->forceFill(['region_id' => $scenario['school']->region_id])->save();

        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $assessment = $this->createPublishedAssessment($scenario, $classSubject->subject_id, 'Term 1 Assessment');
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 84,
        ]);

        $deletedStudent = Student::factory()->for($scenario['school'])->create();
        $deletedEnrollment = StudentEnrollment::factory()->for($deletedStudent)
            ->for($scenario['academic_year'])->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])->create();
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $deletedEnrollment->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 95,
        ]);
        $deletedStudent->delete();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($director, 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=section&section_id='.$scenario['section']->id)
            ->assertOk()
            ->assertJsonPath('policy.status', 'provisional')
            ->assertJsonPath('policy.published_only', 'true')
            ->assertJsonCount(1, 'ranked_students')
            ->assertJsonPath('ranked_students.0.student_id', $scenario['student']->id)
            ->assertJsonPath('ranked_students.0.percentage', 84)
            ->assertJsonMissingPath('ranked_students.0.rank')
            ->assertJsonCount(0, 'unranked_students');

        // Director cannot preview rankings for another school (even in the same region)
        $this->actingAs($director, 'sanctum')->getJson('/api/rankings?school_id='.$sameRegionOther['school']->id
            .'&academic_year_id='.$sameRegionOther['academic_year']->id.'&scope=school')
            ->assertForbidden();

        // Teacher cannot access rankings
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=school')
            ->assertForbidden();

        // Inactive school director cannot access rankings
        $director->schools()->updateExistingPivot($scenario['school']->id, ['status' => 'inactive']);
        $this->actingAs($director->fresh(), 'sanctum')->getJson('/api/rankings?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&scope=school')
            ->assertForbidden();
    }
}
