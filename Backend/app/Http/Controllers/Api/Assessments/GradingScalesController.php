<?php

namespace App\Http\Controllers\Api\Assessments;

use App\Http\Controllers\Controller;
use App\Http\Resources\Assessments\GradingScaleResource;
use App\Models\GradingScale;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class GradingScalesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $schoolId = $request->validate(['school_id' => ['required', 'integer', 'exists:schools,id']])['school_id'];
        Gate::authorize('manageGradingScales', [\App\Models\Assessment::class, (int) $schoolId]);

        return response()->json(['data' => GradingScaleResource::collection(
            GradingScale::query()->where('school_id', $schoolId)->with('items')->orderBy('name')->get(),
        )]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:120', Rule::unique('grading_scales', 'name')->where('school_id', $request->input('school_id'))],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.grade' => ['required', 'string', 'max:20', 'distinct'],
            'items.*.minimum_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.maximum_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.grade_point' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
        ]);
        Gate::authorize('manageGradingScales', [\App\Models\Assessment::class, (int) $validated['school_id']]);
        $this->assertNoOverlaps($validated['items']);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $scale = DB::transaction(function () use ($validated, $user): GradingScale {
            if (($validated['is_active'] ?? false) === true) {
                \App\Models\School::query()->whereKey($validated['school_id'])->lockForUpdate()->firstOrFail();
                GradingScale::query()->where('school_id', $validated['school_id'])->update(['is_active' => false]);
            }
            $scale = GradingScale::query()->create([
                'school_id' => $validated['school_id'],
                'created_by' => $user->id,
                'name' => $validated['name'],
                'is_active' => $validated['is_active'] ?? false,
            ]);
            foreach ($validated['items'] as $index => $item) {
                $scale->items()->create($item + ['sort_order' => $index]);
            }

            return $scale->load('items');
        });

        return (new GradingScaleResource($scale))->response()->setStatusCode(201);
    }

    public function activate(Request $request, GradingScale $gradingScale): GradingScaleResource
    {
        Gate::authorize('manageGradingScales', [\App\Models\Assessment::class, (int) $gradingScale->school_id]);
        DB::transaction(function () use ($gradingScale): void {
            \App\Models\School::query()->whereKey($gradingScale->school_id)->lockForUpdate()->firstOrFail();
            GradingScale::query()->where('school_id', $gradingScale->school_id)->update(['is_active' => false]);
            $gradingScale->forceFill(['is_active' => true])->save();
        });

        return new GradingScaleResource($gradingScale->fresh()->load('items'));
    }

    /** @param array<int, array<string, mixed>> $items */
    private function assertNoOverlaps(array $items): void
    {
        foreach ($items as $index => $item) {
            if ((float) $item['minimum_percent'] >= (float) $item['maximum_percent']) {
                throw ValidationException::withMessages(["items.{$index}.maximum_percent" => 'Maximum percentage must exceed minimum percentage.']);
            }
            foreach ($items as $otherIndex => $other) {
                if ($otherIndex <= $index) {
                    continue;
                }
                if ((float) $item['minimum_percent'] <= (float) $other['maximum_percent']
                    && (float) $other['minimum_percent'] <= (float) $item['maximum_percent']) {
                    throw ValidationException::withMessages(["items.{$otherIndex}.minimum_percent" => 'Grade ranges cannot overlap.']);
                }
            }
        }
    }
}
