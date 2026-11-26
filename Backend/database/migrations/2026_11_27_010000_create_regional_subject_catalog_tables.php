<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->unique(['id', 'school_id'], 'subjects_id_school_unique');
        });

        Schema::create('regional_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('code');
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['region_id', 'name'], 'regional_subjects_region_name_unique');
            $table->unique(['region_id', 'code'], 'regional_subjects_region_code_unique');
            $table->unique(['id', 'region_id'], 'regional_subjects_id_region_unique');
            $table->index(['region_id', 'status', 'name'], 'regional_subjects_region_status_index');
        });

        Schema::create('school_subject_regional_subjects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('region_id');
            $table->unsignedBigInteger('regional_subject_id');
            $table->foreignId('mapped_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique('subject_id', 'school_subject_regional_subject_unique');
            $table->index(['region_id', 'school_id', 'regional_subject_id'], 'school_subject_regional_scope_index');
            $table->index(['regional_subject_id', 'region_id'], 'school_subject_regional_catalog_region_index');
            $table->foreign(['subject_id', 'school_id'], 'school_regional_subject_subject_school_fk')
                ->references(['id', 'school_id'])->on('subjects')->restrictOnDelete();
            $table->foreign(['school_id', 'region_id'], 'school_regional_subject_school_region_fk')
                ->references(['id', 'region_id'])->on('schools')->restrictOnDelete();
            $table->foreign(['regional_subject_id', 'region_id'], 'school_regional_subject_catalog_region_fk')
                ->references(['id', 'region_id'])->on('regional_subjects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_subject_regional_subjects');
        Schema::dropIfExists('regional_subjects');
        Schema::table('subjects', fn (Blueprint $table) => $table->dropUnique('subjects_id_school_unique'));
    }
};
