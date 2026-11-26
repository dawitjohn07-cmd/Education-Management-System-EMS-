<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_assignment_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->unsignedSmallInteger('period_number');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['academic_year_id', 'section_id', 'term_id', 'weekday', 'period_number'], 'timetables_section_period_index');
            $table->index(['school_id', 'status', 'weekday']);
            $table->index(['teacher_assignment_id', 'weekday', 'starts_at', 'ends_at'], 'timetables_teacher_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetables');
    }
};
