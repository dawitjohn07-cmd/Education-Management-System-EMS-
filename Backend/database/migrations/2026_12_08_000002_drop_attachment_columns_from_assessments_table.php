<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = array_values(array_filter([
            'attachment_original_name',
            'attachment_storage_path',
            'attachment_mime_type',
            'attachment_size_bytes',
        ], static fn (string $column): bool => Schema::hasColumn('assessments', $column)));

        if ($columns !== []) {
            Schema::table('assessments', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        Schema::table('assessments', function (Blueprint $table): void {
            if (! Schema::hasColumn('assessments', 'attachment_original_name')) {
                $table->string('attachment_original_name', 255)->nullable()->after('instructions');
            }
            if (! Schema::hasColumn('assessments', 'attachment_storage_path')) {
                $table->string('attachment_storage_path', 512)->nullable()->after('attachment_original_name');
            }
            if (! Schema::hasColumn('assessments', 'attachment_mime_type')) {
                $table->string('attachment_mime_type', 120)->nullable()->after('attachment_storage_path');
            }
            if (! Schema::hasColumn('assessments', 'attachment_size_bytes')) {
                $table->unsignedBigInteger('attachment_size_bytes')->nullable()->after('attachment_mime_type');
            }
        });
    }
};
