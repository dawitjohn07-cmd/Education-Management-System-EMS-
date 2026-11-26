<?php

namespace App\Http\Resources\Assessments;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GradingScaleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'grade' => $item->grade,
                'minimum_percent' => $item->minimum_percent,
                'maximum_percent' => $item->maximum_percent,
                'grade_point' => $item->grade_point,
                'description' => $item->description,
                'sort_order' => $item->sort_order,
            ])->all()),
        ];
    }
}
