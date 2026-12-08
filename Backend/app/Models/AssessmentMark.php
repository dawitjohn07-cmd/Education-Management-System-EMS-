<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['assessment_id', 'student_enrollment_id', 'entered_by', 'marks_obtained', 'is_absent', 'feedback'])]
class AssessmentMark extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
            'is_absent' => 'boolean',
        ];
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function studentEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return HasMany<AssessmentMarkCorrection, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(AssessmentMarkCorrection::class);
    }

    /** @return HasMany<AssessmentMarkChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(AssessmentMarkChange::class);
    }
}
