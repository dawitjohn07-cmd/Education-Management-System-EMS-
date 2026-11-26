<?php

namespace App\Models;

use Database\Factories\RegionalReportingPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['region_id', 'label', 'starts_on', 'ends_on', 'status', 'created_by'])]
class RegionalReportingPeriod extends Model
{
    /** @use HasFactory<RegionalReportingPeriodFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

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

    /** @return HasMany<SchoolTermReportingPeriod, $this> */
    public function schoolTermMappings(): HasMany
    {
        return $this->hasMany(SchoolTermReportingPeriod::class);
    }
}
