<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'final_subject_result_id',
    'revision',
    'student_enrollment_id',
    'student_id',
    'earned_marks',
    'maximum_marks',
    'percentage',
    'grade',
    'grade_point',
    'grading_scale_id',
    'grading_scale_name',
    'assessment_count',
    'absent_assessment_count',
    'assignment_count',
    'has_no_graded_marks',
    'breakdown',
])]
class FinalSubjectResultEntry extends Model
{
    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'earned_marks' => 'decimal:2',
            'maximum_marks' => 'decimal:2',
            'percentage' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'assessment_count' => 'integer',
            'absent_assessment_count' => 'integer',
            'assignment_count' => 'integer',
            'has_no_graded_marks' => 'boolean',
            'breakdown' => 'array',
        ];
    }

    /** @return BelongsTo<FinalSubjectResult, $this> */
    public function finalSubjectResult(): BelongsTo
    {
        return $this->belongsTo(FinalSubjectResult::class);
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function studentEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
