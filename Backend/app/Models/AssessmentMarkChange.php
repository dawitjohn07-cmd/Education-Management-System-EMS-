<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'assessment_mark_id',
    'changed_by',
    'correction_id',
    'previous_marks',
    'new_marks',
    'reason',
])]
class AssessmentMarkChange extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'previous_marks' => 'decimal:2',
            'new_marks' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<AssessmentMark, $this> */
    public function assessmentMark(): BelongsTo
    {
        return $this->belongsTo(AssessmentMark::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @return BelongsTo<AssessmentMarkCorrection, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(AssessmentMarkCorrection::class);
    }
}
