<?php

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The companies' lifecycle, in the central database: the payments the owner
 * records (each extends the company's plan and is its receipt), the renewal
 * reminders already sent (one per company, end date and threshold), the
 * owners' daily digest (one per day), and how to reach a company being
 * prepared (kept on the company once it is ready).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_provisionings', function (Blueprint $table) {
            $table->string('contact_phone', 20)->nullable()->after('admin_name');
            $table->string('contact_email')->nullable()->after('contact_phone');
        });

        // A payment outlives its company (permanent delete): its name and plan are kept on it.
        Schema::create('tenant_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable()->index();
            $table->string('company_name');
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_name');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8);
            $table->string('method');
            $table->date('paid_on');
            $table->string('reference', 120)->nullable();
            $table->unsignedSmallInteger('months');
            $table->date('period_starts_on');
            $table->date('period_ends_on');
            // The company's plan and status before the payment, put back if it is undone.
            $table->json('previous');
            $table->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::create('tenant_reminders', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('ends_on');
            $table->unsignedSmallInteger('days_before');
            $table->timestamps();

            $table->unique(['tenant_id', 'ends_on', 'days_before']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('platform_digests', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            $table->json('summary');
            $table->timestamps();
        });

        // A company suspended before this kept when: from its record's last change, so its archive clock starts.
        Tenant::query()->where('status', TenantStatus::Suspended)->each(function (Tenant $tenant): void {
            if ($tenant->getAttribute('suspended_at') === null) {
                $tenant->forceFill(['suspended_at' => $tenant->updated_at?->toIso8601String() ?? now()->toIso8601String()])->save();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_digests');
        Schema::dropIfExists('tenant_reminders');
        Schema::dropIfExists('tenant_payments');

        Schema::table('company_provisionings', function (Blueprint $table) {
            $table->dropColumn(['contact_phone', 'contact_email']);
        });
    }
};
