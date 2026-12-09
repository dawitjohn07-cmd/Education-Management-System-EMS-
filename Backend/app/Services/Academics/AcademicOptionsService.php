<?php

namespace App\Services\Academics;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;

class AcademicOptionsService
{
    /** @return array<string, mixed> */
    public function forSchool(School $school): array
    {
        return [
            'school' => ['id' => $school->id, 'name' => $school->name],
            'academic_years' => AcademicYear::query()->where('school_id', $school->id)
                ->with('terms:id,academic_year_id,name,sequence,starts_on,ends_on,status')
                ->orderByDesc('starts_on')->get(['id', 'name', 'starts_on', 'ends_on', 'is_current', 'status']),
            'grade_levels' => GradeLevel::query()->where('school_id', $school->id)->orderBy('sequence')->get(['id', 'name', 'sequence']),
            'subjects' => Subject::query()->where('school_id', $school->id)->orderBy('name')->get(['id', 'name', 'code']),
            'teachers' => Teacher::query()->where('school_id', $school->id)->where('status', 'active')
                ->orderBy('last_name')->orderBy('first_name')->get(['id', 'employee_number', 'first_name', 'last_name']),
            'classes' => SchoolClass::query()
                ->whereHas('gradeLevel', fn (Builder $query) => $query->where('school_id', $school->id))
                ->whereHas('academicYear', fn (Builder $query) => $query->where('school_id', $school->id))
                ->with([
                    'gradeLevel:id,name,sequence,school_id',
                    'academicYear:id,name,school_id',
                    'sections' => fn ($sectionQuery) => $sectionQuery
                        ->select(['id', 'school_class_id', 'name', 'capacity'])
                        ->withCount(['enrollments as active_students_count' => fn (Builder $enrollmentQuery) => $enrollmentQuery->where('status', 'active')]),
                ])
                ->orderBy('name')->get(),
            'class_subjects' => ClassSubject::query()
                ->whereHas('section.schoolClass.gradeLevel', fn (Builder $query) => $query->where('school_id', $school->id))
                ->whereHas('section.schoolClass.academicYear', fn (Builder $query) => $query->where('school_id', $school->id))
                ->with([
                    'section:id,school_class_id,name',
                    'subject:id,name,code',
                    'teacherAssignments:id,teacher_id,class_subject_id',
                    'teacherAssignments.teacher:id,first_name,last_name,employee_number,status',
                ])
                ->get(['id', 'section_id', 'subject_id']),
        ];
    }
}
