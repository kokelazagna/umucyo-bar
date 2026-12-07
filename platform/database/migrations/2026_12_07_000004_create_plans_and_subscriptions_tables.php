<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B13 G6 (D-056): platform plans and one subscription row per organization.
 * Records only: no prices, no billing, no payment provider. Managed by the
 * platform administrators; the user limit is enforced when members are added.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->string('code', 40)->unique('uq_plans_code');
            $table->string('name', 80);
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedInteger('max_locations')->nullable();
            $table->enum('status', ['active', 'retired'])->default('active');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('organization_subscriptions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('organization_id')->unique('uq_org_subscription');
            $table->unsignedInteger('plan_id');
            $table->enum('status', ['trial', 'active', 'past_due', 'cancelled'])->default('trial');
            $table->date('trial_ends_at')->nullable();
            $table->date('current_period_ends_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('organization_id', 'fk_org_subscription_org')->references('id')->on('organizations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('plan_id', 'fk_org_subscription_plan')->references('id')->on('plans')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('updated_by', 'fk_org_subscription_admin')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_subscriptions');
        Schema::dropIfExists('plans');
    }
};
