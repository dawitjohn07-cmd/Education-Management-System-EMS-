<?php

namespace App\Models;

use Database\Factories\RegionalSubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['region_id', 'name', 'code', 'status', 'created_by'])]
class RegionalSubject extends Model
{
    /** @use HasFactory<RegionalSubjectFactory> */
    use HasFactory;

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SchoolSubjectRegionalSubject, $this> */
    public function schoolMappings(): HasMany
    {
        return $this->hasMany(SchoolSubjectRegionalSubject::class);
    }
}
