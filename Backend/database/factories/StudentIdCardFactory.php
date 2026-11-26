<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\StudentIdCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<StudentIdCard> */
class StudentIdCardFactory extends Factory
{
    protected $model = StudentIdCard::class;

    public function definition(): array
    {
        $student = Student::factory();

        return [
            'student_id' => $student,
            'school_id' => fn (array $attributes): int => (int) Student::query()->findOrFail($attributes['student_id'])->school_id,
            'issued_by' => User::factory(),
            'card_number' => 'EMS-'.Str::upper(Str::random(16)),
            'issued_on' => now()->toDateString(),
            'expires_on' => now()->addYear()->toDateString(),
            'status' => 'active',
        ];
    }
}
