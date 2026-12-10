<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class RecordAttendanceTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    public function test_assigned_teacher_records_daily_periodic_and_homeroom_attendance(): void
    {
        $scenario = $this->createAttendanceScenario();
        $this->actingAs($scenario['teacher_user'], 'web');

        foreach ([
            ['session_type' => 'daily'],
            ['session_type' => 'periodic', 'period_number' => 1],
            ['session_type' => 'homeroom'],
        ] as $sessionDetails) {
            $response = $this->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                ...$sessionDetails,
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ]);

            $response->assertCreated();
            $response->assertJsonPath('data.session_type', $sessionDetails['session_type']);
        }

        $this->assertDatabaseCount('attendance_sessions', 3);
        $this->assertDatabaseCount('attendance_records', 3);
    }

    public function test_unassigned_teacher_cannot_record_attendance_for_a_section(): void
    {
        $scenario = $this->createAttendanceScenario();
        $unassignedTeacher = User::factory()->create();
        $this->assignRole($unassignedTeacher, 'teacher', 'Teacher');

        $response = $this->actingAs($unassignedTeacher, 'web')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('attendance_sessions', 0);
    }

    public function test_teacher_cannot_mark_enrollment_from_a_different_section(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSection = Section::factory()
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->create(['name' => 'Different section']);
        $otherStudent = Student::factory()->for($scenario['school'])->create();
        $otherEnrollment = StudentEnrollment::factory()
            ->for($otherStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($otherSection)
            ->create();

        $response = $this->actingAs($scenario['teacher_user'], 'web')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $otherEnrollment->id,
                    'status' => 'present',
                ]],
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('records.0.student_enrollment_id');
        $this->assertDatabaseCount('attendance_sessions', 0);
    }

    public function test_periodic_attendance_requires_a_period_number(): void
    {
        $scenario = $this->createAttendanceScenario();

        $response = $this->actingAs($scenario['teacher_user'], 'web')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'periodic',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('period_number');
        $this->assertDatabaseCount('attendance_sessions', 0);
    }

    public function test_duplicate_session_for_section_date_type_and_period_is_rejected(): void
    {
        $scenario = $this->createAttendanceScenario();
        $this->actingAs($scenario['teacher_user'], 'web');

        $payload = [
            'section_id' => $scenario['section']->id,
            'attendance_date' => now()->toDateString(),
            'session_type' => 'periodic',
            'period_number' => 2,
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'late',
            ]],
        ];

        $this->postJson('/api/attendance/sessions', $payload)->assertCreated();
        $this->postJson('/api/attendance/sessions', $payload)->assertUnprocessable();

        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_assigned_teacher_can_edit_marks_while_a_session_is_draft(): void
    {
        $scenario = $this->createAttendanceScenario();
        $createResponse = $this->actingAs($scenario['teacher_user'], 'web')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ]);
        $createResponse->assertCreated();
        $sessionId = $createResponse->json('data.id');

        $this->putJson("/api/attendance/sessions/{$sessionId}", [
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'absent',
                'notes' => 'Attendance corrected before submission.',
            ]],
        ])->assertOk()->assertJsonPath('data.records.0.status', 'absent');

        $this->assertDatabaseHas('attendance_records', [
            'attendance_session_id' => $sessionId,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'status' => 'absent',
        ]);
    }

    public function test_submitted_session_cannot_be_edited(): void
    {
        $scenario = $this->createAttendanceScenario();
        $createResponse = $this->actingAs($scenario['teacher_user'], 'web')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ]);
        $createResponse->assertCreated();
        $sessionId = $createResponse->json('data.id');

        $this->postJson("/api/attendance/sessions/{$sessionId}/submit")->assertOk();
        $this->putJson("/api/attendance/sessions/{$sessionId}", [
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'absent',
            ]],
        ])->assertForbidden();

        $this->assertDatabaseHas('attendance_records', [
            'attendance_session_id' => $sessionId,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'status' => 'present',
        ]);
    }

    public function test_teacher_session_list_is_limited_to_assigned_sections(): void
    {
        $firstScenario = $this->createAttendanceScenario();
        $secondScenario = $this->createAttendanceScenario();

        $this->assertTrue($secondScenario['teacher_user']->hasRole('teacher'));
        $this->assertSame($secondScenario['teacher_user']->id, $secondScenario['teacher']->user_id);
        $this->assertSame(
            (int) $secondScenario['school']->id,
            (int) $secondScenario['teacher']->school_id,
        );
        $this->assertTrue($secondScenario['teacher_user']->schools()
            ->where('schools.id', $secondScenario['school']->id)
            ->wherePivot('status', 'active')
            ->exists());
        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $secondScenario['teacher']->id,
            'class_subject_id' => $secondScenario['section']->classSubjects()->value('id'),
        ]);

        $this->actingAs($firstScenario['teacher_user'], 'sanctum')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $firstScenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $firstScenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
            ->assertCreated();

        $firstSessionId = AttendanceSession::query()->value('id');

        $secondTeacherUser = $secondScenario['teacher_user'];
        $this->actingAs($secondTeacherUser, 'sanctum');
        $this->assertSame($secondTeacherUser->id, auth('sanctum')->id());
        $this->assertSame($secondTeacherUser->id, auth()->id());

        $this->postJson('/api/attendance/sessions', [
            'section_id' => $secondScenario['section']->id,
            'attendance_date' => now()->toDateString(),
            'session_type' => 'daily',
            'records' => [[
                'student_enrollment_id' => $secondScenario['enrollment']->id,
                'status' => 'present',
            ]],
        ])->assertCreated();

        $secondSessionId = AttendanceSession::query()->orderByDesc('id')->value('id');
        $this->assertDatabaseHas('attendance_sessions', [
            'id' => $secondSessionId,
            'recorded_by' => $secondTeacherUser->id,
        ]);

        $response = $this->actingAs($firstScenario['teacher_user'], 'sanctum')
            ->getJson('/api/attendance/sessions');

        $response->assertOk();
        $response->assertJsonFragment(['id' => $firstSessionId]);
        $response->assertJsonMissing(['id' => $secondSessionId]);
    }

    public function test_record_officer_has_no_attendance_permissions_and_is_denied_all_attendance_endpoints(): void
    {
        $this->seed(EmsAccessControlSeeder::class);

        $recordOfficerRole = Role::query()->where('name', 'record_officer')->firstOrFail();
        $attendancePermission = Permission::query()->where('name', 'attendance.manage')->firstOrFail();
        // Even if attendance.manage had been granted earlier, reseeding detaches it while preserving unrelated permissions.
        $recordOfficerRole->permissions()->syncWithoutDetaching([$attendancePermission->id]);
        $this->seed(EmsAccessControlSeeder::class);

        $this->assertFalse($recordOfficerRole->permissions()->where('name', 'attendance.manage')->exists());
        $this->assertFalse($recordOfficerRole->permissions()->where('name', 'attendance.review')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'students.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'reports.view_school')->exists());

        $teacherRole = Role::query()->where('name', 'teacher')->firstOrFail();
        $directorRole = Role::query()->where('name', 'director')->firstOrFail();
        $this->assertTrue($teacherRole->permissions()->where('name', 'attendance.manage')->exists());
        $this->assertTrue($directorRole->permissions()->where('name', 'attendance.review')->exists());

        $scenario = $this->createAttendanceScenario();
        $sessionResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')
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
        $sessionId = (int) $sessionResponse->json('data.id');

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $date = now()->toDateString();

        $this->actingAs($recordOfficer, 'sanctum')
            ->getJson('/api/attendance/sessions')
            ->assertForbidden();

        $this->postJson('/api/attendance/sessions', [
            'section_id' => $scenario['section']->id,
            'attendance_date' => $date,
            'session_type' => 'homeroom',
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'present',
            ]],
        ])->assertForbidden();

        $this->getJson("/api/attendance/sessions/{$sessionId}")->assertForbidden();
        $this->putJson("/api/attendance/sessions/{$sessionId}", [
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'absent',
            ]],
        ])->assertForbidden();
        $this->postJson("/api/attendance/sessions/{$sessionId}/submit")->assertForbidden();
        $this->postJson("/api/attendance/sessions/{$sessionId}/review", ['decision' => 'approved'])->assertForbidden();
        $this->getJson("/api/attendance/students/{$scenario['student']->id}/records")->assertForbidden();
        $this->getJson("/api/attendance/reports/school-summary?school_id={$scenario['school']->id}&from_date={$date}&to_date={$date}")->assertForbidden();
        $this->getJson("/api/attendance/reports/school-summary/export?school_id={$scenario['school']->id}&from_date={$date}&to_date={$date}")->assertForbidden();
        $this->getJson('/api/attendance/teachers')->assertForbidden();
        $this->postJson('/api/attendance/teachers', [
            'teacher_id' => $scenario['teacher']->id,
            'attendance_date' => $date,
            'status' => 'present',
        ])->assertForbidden();

        // Teacher still retains full recording/editing access on the same session
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/attendance/sessions/{$sessionId}")
            ->assertOk();
    }

    public function test_attendance_rejects_future_dates_exposes_readable_section_summary_flags_future_records_and_denies_cross_school_edits(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();

        $secondStudent = Student::factory()->for($scenario['school'])->create();
        $secondEnrollment = StudentEnrollment::factory()
            ->for($secondStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create();

        // Future date is rejected
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->addDay()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attendance_date']);

        // Valid session returns readable section label, status summary totals, and non-future flag
        $created = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [
                    [
                        'student_enrollment_id' => $scenario['enrollment']->id,
                        'status' => 'present',
                    ],
                    [
                        'student_enrollment_id' => $secondEnrollment->id,
                        'status' => 'late',
                        'notes' => 'Arrived 10 minutes late.',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_future_dated', false)
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.present', 1)
            ->assertJsonPath('data.summary.late', 1)
            ->assertJsonPath('data.summary.absent', 0)
            ->assertJsonPath('data.summary.excused', 0);

        $sessionId = (int) $created->json('data.id');
        $this->assertNotEmpty($created->json('data.section_label'));
        $this->assertStringContainsString($scenario['section']->name, (string) $created->json('data.section_label'));

        // Legacy future-dated session in DB is flagged clearly in list response
        $futureSession = AttendanceSession::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'recorded_by' => $scenario['teacher_user']->id,
            'attendance_date' => now()->addDays(10)->toDateString(),
            'session_type' => 'daily',
            'period_number' => 0,
            'status' => 'approved',
        ]);

        $listResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson('/api/attendance/sessions')
            ->assertOk();
        $futureRow = collect($listResponse->json('data'))->firstWhere('id', $futureSession->id);
        $this->assertNotNull($futureRow);
        $this->assertTrue($futureRow['is_future_dated']);

        // Cross-school teacher cannot view, edit, or submit another school's session
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->getJson("/api/attendance/sessions/{$sessionId}")
            ->assertNotFound();
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->putJson("/api/attendance/sessions/{$sessionId}", [
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'absent',
                ]],
            ])
            ->assertNotFound();
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')
            ->postJson("/api/attendance/sessions/{$sessionId}/submit")
            ->assertNotFound();
    }

    public function test_authorized_teacher_loads_only_active_enrolled_students_for_assigned_section_and_excludes_other_sections_and_schools(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();

        $teacherUser = $scenario['teacher_user'];
        $teacherRole = Role::query()->where('name', 'teacher')->firstOrFail();
        $teacherUser->roles()->syncWithoutDetaching([$teacherRole->id]);

        // Second active student in the teacher's assigned section
        $secondActiveStudent = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Hana',
            'last_name' => 'Bekele',
        ]);
        $secondActiveEnrollment = StudentEnrollment::factory()
            ->for($secondActiveStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);

        // Completed enrollment in the teacher's assigned section must NOT appear in active attendance roster
        $completedStudent = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Promoted',
            'last_name' => 'Learner',
        ]);
        StudentEnrollment::factory()
            ->for($completedStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'completed']);

        // Unassigned section in the SAME school with its own active student + a student who also had a completed enrollment in teacher's section
        $unassignedSection = Section::factory()
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->create(['name' => 'Unassigned Section']);
        $otherSectionStudent = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Other',
            'last_name' => 'Section',
        ]);
        StudentEnrollment::factory()
            ->for($otherSectionStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($unassignedSection)
            ->create(['status' => 'active']);

        // Options endpoint reports accurate active_student_count (2) for the assigned section
        $this->actingAs($teacherUser->fresh(), 'sanctum')
            ->getJson('/api/assessments/options')
            ->assertOk()
            ->assertJsonPath('data.assignments.0.section_id', $scenario['section']->id)
            ->assertJsonPath('data.assignments.0.active_student_count', 2);

        // Authorized teacher requesting their assigned section receives ONLY the 2 active students in that section
        $response = $this->actingAs($teacherUser->fresh(), 'sanctum')
            ->getJson('/api/students?section_id='.$scenario['section']->id.'&per_page=100')
            ->assertOk();

        $returnedIds = collect($response->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$scenario['student']->id, $secondActiveStudent->id],
            $returnedIds,
        );
        $this->assertNotContains($completedStudent->id, $returnedIds);
        $this->assertNotContains($otherSectionStudent->id, $returnedIds);
        $this->assertNotContains($otherSchool['student']->id, $returnedIds);

        // Returned active enrollments are strictly scoped to the selected section
        $returnedEnrollmentIds = collect($response->json('data'))
            ->flatMap(fn (array $student): array => collect($student['enrollments'])->pluck('id')->all())
            ->all();
        $this->assertEqualsCanonicalizing(
            [$scenario['enrollment']->id, $secondActiveEnrollment->id],
            $returnedEnrollmentIds,
        );

        // Unassigned same-school section and cross-school section / school_id are denied
        $this->actingAs($teacherUser->fresh(), 'sanctum')
            ->getJson('/api/students?section_id='.$unassignedSection->id)
            ->assertNotFound();
        $this->actingAs($teacherUser->fresh(), 'sanctum')
            ->getJson('/api/students?section_id='.$otherSchool['section']->id)
            ->assertNotFound();
        $this->actingAs($teacherUser->fresh(), 'sanctum')
            ->getJson('/api/students?school_id='.$otherSchool['school']->id.'&section_id='.$scenario['section']->id)
            ->assertNotFound();
    }

    public function test_attendance_date_validation_uses_school_timezone_accepts_yesterday_and_today_and_rejects_tomorrow(): void
    {
        config(['app.timezone' => 'Africa/Addis_Ababa']);

        // 22:30 UTC on 2026-12-09 is 01:30+03:00 on 2026-12-10 in Africa/Addis_Ababa.
        $this->travelTo(Carbon::create(2026, 12, 9, 22, 30, 0, 'UTC'));

        try {
            $scenario = $this->createAttendanceScenario();
            $this->actingAs($scenario['teacher_user'], 'sanctum');

            // Yesterday (2026-12-09) is accepted
            $this->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => '2026-12-09',
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
                ->assertCreated()
                ->assertJsonPath('data.attendance_date', '2026-12-09')
                ->assertJsonPath('data.is_future_dated', false);

            // Today in Africa/Addis_Ababa (2026-12-10) is accepted even though UTC is still 2026-12-09
            $this->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => '2026-12-10',
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
                ->assertCreated()
                ->assertJsonPath('data.attendance_date', '2026-12-10')
                ->assertJsonPath('data.is_future_dated', false);

            // Tomorrow in Africa/Addis_Ababa (2026-12-11) is rejected
            $this->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => '2026-12-11',
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['attendance_date'])
                ->assertJsonPath('errors.attendance_date.0', 'Attendance cannot be recorded for a future date.');
        } finally {
            $this->travelBack();
        }
    }
}
