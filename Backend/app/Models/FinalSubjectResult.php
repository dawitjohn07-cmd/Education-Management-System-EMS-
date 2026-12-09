<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'school_id',
    'academic_year_id',
    'term_id',
    'school_class_id',
    'section_id',
    'subject_id',
    'teacher_id',
    'status',
    'current_revision',
    'published_revision',
    'correction_reason',
    'submitted_by',
    'submitted_at',
    'reviewed_by',
    'reviewed_at',
    'review_note',
    'published_by',
    'published_at',
    'active_grading_scale_id',
    'active_grading_scale_name',
    'source_summary',
])]
class FinalSubjectResult extends Model
{
    protected function casts(): array
    {
        return [
            'current_revision' => 'integer',
            'published_revision' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'source_summary' => 'array',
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

    /** @return HasMany<FinalSubjectResultEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(FinalSubjectResultEntry::class);
    }

    /** @return HasMany<FinalSubjectResultEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(FinalSubjectResultEvent::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
