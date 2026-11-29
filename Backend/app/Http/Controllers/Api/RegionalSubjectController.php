<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EducationOfficer;
use App\Models\RegionalReportingAuditEvent;
use App\Models\RegionalSubject;
use App\Models\School;
use App\Models\SchoolSubjectRegionalSubject;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RegionalSubjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user());
        Gate::authorize('viewAny', RegionalSubject::class);
        $officer = $user->educationOfficerProfile;
        $regions = $this->accessibleRegionIds($officer);
        $regionId = $request->integer('region_id') ?: null;
        if ($regionId !== null) {
            abort_unless($regions->contains($regionId), 404);
        }

        $subjects = RegionalSubject::query()->whereIn('region_id', $regions)
            ->when($regionId !== null, fn (Builder $query) => $query->where('region_id', $regionId))
            ->withCount('schoolMappings')->with('region:id,name')
            ->orderBy('region_id')->orderBy('name')->get();

        return response()->json(['data' => [
            'subjects' => $subjects->map(fn (RegionalSubject $subject): array => $this->catalogPayload($subject)),
            'can_manage' => $user->hasPermissionTo('regional_subjects.manage') && $regions->isNotEmpty(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user());
        $validated = $request->validate([
            'region_id' => ['required', 'integer', 'exists:regions,id'],
            'name' => ['required', 'string', 'max:255', Rule::unique('regional_subjects', 'name')
                ->where(fn ($query) => $query->where('region_id', $request->integer('region_id')))],
            'code' => ['required', 'string', 'max:255', Rule::unique('regional_subjects', 'code')
                ->where(fn ($query) => $query->where('region_id', $request->integer('region_id')))],
        ]);
        Gate::authorize('create', [RegionalSubject::class, (int) $validated['region_id']]);

        $subject = DB::transaction(function () use ($user, $validated): RegionalSubject {
            $subject = RegionalSubject::query()->create($validated + ['created_by' => $user->id, 'status' => 'active']);
            $this->audit($user, (int) $subject->region_id, 'regional_subject.created', null, $this->catalogSnapshot($subject));

            return $subject;
        });

        return response()->json(['data' => $this->catalogPayload($subject->load('region:id,name'))], 201);
    }

    public function update(Request $request, RegionalSubject $regionalSubject): JsonResponse
    {
        $user = $this->authorizeOfficer($request->user());
        Gate::authorize('update', $regionalSubject);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('regional_subjects', 'name')
                ->where(fn ($query) => $query->where('region_id', $regionalSubject->region_id))->ignore($regionalSubject->id)],
            'code' => ['required', 'string', 'max:255', Rule::unique('regional_subjects', 'code')
                ->where(fn ($query) => $query->where('region_id', $regionalSubject->region_id))->ignore($regionalSubject->id)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        DB::transaction(function () use ($user, $regionalSubject, $validated): void {
            $old = $this->catalogSnapshot($regionalSubject);
            if ($old !== ['regional_subject_id' => (int) $regionalSubject->id, 'name' => $validated['name'], 'code' => $validated['code'], 'status' => $validated['status']]) {
                abort_if($this->hasArchivedReportForRegionalSubject((int) $regionalSubject->id), 409, 'Regional subjects used by archived reports cannot be changed.');
            }
            $regionalSubject->update($validated);
            $action = match (true) {
                $old['status'] === 'active' && $validated['status'] === 'inactive' => 'regional_subject.deactivated',
                $old['status'] === 'inactive' && $validated['status'] === 'active' => 'regional_subject.activated',
                default => 'regional_subject.updated',
            };
            $this->audit($user, (int) $regionalSubject->region_id, $action, $old, $this->catalogSnapshot($regionalSubject));
        });

        return response()->json(['data' => $this->catalogPayload($regionalSubject->fresh()->load('region:id,name'))]);
    }

    public function mappingOptions(Request $request, School $school): JsonResponse
    {
        $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolSubject', [RegionalSubject::class, $school]);

        $subjects = Subject::query()->where('school_id', $school->id)
            ->with('regionalMapping.regionalSubject:id,region_id,name,code,status')
            ->orderBy('name')->get()->map(fn (Subject $subject): array => [
                'id' => (int) $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'regional_subject' => $subject->regionalMapping?->regionalSubject === null ? null : [
                    'id' => (int) $subject->regionalMapping->regionalSubject->id,
                    'name' => $subject->regionalMapping->regionalSubject->name,
                    'code' => $subject->regionalMapping->regionalSubject->code,
                    'status' => $subject->regionalMapping->regionalSubject->status,
                ],
            ]);
        $regionalSubjects = RegionalSubject::query()->where('region_id', $school->region_id)->where('status', 'active')
            ->orderBy('name')->get(['id', 'region_id', 'name', 'code']);

        return response()->json(['data' => [
            'school' => $school->only(['id', 'name', 'region_id']),
            'subjects' => $subjects,
            'regional_subjects' => $regionalSubjects,
        ]]);
    }

    public function mapSchoolSubject(Request $request, School $school, Subject $subject): JsonResponse
    {
        $user = $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolSubject', [RegionalSubject::class, $school]);
        $subject = Subject::query()->whereKey($subject->id)->where('school_id', $school->id)->firstOrFail();

        $requestedId = $request->integer('regional_subject_id');
        $target = $requestedId > 0 ? RegionalSubject::query()->find($requestedId) : null;
        if ($target !== null) {
            Gate::authorize('mapSchoolSubject', [RegionalSubject::class, $school, $target]);
        }
        $validated = $request->validate([
            'regional_subject_id' => ['required', 'integer', Rule::exists('regional_subjects', 'id')->where('status', 'active')],
        ]);
        $regionalSubject = RegionalSubject::query()->whereKey($validated['regional_subject_id'])->where('region_id', $school->region_id)
            ->where('status', 'active')->firstOrFail();

        $mapping = DB::transaction(function () use ($user, $school, $subject, $regionalSubject): SchoolSubjectRegionalSubject {
            $mapping = SchoolSubjectRegionalSubject::query()->where('subject_id', $subject->id)->lockForUpdate()->first();
            $old = $mapping === null ? null : $this->mappingSnapshot($mapping);
            $mappingChanges = $mapping === null || (int) $mapping->regional_subject_id !== (int) $regionalSubject->id;
            if ($mappingChanges) {
                abort_if($this->hasArchivedReportForSchool((int) $school->id), 409, 'Subjects for schools with archived regional reports cannot be remapped.');
            }
            $mapping ??= new SchoolSubjectRegionalSubject;
            $mapping->fill([
                'subject_id' => $subject->id,
                'school_id' => $school->id,
                'region_id' => $school->region_id,
                'regional_subject_id' => $regionalSubject->id,
                'mapped_by' => $user->id,
            ])->save();
            $this->audit($user, (int) $school->region_id, $old === null ? 'school_subject.mapped' : 'school_subject.remapped', $old,
                $this->mappingSnapshot($mapping), (int) $school->id);

            return $mapping;
        });

        return response()->json(['data' => $mapping->load(['subject', 'regionalSubject'])]);
    }

    public function removeSchoolSubjectMapping(Request $request, School $school, Subject $subject): JsonResponse
    {
        $user = $this->authorizeDirectorSchool($request->user(), $school);
        Gate::authorize('mapSchoolSubject', [RegionalSubject::class, $school]);
        Subject::query()->whereKey($subject->id)->where('school_id', $school->id)->firstOrFail();
        $mapping = SchoolSubjectRegionalSubject::query()->where('subject_id', $subject->id)->where('school_id', $school->id)->firstOrFail();

        DB::transaction(function () use ($user, $school, $mapping): void {
            abort_if($this->hasArchivedReportForSchool((int) $school->id), 409, 'Subjects for schools with archived regional reports cannot be unmapped.');
            $this->audit($user, (int) $school->region_id, 'school_subject.unmapped', $this->mappingSnapshot($mapping), null, (int) $school->id);
            $mapping->delete();
        });

        return response()->json(['message' => 'School subject mapping removed.']);
    }

    private function authorizeOfficer(mixed $candidate): User
    {
        abort_unless($candidate instanceof User && $candidate->hasRole('education_officer'), 403);
        abort_unless($candidate->hasPermissionTo('reports.view_region'), 403);
        abort_unless($candidate->educationOfficerProfile instanceof EducationOfficer, 403);

        return $candidate;
    }

    private function authorizeDirectorSchool(mixed $candidate, School $school): User
    {
        abort_unless($candidate instanceof User && $candidate->hasRole('director')
            && $candidate->hasPermissionTo('regional_subjects.map_school_subjects'), 403);
        abort_unless($candidate->schools()->whereKey($school->id)->wherePivot('status', 'active')->exists(), 404);

        return $candidate;
    }

    private function hasArchivedReportForSchool(int $schoolId): bool
    {
        return DB::table('school_term_reporting_periods as term_mappings')
            ->join('regional_reporting_periods as periods', 'periods.id', '=', 'term_mappings.regional_reporting_period_id')
            ->where('term_mappings.school_id', $schoolId)
            ->where('periods.status', 'archived')
            ->exists();
    }

    private function hasArchivedReportForRegionalSubject(int $regionalSubjectId): bool
    {
        return DB::table('school_subject_regional_subjects as subject_mappings')
            ->join('school_term_reporting_periods as term_mappings', 'term_mappings.school_id', '=', 'subject_mappings.school_id')
            ->join('regional_reporting_periods as periods', 'periods.id', '=', 'term_mappings.regional_reporting_period_id')
            ->where('subject_mappings.regional_subject_id', $regionalSubjectId)
            ->where('periods.status', 'archived')
            ->exists();
    }

    /** @return Collection<int, int> */
    private function accessibleRegionIds(EducationOfficer $officer): Collection
    {
        return match ($officer->access_level) {
            'global' => DB::table('regions')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id),
            'regional' => collect($officer->region_id === null ? [] : [(int) $officer->region_id]),
            'school' => collect($officer->school_id === null ? [] : [(int) School::query()->whereKey($officer->school_id)->value('region_id')])->filter(),
            default => collect(),
        };
    }

    /** @return array<string, mixed> */
    private function catalogSnapshot(RegionalSubject $subject): array
    {
        return ['regional_subject_id' => (int) $subject->id, 'name' => $subject->name, 'code' => $subject->code, 'status' => $subject->status];
    }

    /** @return array<string, mixed> */
    private function catalogPayload(RegionalSubject $subject): array
    {
        return [...$this->catalogSnapshot($subject), 'region_id' => (int) $subject->region_id,
            'school_mapping_count' => (int) ($subject->school_mappings_count ?? 0),
            'region' => $subject->relationLoaded('region') ? $subject->region?->only(['id', 'name']) : null];
    }

    /** @return array<string, mixed> */
    private function mappingSnapshot(SchoolSubjectRegionalSubject $mapping): array
    {
        $mapping->load(['subject', 'regionalSubject']);

        return ['subject_id' => (int) $mapping->subject_id, 'school_id' => (int) $mapping->school_id,
            'subject_name' => $mapping->subject->name, 'subject_code' => $mapping->subject->code,
            'region_id' => (int) $mapping->region_id, 'regional_subject_id' => (int) $mapping->regional_subject_id,
            'regional_subject_name' => $mapping->regionalSubject->name, 'regional_subject_code' => $mapping->regionalSubject->code];
    }

    /** @param array<string, mixed>|null $oldValues @param array<string, mixed>|null $newValues */
    private function audit(User $actor, int $regionId, string $action, ?array $oldValues, ?array $newValues, ?int $schoolId = null): void
    {
        RegionalReportingAuditEvent::query()->create([
            'actor_user_id' => $actor->id,
            'actor_label' => $actor->email,
            'action' => $action,
            'region_id' => $regionId,
            'school_id' => $schoolId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
