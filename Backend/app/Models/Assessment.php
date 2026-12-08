<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'school_id',
    'academic_year_id',
    'term_id',
    'school_class_id',
    'section_id',
    'subject_id',
    'teacher_id',
    'created_by',
    'title',
    'type',
    'description',
    'instructions',
    'attachment_original_name',
    'attachment_storage_path',
    'attachment_mime_type',
    'attachment_size_bytes',
    'maximum_marks',
    'assessment_date',
    'submission_deadline',
    'status',
])]
class Assessment extends Model
{
    use HasFactory, SoftDeletes;

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $hasVisibilityScope = false;

        return $query->where(function (Builder $assessmentQuery) use ($user, &$hasVisibilityScope): void {
            $teacherId = $user->teacherProfile?->id;

            if ($user->hasRole('teacher') && $teacherId !== null) {
                $assessmentQuery->orWhere(function (Builder $teacherQuery) use ($teacherId, $user): void {
                    $teacherQuery
                        ->where('assessments.teacher_id', $teacherId)
                        ->where('assessments.school_id', $user->teacherProfile->school_id)
                        ->whereHas('teacher', fn (Builder $profileQuery) => $profileQuery->where('status', 'active'))
                        ->whereHas('school.users', function (Builder $memberQuery) use ($user): void {
                            $memberQuery->where('users.id', $user->id)
                                ->where('school_user.status', 'active');
                        })
                        ->whereHas('teacher.assignments.classSubject', function (Builder $assignmentQuery): void {
                            $assignmentQuery
                                ->whereColumn('class_subjects.section_id', 'assessments.section_id')
                                ->whereColumn('class_subjects.subject_id', 'assessments.subject_id');
                        });
                });
                $hasVisibilityScope = true;
            }

            if ($user->roles()->whereIn('name', ['record_officer', 'director'])->exists()) {
                $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');
                $assessmentQuery->orWhereIn('assessments.school_id', $schoolIds);
                $hasVisibilityScope = true;
            }

            $officer = $user->educationOfficerProfile;

            if ($user->hasRole('education_officer') && $officer !== null) {
                if ($officer->access_level === 'global') {
                    $assessmentQuery->orWhereRaw('1 = 1');
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'regional' && $officer->region_id !== null) {
                    $assessmentQuery->orWhereIn(
                        'assessments.school_id',
                        School::query()->select('id')->where('region_id', $officer->region_id),
                    );
                    $hasVisibilityScope = true;
                } elseif ($officer->access_level === 'school' && $officer->school_id !== null) {
                    $assessmentQuery->orWhere('assessments.school_id', $officer->school_id);
                    $hasVisibilityScope = true;
                }
            }

            if (! $hasVisibilityScope) {
                $assessmentQuery->whereRaw('1 = 0');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'maximum_marks' => 'decimal:2',
            'assessment_date' => 'date',
            'submission_deadline' => 'datetime',
            'attachment_size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Teacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasOne<AssessmentResultBatch, $this> */
    public function resultBatch(): HasOne
    {
        return $this->hasOne(AssessmentResultBatch::class);
    }

    /** @return HasMany<AssessmentMark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(AssessmentMark::class);
    }

    /** @return HasMany<AssessmentWorkflowEvent, $this> */
    public function workflowEvents(): HasMany
    {
        return $this->hasMany(AssessmentWorkflowEvent::class);
    }
}
