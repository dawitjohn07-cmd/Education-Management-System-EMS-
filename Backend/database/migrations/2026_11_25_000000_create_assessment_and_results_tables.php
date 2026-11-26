<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
            $table->index(['school_id', 'is_active']);
        });

        Schema::create('grading_scale_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grading_scale_id')->constrained()->restrictOnDelete();
            $table->string('grade', 20);
            $table->decimal('minimum_percent', 5, 2);
            $table->decimal('maximum_percent', 5, 2);
            $table->decimal('grade_point', 5, 2)->nullable();
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['grading_scale_id', 'grade']);
            $table->index(['grading_scale_id', 'minimum_percent', 'maximum_percent']);
        });

        Schema::create('assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 180);
            $table->string('type', 80);
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->decimal('maximum_marks', 10, 2);
            $table->date('assessment_date')->nullable();
            $table->timestampTz('submission_deadline')->nullable();
            $table->string('status', 20)->default('draft');
            $table->softDeletesTz();
            $table->timestampsTz();
            $table->index(['school_id', 'academic_year_id', 'status']);
            $table->index(['section_id', 'subject_id', 'term_id']);
            $table->index(['teacher_id', 'status']);
            $table->index(['assessment_date', 'status']);
        });

        Schema::create('assessment_result_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestampsTz();
            $table->index(['status', 'submitted_at']);
        });

        Schema::create('assessment_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('entered_by')->constrained('users')->restrictOnDelete();
            $table->decimal('marks_obtained', 10, 2);
            $table->text('feedback')->nullable();
            $table->timestampsTz();
            $table->unique(['assessment_id', 'student_enrollment_id']);
            $table->index(['student_enrollment_id', 'assessment_id']);
        });

        Schema::create('assessment_workflow_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_result_batch_id')->nullable()
                ->constrained('assessment_result_batches')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->index(['assessment_id', 'occurred_at']);
            $table->index(['assessment_result_batch_id', 'occurred_at']);
        });

        Schema::create('assessment_mark_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_mark_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('previous_marks', 10, 2);
            $table->decimal('requested_marks', 10, 2);
            $table->text('reason');
            $table->text('review_note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['assessment_mark_id', 'status']);
            $table->index(['requested_by', 'status']);
        });

        Schema::create('assessment_mark_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_mark_id')->constrained()->restrictOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('correction_id')->nullable()
                ->constrained('assessment_mark_corrections')->restrictOnDelete();
            $table->decimal('previous_marks', 10, 2)->nullable();
            $table->decimal('new_marks', 10, 2);
            $table->text('reason')->nullable();
            $table->timestampsTz();
            $table->index(['assessment_mark_id', 'created_at']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('assessment_mark_changes');
        Schema::dropIfExists('assessment_mark_corrections');
        Schema::dropIfExists('assessment_workflow_events');
        Schema::dropIfExists('assessment_marks');
        Schema::dropIfExists('assessment_result_batches');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('grading_scale_items');
        Schema::dropIfExists('grading_scales');
    }
};
