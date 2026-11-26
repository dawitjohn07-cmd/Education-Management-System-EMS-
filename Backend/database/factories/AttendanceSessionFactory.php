<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\AttendanceSession;
use App\Models\School;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AttendanceSession> */
class AttendanceSessionFactory extends Factory
{
    protected $model = AttendanceSession::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'section_id' => Section::factory(),
            'recorded_by' => User::factory(),
            'attendance_date' => now()->toDateString(),
            'session_type' => 'daily',
            'period_number' => 0,
            'status' => 'draft',
        ];
    }
}
