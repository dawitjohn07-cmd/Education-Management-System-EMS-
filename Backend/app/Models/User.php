<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'temporary_password', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token', 'temporary_password'])]
class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /** @return BelongsToMany<School, $this> */
    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(School::class)->withPivot(['position', 'status'])->withTimestamps();
    }

    /** @return HasOne<Student, $this> */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /** @return HasOne<StudentParent, $this> */
    public function parentProfile(): HasOne
    {
        return $this->hasOne(StudentParent::class, 'user_id');
    }

    /** @return HasOne<Teacher, $this> */
    public function teacherProfile(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    /** @return HasOne<EducationOfficer, $this> */
    public function educationOfficerProfile(): HasOne
    {
        return $this->hasOne(EducationOfficer::class);
    }

    /** @return HasMany<Assessment, $this> */
    public function createdAssessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'created_by');
    }

    /** @return HasMany<AssessmentWorkflowEvent, $this> */
    public function assessmentWorkflowEvents(): HasMany
    {
        return $this->hasMany(AssessmentWorkflowEvent::class, 'actor_id');
    }

    public function hasRole(string $role): bool
    {
        return $this->roles()->where('name', $role)->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'temporary_password' => 'encrypted',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function hasPermissionTo(string $permission): bool
    {
        return $this->roles()
            ->whereHas('permissions', fn (Builder $query) => $query->where('name', $permission))
            ->exists();
    }

    /** @return HasMany<AccountAuditEvent, $this> */
    public function accountAuditEvents(): HasMany
    {
        return $this->hasMany(AccountAuditEvent::class, 'subject_user_id');
    }
}
