<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the day's digest reached the owners by mail. The day is kept for the
 * panel as soon as it is made; while this is empty the digest is mailed
 * again on the next hourly run. Digests made before this were mailed then.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_digests', function (Blueprint $table) {
            $table->timestamp('emailed_at')->nullable()->after('summary');
        });

        DB::table('platform_digests')->update(['emailed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('platform_digests', function (Blueprint $table) {
            $table->dropColumn('emailed_at');
        });
    }
};
