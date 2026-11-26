<?php

namespace App\Http\Resources\Attendance;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentAttendanceRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->attendanceSession;

        return [
            'id' => $this->id,
            'attendance_date' => $session->attendance_date->toDateString(),
            'session_type' => $session->session_type,
            'period_number' => $session->period_number,
            'status' => $this->status,
        ];
    }
}
