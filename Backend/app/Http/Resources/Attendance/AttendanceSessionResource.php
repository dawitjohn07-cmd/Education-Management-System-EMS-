<?php

namespace App\Http\Resources\Attendance;

use App\Models\AttendanceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $sectionLoaded = $this->relationLoaded('section') && $this->section !== null;
        $gradeName = $sectionLoaded ? $this->section->schoolClass?->gradeLevel?->name : null;
        $className = $sectionLoaded ? $this->section->schoolClass?->name : null;
        $sectionName = $sectionLoaded ? $this->section->name : null;
        $academicYearName = $sectionLoaded ? $this->section->schoolClass?->academicYear?->name : null;
        $sectionLabel = $sectionLoaded
            ? trim(implode(' · ', array_filter([$gradeName, $className])).($sectionName ? " / {$sectionName}" : ''))
            : null;

        $attendanceDate = $this->attendance_date->toDateString();
        $today = CarbonImmutable::now((string) config('app.timezone', 'Africa/Addis_Ababa'))->toDateString();

        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'academic_year_id' => $this->academic_year_id,
            'section_id' => $this->section_id,
            'section_label' => $sectionLabel !== '' ? $sectionLabel : null,
            'section' => $sectionLoaded ? [
                'id' => $this->section->id,
                'name' => $sectionName,
                'school_class' => $className,
                'grade' => $gradeName,
                'academic_year' => $academicYearName,
            ] : null,
            'attendance_date' => $attendanceDate,
            'is_future_dated' => $attendanceDate > $today,
            'session_type' => $this->session_type,
            'period_number' => $this->period_number,
            'status' => $this->status,
            'recorded_by' => $this->recorded_by,
            'submitted_at' => $this->submitted_at,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,
            'review_note' => $this->review_note,
            'summary' => $this->whenLoaded('records', function (): array {
                $counts = [
                    'total' => $this->records->count(),
                    'present' => 0,
                    'absent' => 0,
                    'late' => 0,
                    'excused' => 0,
                ];
                foreach ($this->records as $record) {
                    if (array_key_exists($record->status, $counts)) {
                        $counts[$record->status]++;
                    }
                }

                return $counts;
            }),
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
