<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('photo_storage_path', 500)->nullable()->after('status');
            $table->string('photo_mime_type', 120)->nullable()->after('photo_storage_path');
            $table->timestampTz('photo_updated_at')->nullable()->after('photo_mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn(['photo_storage_path', 'photo_mime_type', 'photo_updated_at']);
        });
    }
};
