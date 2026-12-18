<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The reports attribute each account line to the branch it was recorded in
 * (`subscription_transactions.branch_id`), not to the subscription's current
 * branch, so a subscriber moved later does not rewrite a closed period. Lines
 * written before the column was always filled take their subscription's
 * branch, and the reports read a branch's lines by day through an index.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscription_transactions')
            ->whereNull('branch_id')
            ->update(['branch_id' => DB::raw('(select subscriptions.branch_id from subscriptions where subscriptions.id = subscription_transactions.subscription_id)')]);

        Schema::table('subscription_transactions', function (Blueprint $table): void {
            $table->index(['branch_id', 'created_at', 'id'], 'subscription_transactions_branch_recorded_index');
        });
    }

    public function down(): void
    {
        // MySQL serves the branch_id foreign key from this index, so the key gets its own first.
        if (! Schema::hasIndex('subscription_transactions', ['branch_id'])) {
            Schema::table('subscription_transactions', function (Blueprint $table): void {
                $table->index('branch_id');
            });
        }

        Schema::table('subscription_transactions', function (Blueprint $table): void {
            $table->dropIndex('subscription_transactions_branch_recorded_index');
        });
    }
};
