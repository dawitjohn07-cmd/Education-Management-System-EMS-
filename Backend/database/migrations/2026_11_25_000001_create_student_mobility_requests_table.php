<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_mobility_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignId('to_enrollment_id')->nullable()->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignId('from_school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('to_school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('to_academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('to_school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('to_section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('pending');
            $table->date('effective_on')->nullable();
            $table->text('reason')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['from_school_id', 'status', 'created_at']);
            $table->index(['to_school_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_mobility_requests');
    }
};
