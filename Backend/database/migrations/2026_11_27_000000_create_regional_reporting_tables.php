<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_years', function (Blueprint $table): void {
            $table->unique(['id', 'school_id'], 'academic_years_id_school_unique');
        });
        Schema::table('terms', function (Blueprint $table): void {
            $table->unique(['id', 'academic_year_id'], 'terms_id_academic_year_unique');
        });
        Schema::table('schools', function (Blueprint $table): void {
            $table->unique(['id', 'region_id'], 'schools_id_region_unique');
        });

        Schema::create('regional_reporting_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->string('label', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['region_id', 'label', 'starts_on', 'ends_on'], 'regional_periods_region_label_dates_unique');
            $table->unique(['id', 'region_id'], 'regional_periods_id_region_unique');
            $table->index(['region_id', 'status', 'starts_on', 'ends_on'], 'regional_periods_scope_dates_index');
        });
        DB::statement('ALTER TABLE regional_reporting_periods ADD CONSTRAINT regional_periods_dates_check CHECK (starts_on <= ends_on)');

        Schema::create('school_term_reporting_periods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('term_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('region_id');
            $table->unsignedBigInteger('regional_reporting_period_id');
            $table->foreignId('mapped_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique('term_id', 'school_term_reporting_periods_term_unique');
            $table->index(['regional_reporting_period_id', 'school_id'], 'school_term_period_school_index');
            $table->index(['region_id', 'school_id', 'term_id'], 'school_term_period_scope_index');
            $table->foreign(['term_id', 'academic_year_id'], 'school_term_period_term_year_fk')
                ->references(['id', 'academic_year_id'])->on('terms')->restrictOnDelete();
            $table->foreign(['academic_year_id', 'school_id'], 'school_term_period_year_school_fk')
                ->references(['id', 'school_id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'region_id'], 'school_term_period_school_region_fk')
                ->references(['id', 'region_id'])->on('schools')->restrictOnDelete();
            $table->foreign(['regional_reporting_period_id', 'region_id'], 'school_term_period_period_region_fk')
                ->references(['id', 'region_id'])->on('regional_reporting_periods')->restrictOnDelete();
        });

        Schema::create('regional_reporting_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label');
            $table->string('action', 80);
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('regional_reporting_period_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['region_id', 'created_at'], 'regional_audit_region_created_index');
            $table->index(['school_id', 'created_at'], 'regional_audit_school_created_index');
            $table->index(['regional_reporting_period_id', 'created_at'], 'regional_audit_period_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regional_reporting_audit_events');
        Schema::dropIfExists('school_term_reporting_periods');
        Schema::dropIfExists('regional_reporting_periods');
        Schema::table('schools', fn (Blueprint $table) => $table->dropUnique('schools_id_region_unique'));
        Schema::table('terms', fn (Blueprint $table) => $table->dropUnique('terms_id_academic_year_unique'));
        Schema::table('academic_years', fn (Blueprint $table) => $table->dropUnique('academic_years_id_school_unique'));
    }
};
