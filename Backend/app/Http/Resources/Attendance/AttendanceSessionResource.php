<?php

namespace App\Http\Resources\Attendance;

use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'academic_year_id' => $this->academic_year_id,
            'section_id' => $this->section_id,
            'attendance_date' => $this->attendance_date->toDateString(),
            'session_type' => $this->session_type,
            'period_number' => $this->period_number,
            'status' => $this->status,
            'recorded_by' => $this->recorded_by,
            'submitted_at' => $this->submitted_at,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,
            'review_note' => $this->review_note,
            'records' => $this->whenLoaded('records', function (): array {
                return $this->records->map(fn (AttendanceRecord $record): array => [
                    'id' => $record->id,
                    'student_enrollment_id' => $record->student_enrollment_id,
                    'student' => [
                        'id' => $record->studentEnrollment->student->id,
                        'registration_number' => $record->studentEnrollment->student->registration_number,
                        'first_name' => $record->studentEnrollment->student->first_name,
                        'last_name' => $record->studentEnrollment->student->last_name,
                    ],
                    'status' => $record->status,
                    'notes' => $record->notes,
                    'marked_at' => $record->marked_at,
                ])->all();
            }),
        ];
    }
}
