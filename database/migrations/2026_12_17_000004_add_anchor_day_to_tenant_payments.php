<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day of the month a company's paid periods are counted from (1-31), so a
 * period that starts on the 31st ends on the end of a shorter month yet the
 * next one is back on the 31st instead of drifting to the 28th.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_payments', function (Blueprint $table) {
            $table->unsignedTinyInteger('anchor_day')->nullable()->after('period_ends_on');
        });

        // Payments recorded before this counted from the day their period started.
        $day = DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%d', period_starts_on) AS INTEGER)" : 'DAY(period_starts_on)';
        DB::table('tenant_payments')->whereNotNull('period_ends_on')->whereNotNull('period_starts_on')->update(['anchor_day' => DB::raw($day)]);
    }

    public function down(): void
    {
        Schema::table('tenant_payments', function (Blueprint $table) {
            $table->dropColumn('anchor_day');
        });
    }
};
