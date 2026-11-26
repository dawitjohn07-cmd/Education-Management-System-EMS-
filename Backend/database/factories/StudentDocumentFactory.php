<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentDocument> */
class StudentDocumentFactory extends Factory
{
    protected $model = StudentDocument::class;

    public function definition(): array
    {
        $student = Student::factory();

        return [
            'student_id' => $student,
            'school_id' => fn (array $attributes): int => (int) Student::query()->findOrFail($attributes['student_id'])->school_id,
            'uploaded_by' => User::factory(),
            'document_type' => 'birth_certificate',
            'original_name' => fake()->word().'.pdf',
            'storage_path' => 'student-documents/factory/example.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'status' => 'pending',
        ];
    }
}
