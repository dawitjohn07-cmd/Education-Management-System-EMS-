<?php

namespace App\Policies;

use App\Models\EducationOfficer;
use App\Models\RegionalSubject;
use App\Models\School;
use App\Models\User;

class RegionalSubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('education_officer')
            && $user->hasPermissionTo('reports.view_region')
            && $user->educationOfficerProfile instanceof EducationOfficer;
    }

    public function create(User $user, int $regionId): bool
    {
        return $this->canManageRegion($user, $regionId);
    }

    public function update(User $user, RegionalSubject $regionalSubject): bool
    {
        return $this->canManageRegion($user, (int) $regionalSubject->region_id);
    }

    public function mapSchoolSubject(User $user, School $school, ?RegionalSubject $regionalSubject = null): bool
    {
        return $user->hasRole('director')
            && $user->hasPermissionTo('regional_subjects.map_school_subjects')
            && $user->schools()->whereKey($school->id)->wherePivot('status', 'active')->exists()
            && ($regionalSubject === null || (int) $regionalSubject->region_id === (int) $school->region_id);
    }

    private function canManageRegion(User $user, int $regionId): bool
    {
        $officer = $user->educationOfficerProfile;

        if (! $user->hasRole('education_officer')
            || ! $user->hasPermissionTo('regional_subjects.manage')
            || ! ($officer instanceof EducationOfficer)) {
            return false;
        }

        return match ($officer->access_level) {
            'global' => true,
            'regional' => (int) $officer->region_id === $regionId,
            'school' => $officer->school_id !== null
                && (int) School::query()->whereKey($officer->school_id)->value('region_id') === $regionId,
            default => false,
        };
    }
}
