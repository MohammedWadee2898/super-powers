<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every write made through API v2, by the operation id the app gave it: who
 * sent it, to which route, a fingerprint of what it carried and, once done,
 * the answer it got. A retry with the same id is answered from here; the
 * records a write makes still carry the id in their own columns
 * (subscription_transactions.mobile_operation_id and the like), so a retry
 * that finds no answer here is still not recorded twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_operations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('route', 100);
            $table->char('fingerprint', 64);
            $table->timestamp('locked_until')->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->longText('response')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_operations');
    }
};
