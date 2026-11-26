<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'school_id',
    'academic_year_id',
    'section_id',
    'recorded_by',
    'reviewed_by',
    'attendance_date',
    'session_type',
    'period_number',
    'status',
    'submitted_at',
    'reviewed_at',
    'review_note',
])]
class AttendanceSession extends Model
{
    use HasFactory;

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $hasVisibilityScope = false;

        return $query->where(function (Builder $sessionQuery) use ($user, &$hasVisibilityScope): void {
            $teacherId = $user->teacherProfile?->id;

            if ($user->hasRole('teacher') && $teacherId !== null) {
                $sessionQuery->orWhereHas(
                    'section.classSubjects.teacherAssignments',
                    function (Builder $assignmentQuery) use ($teacherId): void {
                        $assignmentQuery
                            ->where('teacher_id', $teacherId)
                            ->whereHas('teacher', function (Builder $teacherQuery): void {
                                $teacherQuery->whereColumn(
                                    'teachers.school_id',
                                    'attendance_sessions.school_id',
                                );
                            });
                    },
                );
                $hasVisibilityScope = true;
            }

            if ($user->roles()->whereIn('name', ['record_officer', 'director'])->exists()) {
                $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');
                $sessionQuery->orWhereIn('attendance_sessions.school_id', $schoolIds);
                $hasVisibilityScope = true;
            }

            $officer = $user->educationOfficerProfile;

            if ($user->hasRole('education_officer') && $officer !== null) {
                if ($officer->access_level === 'global') {
                    $sessionQuery->orWhereRaw('1 = 1');
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'regional' && $officer->region_id !== null) {
                    $sessionQuery->orWhereIn(
                        'attendance_sessions.school_id',
                        School::query()->select('id')->where('region_id', $officer->region_id),
                    );
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'school' && $officer->school_id !== null) {
                    $sessionQuery->orWhere('attendance_sessions.school_id', $officer->school_id);
                    $hasVisibilityScope = true;
                }
            }

            if (! $hasVisibilityScope) {
                $sessionQuery->whereRaw('1 = 0');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
