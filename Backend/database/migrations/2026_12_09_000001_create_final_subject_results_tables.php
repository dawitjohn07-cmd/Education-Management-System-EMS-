<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('final_subject_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('current_revision')->default(1);
            $table->unsignedInteger('published_revision')->default(0);
            $table->text('correction_reason')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('active_grading_scale_id')->nullable()->constrained('grading_scales')->restrictOnDelete();
            $table->string('active_grading_scale_name', 120)->nullable();
            $table->json('source_summary')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['school_id', 'academic_year_id', 'term_id', 'section_id', 'subject_id'],
                'final_subject_results_scope_unique',
            );
            $table->index(['school_id', 'status']);
            $table->index(['teacher_id', 'status']);
            $table->index(['academic_year_id', 'term_id', 'section_id']);
        });

        Schema::create('final_subject_result_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('final_subject_result_id')->constrained('final_subject_results')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->foreignId('student_enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->decimal('earned_marks', 10, 2)->nullable();
            $table->decimal('maximum_marks', 10, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('grade', 20)->nullable();
            $table->decimal('grade_point', 5, 2)->nullable();
            $table->foreignId('grading_scale_id')->nullable()->constrained('grading_scales')->restrictOnDelete();
            $table->string('grading_scale_name', 120)->nullable();
            $table->unsignedSmallInteger('assessment_count')->default(0);
            $table->unsignedSmallInteger('absent_assessment_count')->default(0);
            $table->unsignedSmallInteger('assignment_count')->default(0);
            $table->boolean('has_no_graded_marks')->default(false);
            $table->json('breakdown')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['final_subject_result_id', 'revision', 'student_enrollment_id'],
                'final_result_entries_rev_enrollment_unique',
            );
            $table->index(['student_id', 'final_subject_result_id']);
        });

        Schema::create('final_subject_result_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('final_subject_result_id')->constrained('final_subject_results')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 60);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();

            $table->index(['final_subject_result_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('final_subject_result_events');
        Schema::dropIfExists('final_subject_result_entries');
        Schema::dropIfExists('final_subject_results');
    }
};
