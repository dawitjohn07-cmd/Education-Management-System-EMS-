<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_marks', function (Blueprint $table): void {
            $table->decimal('marks_obtained', 10, 2)->nullable()->change();
            $table->boolean('is_absent')->default(false)->after('marks_obtained');
        });

        Schema::table('assessment_mark_changes', function (Blueprint $table): void {
            $table->decimal('new_marks', 10, 2)->nullable()->change();
        });

        Schema::table('assessment_mark_corrections', function (Blueprint $table): void {
            $table->decimal('previous_marks', 10, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('assessment_mark_corrections', function (Blueprint $table): void {
            $table->decimal('previous_marks', 10, 2)->nullable(false)->change();
        });

        Schema::table('assessment_mark_changes', function (Blueprint $table): void {
            $table->decimal('new_marks', 10, 2)->nullable(false)->change();
        });

        Schema::table('assessment_marks', function (Blueprint $table): void {
            $table->dropColumn('is_absent');
            $table->decimal('marks_obtained', 10, 2)->nullable(false)->change();
        });
    }
};
