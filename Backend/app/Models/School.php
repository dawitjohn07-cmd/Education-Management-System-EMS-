<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['region_id', 'name', 'code', 'email', 'phone', 'address', 'status'])]
class School extends Model
{
    use HasFactory;

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['position', 'status'])->withTimestamps();
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /** @return HasMany<Teacher, $this> */
    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class);
    }

    /** @return HasMany<AcademicYear, $this> */
    public function academicYears(): HasMany
    {
        return $this->hasMany(AcademicYear::class);
    }

    /** @return HasMany<SchoolTermReportingPeriod, $this> */
    public function termReportingPeriods(): HasMany
    {
        return $this->hasMany(SchoolTermReportingPeriod::class);
    }

    /** @return HasMany<GradeLevel, $this> */
    public function gradeLevels(): HasMany
    {
        return $this->hasMany(GradeLevel::class);
    }

    /** @return HasMany<Subject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    /** @return HasMany<SchoolSubjectRegionalSubject, $this> */
    public function regionalSubjectMappings(): HasMany
    {
        return $this->hasMany(SchoolSubjectRegionalSubject::class);
    }

    /** @return HasMany<AttendanceSession, $this> */
    public function attendanceSessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class);
    }

    /** @return HasMany<TeacherAttendanceRecord, $this> */
    public function teacherAttendanceRecords(): HasMany
    {
        return $this->hasMany(TeacherAttendanceRecord::class);
    }

    /** @return HasMany<Assessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    /** @return HasMany<GradingScale, $this> */
    public function gradingScales(): HasMany
    {
        return $this->hasMany(GradingScale::class);
    }
}
