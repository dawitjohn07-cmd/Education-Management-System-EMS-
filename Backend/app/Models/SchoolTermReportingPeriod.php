<?php

namespace App\Models;

use Database\Factories\SchoolTermReportingPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['term_id', 'academic_year_id', 'school_id', 'region_id', 'regional_reporting_period_id', 'mapped_by'])]
class SchoolTermReportingPeriod extends Model
{
    /** @use HasFactory<SchoolTermReportingPeriodFactory> */
    use HasFactory;

    /** @return BelongsTo<RegionalReportingPeriod, $this> */
    public function regionalPeriod(): BelongsTo
    {
        return $this->belongsTo(RegionalReportingPeriod::class, 'regional_reporting_period_id');
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mapper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mapped_by');
    }
}
