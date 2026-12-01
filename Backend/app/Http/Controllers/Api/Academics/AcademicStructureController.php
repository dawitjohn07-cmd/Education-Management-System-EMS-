<?php

namespace App\Http\Controllers\Api\Academics;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicStructureController extends Controller
{
    public function transferOptions(School $school, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo('students.transfer'), 403);
        $assignedSchoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($assignedSchoolIds->count() === 1 && (int) $assignedSchoolIds->first() !== (int) $school->id, 404);

        return response()->json(['data' => [
            'school' => ['id' => $school->id, 'name' => $school->name],
            'academic_years' => AcademicYear::query()->where('school_id', $school->id)->where('status', 'active')
                ->orderByDesc('starts_on')->get(['id', 'name', 'is_current', 'status']),
            'grade_levels' => GradeLevel::query()->where('school_id', $school->id)->orderBy('sequence')->get(['id', 'name', 'sequence']),
            'classes' => SchoolClass::query()
                ->whereHas('gradeLevel', fn (Builder $query) => $query->where('school_id', $school->id))
                ->whereHas('academicYear', fn (Builder $query) => $query->where('school_id', $school->id)->where('status', 'active'))
                ->with(['gradeLevel:id,name,sequence,school_id', 'academicYear:id,name,school_id', 'sections:id,school_class_id,name,capacity'])
                ->orderBy('name')->get(),
        ]]);
    }

    public function options(School $school, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeSchoolSetup($user, $school);

        return response()->json(['data' => [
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
                ->with(['gradeLevel:id,name,sequence,school_id', 'academicYear:id,name,school_id', 'sections:id,school_class_id,name,capacity'])
                ->orderBy('name')->get(),
            'class_subjects' => ClassSubject::query()
                ->whereHas('section.schoolClass.gradeLevel', fn (Builder $query) => $query->where('school_id', $school->id))
                ->with([
                    'section:id,school_class_id,name',
                    'subject:id,name,code',
                    'teacherAssignments:id,teacher_id,class_subject_id',
                    'teacherAssignments.teacher:id,first_name,last_name,employee_number,status',
                ])
                ->get(['id', 'section_id', 'subject_id']),
        ]]);
    }

    public function createClass(School $school, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeSchoolSetup($user, $school);
        $validated = $request->validate([
            'grade_level_id' => ['required', 'integer', Rule::exists('grade_levels', 'id')->where('school_id', $school->id)],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $schoolClass = SchoolClass::query()->create($validated);

        return response()->json(['data' => $schoolClass->load(['gradeLevel', 'academicYear'])], 201);
    }

    public function createSection(SchoolClass $schoolClass, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $schoolClass->loadMissing('gradeLevel');
        $school = School::query()->findOrFail($schoolClass->gradeLevel->school_id);
        $this->authorizeSchoolSetup($user, $school);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('sections', 'name')->where('school_class_id', $schoolClass->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        return response()->json(['data' => $schoolClass->sections()->create($validated)], 201);
    }

    public function assignSubject(Section $section, Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $section->loadMissing('schoolClass.gradeLevel');
        $school = School::query()->findOrFail($section->schoolClass->gradeLevel->school_id);
        $this->authorizeSchoolSetup($user, $school);
        $validated = $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('school_id', $school->id)],
            'teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')->where('school_id', $school->id)->where('status', 'active')],
        ]);
        $classSubject = DB::transaction(function () use ($section, $validated): ClassSubject {
            $classSubject = ClassSubject::query()->firstOrCreate([
                'section_id' => $section->id,
                'subject_id' => $validated['subject_id'],
            ]);
            if (isset($validated['teacher_id'])) {
                TeacherAssignment::query()->firstOrCreate([
                    'teacher_id' => $validated['teacher_id'],
                    'class_subject_id' => $classSubject->id,
                ]);
            }

            return $classSubject->load(['subject', 'section', 'teacherAssignments.teacher']);
        });

        return response()->json(['data' => $classSubject], 201);
    }

    private function authorizeSchoolSetup(User $user, School $school): void
    {
        $allowedRole = $user->hasRole('record_officer') || $user->hasRole('director');
        $activeMember = $user->schools()->where('schools.id', $school->id)->wherePivot('status', 'active')->exists();

        abort_unless(
            $allowedRole && $activeMember && $user->hasPermissionTo('academics.manage'),
            403,
        );
    }
}
