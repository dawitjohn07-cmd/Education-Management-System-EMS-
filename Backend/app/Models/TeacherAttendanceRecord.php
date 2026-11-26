<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'school_id',
    'teacher_id',
    'recorded_by',
    'attendance_date',
    'status',
    'check_in_at',
    'check_out_at',
    'notes',
])]
class TeacherAttendanceRecord extends Model
{
    use HasFactory;

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $hasVisibilityScope = false;

        return $query->where(function (Builder $recordQuery) use ($user, &$hasVisibilityScope): void {
            $teacherId = $user->teacherProfile?->id;

            if ($user->hasRole('teacher') && $teacherId !== null) {
                $recordQuery->orWhere('teacher_id', $teacherId);
                $hasVisibilityScope = true;
            }

            if ($user->roles()->whereIn('name', ['record_officer', 'director'])->exists()) {
                $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');
                $recordQuery->orWhereIn('school_id', $schoolIds);
                $hasVisibilityScope = true;
            }

            $officer = $user->educationOfficerProfile;

            if ($user->hasRole('education_officer') && $officer !== null) {
                if ($officer->access_level === 'global') {
                    $recordQuery->orWhereRaw('1 = 1');
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'regional' && $officer->region_id !== null) {
                    $recordQuery->orWhereIn(
                        'school_id',
                        School::query()->select('id')->where('region_id', $officer->region_id),
                    );
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'school' && $officer->school_id !== null) {
                    $recordQuery->orWhere('school_id', $officer->school_id);
                    $hasVisibilityScope = true;
                }
            }

            if (! $hasVisibilityScope) {
                $recordQuery->whereRaw('1 = 0');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<Teacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
