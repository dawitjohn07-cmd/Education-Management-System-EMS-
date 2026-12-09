<?php

namespace App\Policies;

use App\Models\EducationOfficer;
use App\Models\RegionalReportingPeriod;
use App\Models\School;
use App\Models\User;

class RegionalReportingPeriodPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->hasRole('director')
            && $user->hasPermissionTo('reports.view_school')
            && $user->schools()->wherePivot('status', 'active')->exists()) {
            return true;
        }

        return $user->hasRole('education_officer')
            && $user->hasPermissionTo('reports.view_region')
            && $user->educationOfficerProfile instanceof EducationOfficer;
    }

    public function create(User $user, int $regionId): bool
    {
        $officer = $user->educationOfficerProfile;

        return $user->hasRole('education_officer')
            && $user->hasPermissionTo('regional_periods.manage')
            && $officer instanceof EducationOfficer
            && in_array($officer->access_level, ['regional', 'global'], true)
            && $this->canAccessRegion($officer, $regionId);
    }

    public function update(User $user, RegionalReportingPeriod $period): bool
    {
        $officer = $user->educationOfficerProfile;

        return $user->hasRole('education_officer')
            && $user->hasPermissionTo('regional_periods.manage')
            && $officer instanceof EducationOfficer
            && in_array($officer->access_level, ['regional', 'global'], true)
            && $this->canAccessRegion($officer, (int) $period->region_id);
    }

    public function viewRegionalReport(User $user, RegionalReportingPeriod $period): bool
    {
        if ($user->hasRole('director') && $user->hasPermissionTo('reports.view_school')) {
            return $user->schools()
                ->wherePivot('status', 'active')
                ->where('schools.region_id', $period->region_id)
                ->exists();
        }

        $officer = $user->educationOfficerProfile;

        return $user->hasRole('education_officer')
            && $user->hasPermissionTo('reports.view_region')
            && $officer instanceof EducationOfficer
            && $this->canAccessRegion($officer, (int) $period->region_id);
    }

    public function viewSchoolReport(User $user, RegionalReportingPeriod $period, School $school): bool
    {
        return $this->viewRegionalReport($user, $period)
            && (int) $school->region_id === (int) $period->region_id;
    }

    public function mapSchoolTerms(User $user, School $school, ?RegionalReportingPeriod $period = null): bool
    {
        return $user->hasRole('director')
            && $user->hasPermissionTo('regional_periods.map_school_terms')
            && $user->schools()->whereKey($school->id)->wherePivot('status', 'active')->exists()
            && ($period === null || (int) $period->region_id === (int) $school->region_id);
    }

    private function canAccessRegion(EducationOfficer $officer, int $regionId): bool
    {
        return match ($officer->access_level) {
            'global' => true,
            'regional' => (int) $officer->region_id === $regionId,
            'school' => $officer->school_id !== null
                && (int) School::query()->whereKey($officer->school_id)->value('region_id') === $regionId,
            default => false,
        };
    }
}
