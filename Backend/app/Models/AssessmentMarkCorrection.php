<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'assessment_mark_id',
    'requested_by',
    'reviewed_by',
    'previous_marks',
    'requested_marks',
    'reason',
    'review_note',
    'status',
    'reviewed_at',
])]
class AssessmentMarkCorrection extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'previous_marks' => 'decimal:2',
            'requested_marks' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AssessmentMark, $this> */
    public function assessmentMark(): BelongsTo
    {
        return $this->belongsTo(AssessmentMark::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
