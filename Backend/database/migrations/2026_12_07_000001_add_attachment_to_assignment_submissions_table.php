<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignment_submissions', function (Blueprint $table): void {
            $table->longText('answer')->nullable()->change();
            $table->string('attachment_original_name', 255)->nullable()->after('answer');
            $table->string('attachment_storage_path', 512)->nullable()->after('attachment_original_name');
            $table->string('attachment_mime_type', 120)->nullable()->after('attachment_storage_path');
            $table->unsignedBigInteger('attachment_size_bytes')->nullable()->after('attachment_mime_type');
        });
    }

    public function down(): void
    {
        DB::table('assignment_submissions')
            ->whereNull('answer')
            ->update(['answer' => '']);

        Schema::table('assignment_submissions', function (Blueprint $table): void {
            $table->dropColumn([
                'attachment_original_name',
                'attachment_storage_path',
                'attachment_mime_type',
                'attachment_size_bytes',
            ]);
            $table->longText('answer')->nullable(false)->change();
        });
    }
};
