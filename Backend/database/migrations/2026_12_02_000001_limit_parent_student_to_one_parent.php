<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateStudent = DB::table('parent_student')
            ->select('student_id')
            ->groupBy('student_id')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateStudent !== null) {
            throw new RuntimeException(
                'Cannot enforce one parent per student: duplicate parent_student links exist. Review the duplicate student_id values before retrying.',
            );
        }

        Schema::table('parent_student', function (Blueprint $table): void {
            $table->unique('student_id', 'parent_student_student_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('parent_student', function (Blueprint $table): void {
            $table->dropUnique('parent_student_student_id_unique');
        });
    }
};
