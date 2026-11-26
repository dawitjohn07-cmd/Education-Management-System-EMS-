<?php

namespace Database\Factories;

use App\Models\ClassSubject;
use App\Models\Section;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClassSubject> */
class ClassSubjectFactory extends Factory
{
    protected $model = ClassSubject::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'subject_id' => Subject::factory(),
        ];
    }
}
