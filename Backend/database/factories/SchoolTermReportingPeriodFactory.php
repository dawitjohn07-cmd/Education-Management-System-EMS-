<?php

namespace Database\Factories;

use App\Models\RegionalReportingPeriod;
use App\Models\SchoolTermReportingPeriod;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/** @extends Factory<SchoolTermReportingPeriod> */
class SchoolTermReportingPeriodFactory extends Factory
{
    protected $model = SchoolTermReportingPeriod::class;

    public function definition(): array
    {
        return [
            'term_id' => Term::factory(),
            'academic_year_id' => fn (array $attributes): int => (int) Term::query()->findOrFail($attributes['term_id'])->academic_year_id,
            'school_id' => fn (array $attributes): int => (int) DB::table('academic_years')->join('schools', 'schools.id', '=', 'academic_years.school_id')
                ->where('academic_years.id', $attributes['academic_year_id'])->value('schools.id'),
            'region_id' => fn (array $attributes): int => (int) DB::table('academic_years')->join('schools', 'schools.id', '=', 'academic_years.school_id')
                ->where('academic_years.id', $attributes['academic_year_id'])->value('schools.region_id'),
            'regional_reporting_period_id' => fn (array $attributes): int => (int) RegionalReportingPeriod::factory()
                ->create(['region_id' => $attributes['region_id']])->id,
            'mapped_by' => User::factory(),
        ];
    }
}
