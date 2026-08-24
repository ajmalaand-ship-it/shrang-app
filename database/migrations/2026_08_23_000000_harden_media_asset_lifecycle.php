<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            $table->string('lifecycle_status', 32)->default('ready')->after('is_temp')->index();
            $table->string('checksum_sha256', 64)->nullable()->after('file_size_bytes');
            $table->text('deletion_error')->nullable()->after('lifecycle_status');
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            $table->dropIndex(['lifecycle_status']);
            $table->dropColumn(['lifecycle_status', 'checksum_sha256', 'deletion_error']);
        });
    }
};
