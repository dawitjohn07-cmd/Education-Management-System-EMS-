<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\StudentEnrollment;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssessmentOptionsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewAny', Assessment::class);

        $teacher = $user->teacherProfile;

        if (! $user->hasRole('teacher') || $teacher === null) {
            return response()->json(['data' => ['assignments' => [], 'assessment_types' => $this->commonTypes()]]);
        }

        $hasActiveMembership = $user->schools()
            ->where('schools.id', $teacher->school_id)
            ->wherePivot('status', 'active')
            ->exists();

        if (! $hasActiveMembership || $teacher->status !== 'active') {
            return response()->json(['data' => ['assignments' => [], 'assessment_types' => $this->commonTypes()]]);
        }

        $teacherAssignments = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->whereHas('classSubject.section.schoolClass', function (Builder $query) use ($teacher): void {
                $query->whereHas('gradeLevel', fn (Builder $gradeQuery) => $gradeQuery
                    ->where('school_id', $teacher->school_id))
                    ->whereHas('academicYear', fn (Builder $yearQuery) => $yearQuery
                        ->where('school_id', $teacher->school_id));
            })
            ->whereHas('classSubject.subject', fn (Builder $query) => $query
                ->where('school_id', $teacher->school_id))
            ->with([
                'classSubject.section.schoolClass.gradeLevel',
                'classSubject.section.schoolClass.academicYear.terms' => fn (HasMany $query) => $query
                    ->orderBy('sequence'),
                'classSubject.subject',
            ])
            ->get();

        $sectionIds = $teacherAssignments
            ->map(fn (TeacherAssignment $assignment): int => (int) $assignment->classSubject->section_id)
            ->unique()
            ->values();

        $activeStudentCounts = [];
        if ($sectionIds->isNotEmpty()) {
            $enrollmentRows = StudentEnrollment::query()
                ->select([
                    'student_enrollments.section_id',
                    'student_enrollments.school_class_id',
                    'student_enrollments.academic_year_id',
                ])
                ->join('students', 'students.id', '=', 'student_enrollments.student_id')
                ->whereNull('students.deleted_at')
                ->where('students.school_id', $teacher->school_id)
                ->where('student_enrollments.status', 'active')
                ->whereIn('student_enrollments.section_id', $sectionIds)
                ->get();

            foreach ($enrollmentRows as $row) {
                $scopeKey = implode(':', [
                    (int) $row->section_id,
                    (int) $row->school_class_id,
                    (int) $row->academic_year_id,
                ]);
                $activeStudentCounts[$scopeKey] = ($activeStudentCounts[$scopeKey] ?? 0) + 1;
            }
        }

        $assignments = $teacherAssignments
            ->map(function (TeacherAssignment $assignment) use ($activeStudentCounts): array {
                $classSubject = $assignment->classSubject;
                $section = $classSubject->section;
                $schoolClass = $section->schoolClass;
                $scopeKey = implode(':', [
                    (int) $section->id,
                    (int) $schoolClass->id,
                    (int) $schoolClass->academicYear->id,
                ]);

                return [
                    'teacher_assignment_id' => $assignment->id,
                    'class_subject_id' => $classSubject->id,
                    'section_id' => $section->id,
                    'section' => $section->name,
                    'school_class_id' => $schoolClass->id,
                    'school_class' => $schoolClass->name,
                    'grade' => $schoolClass->gradeLevel->name,
                    'school_id' => $schoolClass->gradeLevel->school_id,
                    'academic_year_id' => $schoolClass->academicYear->id,
                    'academic_year' => $schoolClass->academicYear->name,
                    'academic_year_is_current' => (bool) $schoolClass->academicYear->is_current,
                    'active_student_count' => $activeStudentCounts[$scopeKey] ?? 0,
                    'subject_id' => $classSubject->subject->id,
                    'subject' => $classSubject->subject->name,
                    'subject_code' => $classSubject->subject->code,
                    'terms' => $schoolClass->academicYear->terms->map(fn ($term): array => [
                        'id' => $term->id,
                        'name' => $term->name,
                        'sequence' => $term->sequence,
                    ])->all(),
                ];
            })
            ->values();

        return response()->json(['data' => [
            'assignments' => $assignments,
            'assessment_types' => $this->commonTypes(),
        ]]);
    }

    /** @return list<string> */
    private function commonTypes(): array
    {
        return [
            'Quiz',
            'Assignment',
            'Test',
            'Midterm examination',
            'Final examination',
            'Project',
            'Practical examination',
        ];
    }
}
