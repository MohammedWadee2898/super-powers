<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The platform panel's own tables, in the central database: the Super Powers
 * accounts (apart from every company's users), the plans the owner sets up
 * and the plan each company is on, the requests sent from the landing page,
 * companies being prepared, the platform's identity and the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        // A plan's features are a short fixed list (App\Enums\PlanFeature), read whole: a JSON column, not a table.
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->string('billing_period');
            // Empty: no limit.
            $table->unsignedInteger('max_subscriptions')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->json('features');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('show_on_landing')->default(false);
            $table->boolean('highlighted')->default(false);
            $table->timestamps();
        });

        Schema::create('tenant_plans', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->unique();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->date('trial_ends_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('signup_requests', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('contact_name');
            $table->string('phone', 20);
            $table->unsignedInteger('subscriber_count')->nullable();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->string('status')->default('new')->index();
            $table->string('tenant_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        // A company the panel asked for, while its database is prepared, and the first sign-in shown once after.
        Schema::create('company_provisionings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->unique();
            $table->string('name');
            $table->string('domain');
            $table->string('database_name')->nullable();
            $table->string('admin_username');
            $table->string('admin_name');
            $table->text('admin_password')->nullable();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company_status');
            $table->date('ends_at')->nullable();
            $table->date('trial_ends_at')->nullable();
            $table->foreignId('signup_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestamp('credentials_shown_at')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('platform_audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action')->index();
            $table->string('tenant_id')->nullable()->index();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_log');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('company_provisionings');
        Schema::dropIfExists('signup_requests');
        Schema::dropIfExists('tenant_plans');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform_admins');
    }
};
