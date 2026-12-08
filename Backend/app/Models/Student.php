<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'school_id',
    'registration_number',
    'first_name',
    'middle_name',
    'last_name',
    'date_of_birth',
    'gender',
    'status',
])]
class Student extends Model
{
    use HasFactory, SoftDeletes;

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $hasVisibilityScope = false;

        return $query->where(function (Builder $studentQuery) use ($user, &$hasVisibilityScope): void {
            if ($user->hasRole('student')) {
                $studentQuery->orWhere('students.user_id', $user->id);
                $hasVisibilityScope = true;
            }

            $parentId = $user->parentProfile?->id;

            if ($user->hasRole('parent') && $parentId !== null) {
                $studentQuery->orWhereHas('parents', function (Builder $parentQuery) use ($parentId): void {
                    $parentQuery->where('parents.id', $parentId);
                });
                $hasVisibilityScope = true;
            }

            $teacher = $user->teacherProfile;
            $teacherHasActiveMembership = $teacher !== null && $user->schools()
                ->where('schools.id', $teacher->school_id)
                ->wherePivot('status', 'active')
                ->exists();

            if ($user->hasRole('teacher') && $teacher?->status === 'active' && $teacherHasActiveMembership) {
                $studentQuery->orWhere(function (Builder $teacherStudentQuery) use ($teacher): void {
                    $teacherStudentQuery
                        ->where('students.school_id', $teacher->school_id)
                        ->whereHas('enrollments', function (Builder $enrollmentQuery) use ($teacher): void {
                            $enrollmentQuery
                                ->where('status', 'active')
                                ->whereHas('section.classSubjects.teacherAssignments', function (Builder $assignmentQuery) use ($teacher): void {
                                    $assignmentQuery->where('teacher_id', $teacher->id);
                                });
                        });
                });
                $hasVisibilityScope = true;
            }

            if ($user->roles()->whereIn('name', ['record_officer', 'director'])->exists()) {
                $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');
                $studentQuery->orWhereIn('students.school_id', $schoolIds);
                $hasVisibilityScope = true;
            }

            $officer = $user->educationOfficerProfile;

            if ($user->hasRole('education_officer') && $officer !== null) {
                if ($officer->access_level === 'global') {
                    $studentQuery->orWhereRaw('1 = 1');
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'regional' && $officer->region_id !== null) {
                    $studentQuery->orWhereIn(
                        'students.school_id',
                        School::query()->select('id')->where('region_id', $officer->region_id),
                    );
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'school' && $officer->school_id !== null) {
                    $studentQuery->orWhere('students.school_id', $officer->school_id);
                    $hasVisibilityScope = true;
                }
            }

            if (! $hasVisibilityScope) {
                $studentQuery->whereRaw('1 = 0');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'photo_updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsToMany<StudentParent, $this> */
    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(StudentParent::class, 'parent_student', 'student_id', 'parent_id')
            ->withPivot(['relationship', 'is_primary_contact'])
            ->withTimestamps();
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    /** @return HasMany<StudentMobilityRequest, $this> */
    public function mobilityRequests(): HasMany
    {
        return $this->hasMany(StudentMobilityRequest::class);
    }

    /** @return HasMany<StudentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    /** @return HasMany<StudentIdCard, $this> */
    public function idCards(): HasMany
    {
        return $this->hasMany(StudentIdCard::class);
    }
}
