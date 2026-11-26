<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\AssessmentMarkCorrection;
use App\Models\GradingScale;
use App\Models\School;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return ($user->hasRole('teacher') && $user->hasPermissionTo('assessments.manage'))
            || (($user->hasRole('director') || $user->hasRole('record_officer'))
                && $user->hasPermissionTo('results.view'))
            || ($user->hasRole('education_officer') && $user->hasPermissionTo('results.view'));
    }

    public function view(User $user, Assessment $assessment): Response
    {
        if ($this->isAssignedTeacher($user, $assessment)) {
            return Response::allow();
        }

        if (
            $user->roles()->whereIn('name', ['director', 'record_officer'])->exists()
            && $user->hasPermissionTo('results.view')
        ) {
            $isSchoolMember = $this->belongsToSchool($user, (int) $assessment->school_id);

            return $isSchoolMember ? Response::allow() : Response::denyAsNotFound();
        }

        if (! $user->hasRole('education_officer') || ! $user->hasPermissionTo('results.view')) {
            return Response::denyAsNotFound();
        }

        return $this->educationOfficerCanAccessSchool($user, (int) $assessment->school_id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user, Section $section, Subject $subject): Response
    {
        if (! $user->hasRole('teacher') || ! $user->hasPermissionTo('assessments.manage')) {
            return Response::deny();
        }

        $section->loadMissing(['schoolClass.gradeLevel', 'schoolClass.academicYear']);
        $schoolId = (int) $section->schoolClass->gradeLevel->school_id;
        $teacher = $user->teacherProfile;

        if (
            $schoolId !== (int) $section->schoolClass->academicYear->school_id
            || $schoolId !== (int) $subject->school_id
        ) {
            return Response::denyAsNotFound();
        }

        if (! $this->belongsToSchool($user, $schoolId)) {
            return Response::denyAsNotFound();
        }

        if ($teacher === null || $teacher->status !== 'active' || (int) $teacher->school_id !== $schoolId) {
            return Response::denyAsNotFound();
        }

        $isAssigned = $teacher->assignments()
            ->whereHas('classSubject', function ($query) use ($section, $subject): void {
                $query->where('section_id', $section->id)->where('subject_id', $subject->id);
            })
            ->exists();

        return $isAssigned ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        return $assessment->status === 'draft' && $this->isAssignedTeacher($user, $assessment);
    }

    public function delete(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        return $assessment->status === 'draft'
            && $this->isAssignedTeacher($user, $assessment)
            && ! $assessment->marks()->exists();
    }

    public function activate(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        return $assessment->status === 'draft' && $this->isAssignedTeacher($user, $assessment);
    }

    public function close(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        return $assessment->status === 'open'
            && in_array($assessment->resultBatch?->status, ['submitted', 'approved', 'published'], true)
            && $this->isAssignedTeacher($user, $assessment);
    }

    public function manageMarks(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        $batch = $assessment->resultBatch;
        $batchCanEdit = $batch === null || in_array($batch->status, ['draft', 'rejected'], true);
        $deadlineHasPassed = $assessment->submission_deadline !== null
            && $assessment->submission_deadline->isPast();

        return $assessment->status === 'open'
            && ! $deadlineHasPassed
            && $batchCanEdit
            && $this->isAssignedTeacher($user, $assessment)
            && $user->hasPermissionTo('results.manage');
    }

    public function submitMarks(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        $batch = $assessment->resultBatch;

        return $assessment->status === 'open'
            && ($batch === null || in_array($batch->status, ['draft', 'rejected'], true))
            && $this->isAssignedTeacher($user, $assessment)
            && $user->hasPermissionTo('results.manage');
    }

    public function reviewResults(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->belongsToSchool($user, (int) $assessment->school_id)) {
            return Response::denyAsNotFound();
        }

        return $user->hasRole('director')
            && $user->hasPermissionTo('results.approve')
            && $assessment->resultBatch?->status === 'submitted';
    }

    public function publishResults(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->belongsToSchool($user, (int) $assessment->school_id)) {
            return Response::denyAsNotFound();
        }

        return $user->hasRole('director')
            && $user->hasPermissionTo('results.publish')
            && $assessment->resultBatch?->status === 'approved';
    }

    public function requestCorrection(User $user, Assessment $assessment): bool|Response
    {
        if (! $this->view($user, $assessment)->allowed()) {
            return Response::denyAsNotFound();
        }

        return in_array($assessment->resultBatch?->status, ['approved', 'published'], true)
            && $this->isAssignedTeacher($user, $assessment)
            && $user->hasPermissionTo('results.manage');
    }

    public function reviewCorrection(User $user, AssessmentMarkCorrection $correction): bool|Response
    {
        $assessment = $correction->assessmentMark->assessment;

        if (! $this->belongsToSchool($user, (int) $assessment->school_id)) {
            return Response::denyAsNotFound();
        }

        return $correction->status === 'pending'
            && $user->hasRole('director')
            && $user->hasPermissionTo('results.approve')
            && $user->hasPermissionTo('results.correct');
    }

    public function manageGradingScales(User $user, int $schoolId): Response
    {
        if (! $this->belongsToSchool($user, $schoolId)) {
            return Response::denyAsNotFound();
        }

        $authorizedRole = $user->hasRole('director') || $user->hasRole('record_officer');

        return $authorizedRole && $user->hasPermissionTo('grading.manage')
            ? Response::allow()
            : Response::deny();
    }

    public function viewReports(User $user, int $schoolId): Response
    {
        if ($user->hasRole('education_officer')) {
            return $user->hasPermissionTo('reports.view_region')
                && $this->educationOfficerCanAccessSchool($user, $schoolId)
                ? Response::allow()
                : Response::denyAsNotFound();
        }

        if (! $this->belongsToSchool($user, $schoolId)) {
            return Response::denyAsNotFound();
        }

        return ($user->hasRole('record_officer') || $user->hasRole('director'))
            && $user->hasPermissionTo('reports.view_school')
            ? Response::allow()
            : Response::deny();
    }

    private function isAssignedTeacher(User $user, Assessment $assessment): bool
    {
        if (! $user->hasRole('teacher') || ! $user->hasPermissionTo('assessments.manage')) {
            return false;
        }

        $teacher = $user->teacherProfile;

        if (
            $teacher === null
            || $teacher->status !== 'active'
            || (int) $teacher->id !== (int) $assessment->teacher_id
            || (int) $teacher->school_id !== (int) $assessment->school_id
            || ! $this->belongsToSchool($user, (int) $assessment->school_id)
        ) {
            return false;
        }

        return $teacher->assignments()
            ->whereHas('classSubject', function ($query) use ($assessment): void {
                $query->where('section_id', $assessment->section_id)
                    ->where('subject_id', $assessment->subject_id);
            })
            ->exists();
    }

    private function belongsToSchool(User $user, int $schoolId): bool
    {
        return $user->schools()
            ->where('schools.id', $schoolId)
            ->wherePivot('status', 'active')
            ->exists();
    }

    private function educationOfficerCanAccessSchool(User $user, int $schoolId): bool
    {
        $officer = $user->educationOfficerProfile;
        $school = School::query()->with('region')->find($schoolId);

        return $officer !== null && $school !== null && $officer->canAccessSchool($school);
    }
}
