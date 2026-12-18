<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The API v2 operation that registered a subscriber or added a customer
 * segment, as payments keep theirs (subscription_transactions
 * .mobile_operation_id): a retry of the same operation finds what it made
 * instead of making it again, even when the first request's answer was lost
 * after it committed. Empty for those made on the website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->uuid('operation_id')->nullable()->unique();
        });
        Schema::table('tariff_segments', function (Blueprint $table): void {
            $table->uuid('operation_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropUnique(['operation_id']);
            $table->dropColumn('operation_id');
        });
        Schema::table('tariff_segments', function (Blueprint $table): void {
            $table->dropUnique(['operation_id']);
            $table->dropColumn('operation_id');
        });
    }
};
