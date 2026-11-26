<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'region_id', 'school_id', 'access_level', 'employee_number'])]
class EducationOfficer extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function canAccessSchool(School $school): bool
    {
        return match ($this->access_level) {
            'global' => true,
            'regional' => $this->region_id !== null && $this->region_id === $school->region_id,
            'school' => $this->school_id !== null && $this->school_id === $school->id,
            default => false,
        };
    }
}
