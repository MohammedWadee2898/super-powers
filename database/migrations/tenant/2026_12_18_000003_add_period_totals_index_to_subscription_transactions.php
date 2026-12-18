<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ledger, dashboard and receivables total the period's standing lines
 * (no reversal, not cancelled) by when they were recorded. MySQL answers
 * `reverses_id is null` from the reversal key's index, which matches almost
 * every line, and then reads each one; this index starts the same way but
 * narrows by cancellation and moment and holds every column those totals
 * read, so they are summed from the index alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_transactions', function (Blueprint $table): void {
            $table->index(['reverses_id', 'cancelled_at', 'created_at', 'type', 'subscription_id', 'branch_id', 'amount'], 'subscription_transactions_period_totals_index');
        });
    }

    public function down(): void
    {
        // MySQL serves the reverses_id foreign key from this index, so the key gets its own first.
        if (! Schema::hasIndex('subscription_transactions', ['reverses_id'])) {
            Schema::table('subscription_transactions', function (Blueprint $table): void {
                $table->index('reverses_id');
            });
        }

        Schema::table('subscription_transactions', function (Blueprint $table): void {
            $table->dropIndex('subscription_transactions_period_totals_index');
        });
    }
};
