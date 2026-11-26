<?php

namespace App\Policies;

use App\Models\AttendanceSession;
use App\Models\Section;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\DB;

class AttendanceSessionPolicy
{
    public function record(User $user, Section $section): Response
    {
        if (! $user->hasRole('record_officer') && ! $user->hasRole('teacher')) {
            return Response::deny();
        }

        $section->loadMissing(['schoolClass.gradeLevel', 'schoolClass.academicYear']);
        $schoolId = (int) $section->schoolClass->gradeLevel->school_id;

        if ($schoolId !== (int) $section->schoolClass->academicYear->school_id) {
            return Response::denyAsNotFound();
        }

        if ($user->hasRole('record_officer') && $this->belongsToSchoolId($user, $schoolId)) {
            return Response::allow();
        }

        $teacherIsAssigned = $user->hasRole('teacher')
            && $user->schools()
                ->where('schools.id', $schoolId)
                ->wherePivot('status', 'active')
                ->exists()
            && DB::table('teacher_assignments')
                ->join('teachers', 'teachers.id', '=', 'teacher_assignments.teacher_id')
                ->join('class_subjects', 'class_subjects.id', '=', 'teacher_assignments.class_subject_id')
                ->where('teachers.user_id', $user->id)
                ->where('teachers.school_id', $schoolId)
                ->where('class_subjects.section_id', $section->id)
                ->exists();

        return $teacherIsAssigned ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAny(User $user): bool
    {
        return $user->roles()->whereIn('name', [
            'teacher',
            'record_officer',
            'director',
            'education_officer',
        ])->exists();
    }

    public function view(User $user, AttendanceSession $attendanceSession): Response
    {
        if ($this->isAssignedTeacher($user, $attendanceSession)) {
            return Response::allow();
        }

        if ($user->roles()->whereIn('name', ['record_officer', 'director'])->exists()) {
            $isSchoolMember = $user->schools()
                ->where('schools.id', $attendanceSession->school_id)
                ->wherePivot('status', 'active')
                ->exists();

            return $isSchoolMember ? Response::allow() : Response::denyAsNotFound();
        }

        if (! $user->hasRole('education_officer')) {
            return Response::denyAsNotFound();
        }

        return ($user->educationOfficerProfile?->canAccessSchool($attendanceSession->school) ?? false)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function submit(User $user, AttendanceSession $attendanceSession): bool|Response
    {
        if (! $this->view($user, $attendanceSession)->allowed()) {
            return Response::denyAsNotFound();
        }

        if ($attendanceSession->status !== 'draft') {
            return false;
        }

        return $this->isAssignedTeacher($user, $attendanceSession)
            || ($user->hasRole('record_officer') && $this->belongsToSchool($user, $attendanceSession));
    }

    public function update(User $user, AttendanceSession $attendanceSession): bool|Response
    {
        if (! $this->view($user, $attendanceSession)->allowed()) {
            return Response::denyAsNotFound();
        }

        return $attendanceSession->status === 'draft'
            && ($this->isAssignedTeacher($user, $attendanceSession)
                || ($user->hasRole('record_officer') && $this->belongsToSchool($user, $attendanceSession)));
    }

    public function review(User $user, AttendanceSession $attendanceSession): bool|Response
    {
        if (! $this->view($user, $attendanceSession)->allowed()) {
            return Response::denyAsNotFound();
        }

        return $attendanceSession->status === 'submitted'
            && $user->hasRole('director')
            && $user->hasPermissionTo('attendance.review')
            && $this->belongsToSchool($user, $attendanceSession);
    }

    private function isAssignedTeacher(User $user, AttendanceSession $attendanceSession): bool
    {
        if (! $user->hasRole('teacher')) {
            return false;
        }

        return $user->schools()
                ->where('schools.id', $attendanceSession->school_id)
                ->wherePivot('status', 'active')
                ->exists()
            && DB::table('teacher_assignments')
                ->join('teachers', 'teachers.id', '=', 'teacher_assignments.teacher_id')
                ->join('class_subjects', 'class_subjects.id', '=', 'teacher_assignments.class_subject_id')
                ->where('teachers.user_id', $user->id)
                ->where('teachers.school_id', $attendanceSession->school_id)
                ->where('class_subjects.section_id', $attendanceSession->section_id)
                ->exists();
    }

    private function belongsToSchool(User $user, AttendanceSession $attendanceSession): bool
    {
        return $this->belongsToSchoolId($user, $attendanceSession->school_id);
    }

    private function belongsToSchoolId(User $user, int $schoolId): bool
    {
        return $user->schools()
            ->where('schools.id', $schoolId)
            ->wherePivot('status', 'active')
            ->exists();
    }
}
