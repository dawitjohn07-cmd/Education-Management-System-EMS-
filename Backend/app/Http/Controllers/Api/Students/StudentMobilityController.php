<?php

namespace App\Http\Controllers\Api\Students;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentMobilityRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentMobilityController extends Controller
{
    public function promote(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeMobility($user, $student, 'students.promote');
        $validated = $request->validate([
            'from_enrollment_id' => ['required', 'integer', Rule::exists('student_enrollments', 'id')->where('student_id', $student->id)->where('status', 'active')],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'effective_on' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $source = StudentEnrollment::query()->with(['schoolClass.gradeLevel', 'academicYear'])->findOrFail($validated['from_enrollment_id']);
        $target = $this->validateDestination((int) $student->school_id, $validated);
        if ((int) $target['class']->gradeLevel->sequence <= (int) $source->schoolClass->gradeLevel->sequence) {
            throw ValidationException::withMessages(['school_class_id' => 'A promotion must move the student to a higher grade level.']);
        }
        if ((int) $target['year']->starts_on->format('Ymd') <= (int) $source->academicYear->starts_on->format('Ymd')) {
            throw ValidationException::withMessages(['academic_year_id' => 'A promotion must use a later academic year.']);
        }

        $mobility = DB::transaction(function () use ($student, $source, $target, $validated, $user): StudentMobilityRequest {
            if ($student->enrollments()->where('academic_year_id', $target['year']->id)->exists()) {
                throw ValidationException::withMessages(['academic_year_id' => 'The student already has an enrollment for that year.']);
            }
            $enrollment = $student->enrollments()->create([
                'academic_year_id' => $target['year']->id,
                'school_class_id' => $target['class']->id,
                'section_id' => $target['section']->id,
                'enrolled_on' => $validated['effective_on'],
                'status' => 'active',
            ]);
            $source->forceFill(['status' => 'completed'])->save();

            return StudentMobilityRequest::query()->create([
                'student_id' => $student->id,
                'from_enrollment_id' => $source->id,
                'to_enrollment_id' => $enrollment->id,
                'from_school_id' => $student->school_id,
                'to_school_id' => $student->school_id,
                'to_academic_year_id' => $target['year']->id,
                'to_school_class_id' => $target['class']->id,
                'to_section_id' => $target['section']->id,
                'requested_by' => $user->id,
                'reviewed_by' => $user->id,
                'type' => 'promotion',
                'status' => 'approved',
                'effective_on' => $validated['effective_on'],
                'reason' => $validated['reason'] ?? null,
                'reviewed_at' => now(),
            ]);
        });

        return response()->json(['data' => $mobility->load(['student', 'fromEnrollment.schoolClass', 'toEnrollment.schoolClass', 'requester', 'reviewer'])], 201);
    }

    public function requestTransfer(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeMobility($user, $student, 'students.transfer');
        $validated = $request->validate([
            'to_school_id' => ['required', 'integer', 'exists:schools,id', Rule::notIn([(int) $student->school_id])],
            'from_enrollment_id' => ['required', 'integer', Rule::exists('student_enrollments', 'id')->where('student_id', $student->id)->where('status', 'active')],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'effective_on' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $destinationSchoolId = (int) $validated['to_school_id'];
        $this->validateDestination($destinationSchoolId, $validated);
        $source = StudentEnrollment::query()->whereKey($validated['from_enrollment_id'])->firstOrFail();
        $hasPending = StudentMobilityRequest::query()->where('from_enrollment_id', $source->id)->where('status', 'pending')->exists();
        if ($hasPending) {
            throw ValidationException::withMessages(['from_enrollment_id' => 'This enrollment already has a pending mobility request.']);
        }

        $mobility = StudentMobilityRequest::query()->create([
            'student_id' => $student->id,
            'from_enrollment_id' => $source->id,
            'from_school_id' => $student->school_id,
            'to_school_id' => $destinationSchoolId,
            'to_academic_year_id' => $validated['academic_year_id'],
            'to_school_class_id' => $validated['school_class_id'],
            'to_section_id' => $validated['section_id'],
            'requested_by' => $user->id,
            'type' => 'transfer',
            'status' => 'pending',
            'effective_on' => $validated['effective_on'],
            'reason' => $validated['reason'],
        ]);

        return response()->json(['data' => $mobility->load(['student', 'fromEnrollment.schoolClass', 'requester', 'fromSchool', 'toSchool'])], 201);
    }

    public function reviewTransfer(Request $request, StudentMobilityRequest $mobility): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($mobility->type === 'transfer' && $mobility->status === 'pending', 404);
        abort_unless($user->hasRole('director') && $user->hasPermissionTo('students.transfer.review'), 403);
        abort_unless($user->schools()->whereKey($mobility->from_school_id)->wherePivot('status', 'active')->exists(), 404);
        $validated = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'review_note' => ['nullable', 'string', 'max:2000']]);

        $mobility = DB::transaction(function () use ($mobility, $validated, $user): StudentMobilityRequest {
            $locked = StudentMobilityRequest::query()->whereKey($mobility->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 409);
            if ($validated['decision'] === 'approved') {
                $student = Student::query()->whereKey($locked->student_id)->lockForUpdate()->firstOrFail();
                $source = StudentEnrollment::query()->whereKey($locked->from_enrollment_id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $student->school_id === (int) $locked->from_school_id && $source->status === 'active', 409);
                if ($student->enrollments()->where('academic_year_id', $locked->to_academic_year_id)->exists()) {
                    throw ValidationException::withMessages(['decision' => 'The student already has an enrollment for the destination year.']);
                }
                $source->forceFill(['status' => 'transferred'])->save();
                $newEnrollment = $student->enrollments()->create([
                    'academic_year_id' => $locked->to_academic_year_id,
                    'school_class_id' => $locked->to_school_class_id,
                    'section_id' => $locked->to_section_id,
                    'enrolled_on' => $locked->effective_on,
                    'status' => 'active',
                ]);
                $student->forceFill(['school_id' => $locked->to_school_id, 'status' => 'active'])->save();
                $locked->to_enrollment_id = $newEnrollment->id;
            }
            $locked->forceFill([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ])->save();

            return $locked;
        });

        return response()->json(['data' => $mobility->load(['student', 'fromEnrollment.schoolClass', 'toEnrollment.schoolClass', 'requester', 'reviewer', 'fromSchool', 'toSchool'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $canManage = $user->hasRole('record_officer') && $user->hasPermissionTo('students.transfer');
        $canReview = $user->hasRole('director') && $user->hasPermissionTo('students.transfer.review');
        abort_unless($canManage || $canReview, 403);
        $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');
        $requests = StudentMobilityRequest::query()
            ->where(function ($query) use ($schoolIds): void {
                $query->whereIn('from_school_id', $schoolIds)->orWhereIn('to_school_id', $schoolIds);
            })
            ->with(['student', 'fromSchool', 'toSchool', 'requester', 'reviewer'])
            ->latest()->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return response()->json($requests);
    }

    public function transferDestinations(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo('students.transfer'), 403);
        $schoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($schoolIds->count() === 1, 403);

        return response()->json(['data' => School::query()
            ->where('id', '<>', $schoolIds->first())
            ->orderBy('name')
            ->get(['id', 'name'])]);
    }

    /** @param array<string, mixed> $validated @return array{year: AcademicYear, class: SchoolClass, section: Section} */
    private function validateDestination(int $schoolId, array $validated): array
    {
        $year = AcademicYear::query()->whereKey($validated['academic_year_id'])->where('school_id', $schoolId)->first();
        $class = SchoolClass::query()->with('gradeLevel')->whereKey($validated['school_class_id'])->first();
        $section = Section::query()->whereKey($validated['section_id'])->where('school_class_id', $validated['school_class_id'])->first();
        if ($year === null || $class === null || $section === null
            || (int) $class->academic_year_id !== (int) $year->id
            || (int) $class->gradeLevel->school_id !== $schoolId) {
            throw ValidationException::withMessages(['section_id' => 'The destination class, section, year, and school must match.']);
        }

        return ['year' => $year, 'class' => $class, 'section' => $section];
    }

    private function authorizeMobility(User $user, Student $student, string $permission): void
    {
        Gate::authorize('view', $student);
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo($permission), 403);
        abort_unless($user->schools()->whereKey($student->school_id)->wherePivot('status', 'active')->exists(), 404);
    }
}
