<?php

namespace App\Policies;

use App\Models\Teacher;
use App\Models\TeacherAttendanceRecord;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TeacherAttendanceRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->roles()->whereIn('name', [
            'teacher',
            'director',
            'education_officer',
        ])->exists();
    }

    public function view(User $user, TeacherAttendanceRecord $record): Response
    {
        if ($user->hasRole('teacher') && $user->teacherProfile?->id === $record->teacher_id) {
            return Response::allow();
        }

        if ($user->hasRole('director')) {
            $isSchoolMember = $user->schools()
                ->where('schools.id', $record->school_id)
                ->wherePivot('status', 'active')
                ->exists();

            return $isSchoolMember ? Response::allow() : Response::denyAsNotFound();
        }

        if (! $user->hasRole('education_officer')) {
            return $user->hasRole('record_officer') ? Response::deny() : Response::denyAsNotFound();
        }

        return ($user->educationOfficerProfile?->canAccessSchool($record->school) ?? false)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user, Teacher $teacher): Response
    {
        return Response::deny();
    }
}
