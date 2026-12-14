<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the app tells about the device a token was issued to (API v2), and
 * the branch a Super Admin chose to work in from that device: the app has
 * no session to keep it in, as the website does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_access_tokens', function (Blueprint $table): void {
            $table->string('device_id', 100)->nullable()->after('token_hash');
            $table->string('device_name', 100)->nullable()->after('device_id');
            $table->string('platform', 20)->nullable()->after('device_name');
            $table->unsignedInteger('app_build')->nullable()->after('platform');
            $table->foreignId('view_branch_id')->nullable()->after('app_build')->constrained('branches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mobile_access_tokens', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('view_branch_id');
            $table->dropColumn(['device_id', 'device_name', 'platform', 'app_build']);
        });
    }
};
