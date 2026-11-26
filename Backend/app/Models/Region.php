<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'status'])]
class Region extends Model
{
    use HasFactory;

    /** @return HasMany<School, $this> */
    public function schools(): HasMany
    {
        return $this->hasMany(School::class);
    }

    /** @return HasMany<EducationOfficer, $this> */
    public function educationOfficers(): HasMany
    {
        return $this->hasMany(EducationOfficer::class);
    }

    /** @return HasMany<RegionalReportingPeriod, $this> */
    public function regionalReportingPeriods(): HasMany
    {
        return $this->hasMany(RegionalReportingPeriod::class);
    }

    /** @return HasMany<RegionalSubject, $this> */
    public function regionalSubjects(): HasMany
    {
        return $this->hasMany(RegionalSubject::class);
    }
}
