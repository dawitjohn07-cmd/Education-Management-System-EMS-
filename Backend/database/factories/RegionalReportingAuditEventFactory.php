<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\RegionalReportingAuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RegionalReportingAuditEvent> */
class RegionalReportingAuditEventFactory extends Factory
{
    protected $model = RegionalReportingAuditEvent::class;

    public function definition(): array
    {
        return [
            'actor_user_id' => User::factory(),
            'actor_label' => fake()->safeEmail(),
            'action' => 'period.created',
            'region_id' => Region::factory(),
            'old_values' => null,
            'new_values' => null,
        ];
    }
}
