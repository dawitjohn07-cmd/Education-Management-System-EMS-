<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\Teacher;
use App\Models\TeacherAttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TeacherAttendanceRecord> */
class TeacherAttendanceRecordFactory extends Factory
{
    protected $model = TeacherAttendanceRecord::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'teacher_id' => Teacher::factory(),
            'recorded_by' => User::factory(),
            'attendance_date' => now()->toDateString(),
            'status' => 'present',
            'check_in_at' => null,
            'check_out_at' => null,
            'notes' => null,
        ];
    }
}
