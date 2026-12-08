<?php

namespace App\Http\Resources\Students;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentIdCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $activeEnrollment = $this->relationLoaded('student') && $this->student->relationLoaded('enrollments')
            ? $this->student->enrollments->first()
            : null;

        return [
            'id' => $this->id,
            'card_number' => $this->card_number,
            'student' => $this->whenLoaded('student', fn (): array => [
                'id' => $this->student->id,
                'registration_number' => $this->student->registration_number,
                'first_name' => $this->student->first_name,
                'middle_name' => $this->student->middle_name,
                'last_name' => $this->student->last_name,
                'school_id' => $this->school_id,
                'school' => $this->school?->name,
                'academic_year' => $activeEnrollment?->academicYear?->name,
                'grade' => $activeEnrollment?->schoolClass?->gradeLevel?->name,
                'school_class' => $activeEnrollment?->schoolClass?->name,
                'section' => $activeEnrollment?->section?->name,
                'has_photo' => is_string($this->student->photo_storage_path) && $this->student->photo_storage_path !== '',
                'photo_updated_at' => $this->student->photo_updated_at?->toIso8601String(),
            ]),
            'issued_by' => $this->whenLoaded('issuer', fn (): array => [
                'id' => $this->issuer->id,
                'name' => $this->issuer->name,
            ]),
            'issued_on' => $this->issued_on?->toDateString(),
            'expires_on' => $this->expires_on?->toDateString(),
            'status' => $this->status,
        ];
    }
}
