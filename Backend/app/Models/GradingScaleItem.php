<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'grading_scale_id',
    'grade',
    'minimum_percent',
    'maximum_percent',
    'grade_point',
    'description',
    'sort_order',
])]
class GradingScaleItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'minimum_percent' => 'decimal:2',
            'maximum_percent' => 'decimal:2',
            'grade_point' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<GradingScale, $this> */
    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class);
    }
}
