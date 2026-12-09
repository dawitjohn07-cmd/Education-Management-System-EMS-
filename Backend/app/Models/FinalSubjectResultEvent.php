<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'final_subject_result_id',
    'revision',
    'actor_id',
    'event',
    'from_status',
    'to_status',
    'note',
    'metadata',
    'occurred_at',
])]
class FinalSubjectResultEvent extends Model
{
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<FinalSubjectResult, $this> */
    public function finalSubjectResult(): BelongsTo
    {
        return $this->belongsTo(FinalSubjectResult::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
