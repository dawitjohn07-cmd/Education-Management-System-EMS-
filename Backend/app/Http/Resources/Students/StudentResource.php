<?php

namespace App\Http\Resources\Students;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'school_id' => $this->school_id,
            'registration_number' => $this->registration_number,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,
            'status' => $this->status,
            'enrollments' => $this->whenLoaded('enrollments', fn (): array => $this->enrollments
                ->map(fn ($enrollment): array => [
                    'id' => $enrollment->id,
                    'academic_year_id' => $enrollment->academic_year_id,
                    'academic_year' => $enrollment->academicYear?->name,
                    'school_class_id' => $enrollment->school_class_id,
                    'school_class' => $enrollment->schoolClass?->name,
                    'class' => $enrollment->schoolClass?->gradeLevel && $enrollment->section
                        ? 'Class '.$enrollment->schoolClass->gradeLevel->sequence.'/'.$enrollment->section->name
                        : null,
                    'grade' => $enrollment->schoolClass?->gradeLevel?->name,
                    'section_id' => $enrollment->section_id,
                    'section' => $enrollment->section?->name,
                    'enrolled_on' => $enrollment->enrolled_on?->toDateString(),
                    'status' => $enrollment->status,
                ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
