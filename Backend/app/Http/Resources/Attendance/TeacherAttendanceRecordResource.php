<?php

namespace App\Http\Resources\Attendance;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherAttendanceRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'teacher' => [
                'id' => $this->teacher_id,
                'employee_number' => $this->teacher->employee_number,
                'name' => $this->teacher->user->name,
            ],
            'attendance_date' => $this->attendance_date->toDateString(),
            'status' => $this->status,
            'check_in_at' => $this->check_in_at,
            'check_out_at' => $this->check_out_at,
            'notes' => $this->notes,
            'recorded_by' => $this->recorded_by,
        ];
    }
}
