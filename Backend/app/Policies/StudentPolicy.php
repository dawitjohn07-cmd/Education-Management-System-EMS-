<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;

class StudentPolicy
{
    public function viewResults(User $user, Student $student): Response
    {
        if ($user->hasRole('student') && (int) $student->user_id === (int) $user->id) {
            return Response::allow();
        }

        $parentId = $user->parentProfile?->id;

        if (
            $user->hasRole('parent')
            && $parentId !== null
            && $student->parents()->where('parents.id', $parentId)->exists()
        ) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function viewResultChildren(User $user): bool
    {
        return $user->hasRole('parent') && $user->parentProfile !== null;
    }

    public function viewAny(User $user): bool
    {
        return $user->roles()->whereIn('name', [
            'teacher',
            'record_officer',
            'director',
            'student',
            'parent',
            'education_officer',
        ])->exists();
    }

    public function view(User $user, Student $student): Response
    {
        if ($user->hasRole('student') && (int) $student->user_id === (int) $user->id) {
            return Response::allow();
        }

        if ($user->hasRole('parent') && $user->parentProfile?->students()->whereKey($student->id)->exists()) {
            return Response::allow();
        }

        if ($this->isAssignedTeacher($user, $student) && $user->hasPermissionTo('students.view')) {
            return Response::allow();
        }

        if (
            $user->roles()->whereIn('name', ['record_officer', 'director'])->exists()
            && $user->hasPermissionTo('students.view')
        ) {
            $isSchoolMember = $user->schools()
                ->where('schools.id', $student->school_id)
                ->wherePivot('status', 'active')
                ->exists();

            return $isSchoolMember ? Response::allow() : Response::denyAsNotFound();
        }

        if (! $user->hasRole('education_officer') || ! $user->hasPermissionTo('reports.view_region')) {
            return Response::denyAsNotFound();
        }

        return ($user->educationOfficerProfile?->canAccessSchool($student->school) ?? false)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user, int $schoolId): Response
    {
        if (! $user->hasRole('record_officer') || ! $user->hasPermissionTo('students.manage')) {
            return Response::deny();
        }

        return $user->schools()
            ->where('schools.id', $schoolId)
            ->wherePivot('status', 'active')
            ->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function exportRoster(User $user, int $schoolId): Response
    {
        if (
            (! $user->hasRole('record_officer') && ! $user->hasRole('director'))
            || ! $user->hasPermissionTo('students.view')
            || ! $user->hasPermissionTo('reports.view_school')
        ) {
            return Response::deny();
        }

        return $user->schools()
            ->where('schools.id', $schoolId)
            ->wherePivot('status', 'active')
            ->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Student $student): bool
    {
        return $user->hasRole('record_officer')
            && $user->hasPermissionTo('students.manage')
            && $user->schools()
                ->where('schools.id', $student->school_id)
                ->wherePivot('status', 'active')
                ->exists();
    }

    public function viewDocuments(User $user, Student $student, ?int $schoolId = null): Response
    {
        if ($this->isLinkedStudentOrParent($user, $student)) {
            return Response::allow();
        }

        $recordSchoolId = $schoolId ?? (int) $student->school_id;
        $canManage = $user->hasRole('record_officer') && $user->hasPermissionTo('students.documents.manage');
        $canReview = $user->hasRole('director') && $user->hasPermissionTo('students.documents.review');

        return ($canManage || $canReview) && $user->schools()
            ->where('schools.id', $recordSchoolId)
            ->wherePivot('status', 'active')
            ->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manageDocuments(User $user, Student $student): Response
    {
        if ($user->hasRole('record_officer') && $user->hasPermissionTo('students.documents.manage')) {
            return $this->schoolRoleCanAccess($user, $student, 'record_officer', 'students.documents.manage');
        }

        if ($user->hasRole('student')) {
            if ((int) $student->user_id !== (int) $user->id) {
                return Response::denyAsNotFound();
            }

            $student->loadMissing('school:id,status');
            if ($student->status !== 'active' || $student->school_id === null || $student->school?->status !== 'active') {
                return Response::deny('Only active students in an active school may upload documents.');
            }

            return Response::allow();
        }

        return Response::deny();
    }

    public function reviewDocuments(User $user, Student $student, ?int $schoolId = null): Response
    {
        return $this->schoolRoleCanAccess($user, $student, 'director', 'students.documents.review', $schoolId);
    }

    public function viewIdCard(User $user, Student $student): Response
    {
        if ($this->isLinkedStudentOrParent($user, $student)) {
            return Response::allow();
        }

        $canManage = $user->hasRole('record_officer') && $user->hasPermissionTo('students.id_cards.manage');
        $canReview = $user->hasRole('director') && $user->hasPermissionTo('students.documents.review');

        return ($canManage || $canReview) && $user->schools()
            ->where('schools.id', $student->school_id)
            ->wherePivot('status', 'active')
            ->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manageIdCard(User $user, Student $student): Response
    {
        return $this->schoolRoleCanAccess($user, $student, 'record_officer', 'students.id_cards.manage');
    }

    public function uploadPhoto(User $user, Student $student): Response
    {
        return $user->hasRole('student') && (int) $student->user_id === (int) $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function viewSchoolIdCards(User $user, int $schoolId): Response
    {
        return $this->schoolIdCardAccessResponse($user, $schoolId);
    }

    public function manageSchoolIdCards(User $user, int $schoolId): Response
    {
        return $this->schoolIdCardAccessResponse($user, $schoolId);
    }

    private function schoolIdCardAccessResponse(User $user, int $schoolId): Response
    {
        if (! $user->hasRole('record_officer') || ! $user->hasPermissionTo('students.id_cards.manage')) {
            return Response::deny();
        }

        return $user->schools()
            ->where('schools.id', $schoolId)
            ->wherePivot('status', 'active')
            ->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->update($user, $student);
    }

    private function isAssignedTeacher(User $user, Student $student): bool
    {
        $teacher = $user->teacherProfile;
        $activeMember = $teacher !== null && $user->schools()
            ->where('schools.id', $student->school_id)
            ->wherePivot('status', 'active')
            ->exists();

        if (! $user->hasRole('teacher') || $teacher?->status !== 'active' || ! $activeMember) {
            return false;
        }

        if ((int) $teacher->school_id !== (int) $student->school_id) {
            return false;
        }

        return $teacher->assignments()
            ->whereHas('teacher', function (Builder $teacherQuery) use ($student): void {
                $teacherQuery->where('school_id', $student->school_id);
            })
            ->whereHas('classSubject.section.enrollments', function (Builder $query) use ($student): void {
                $query->where('student_id', $student->id);
            })
            ->exists();
    }

    private function isLinkedStudentOrParent(User $user, Student $student): bool
    {
        if ($user->hasRole('student') && (int) $student->user_id === (int) $user->id) {
            return true;
        }

        return $user->hasRole('parent')
            && $user->parentProfile?->students()->whereKey($student->id)->exists() === true;
    }

    private function schoolRoleCanAccess(
        User $user,
        Student $student,
        string $role,
        string $permission,
        ?int $schoolId = null,
    ): Response {
        if (! $user->hasRole($role) || ! $user->hasPermissionTo($permission)) {
            return Response::deny();
        }

        return $user->schools()
            ->where('schools.id', $schoolId ?? $student->school_id)
            ->wherePivot('status', 'active')
            ->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
