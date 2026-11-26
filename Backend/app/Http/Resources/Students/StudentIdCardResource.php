<?php

namespace App\Http\Resources\Students;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentIdCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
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
