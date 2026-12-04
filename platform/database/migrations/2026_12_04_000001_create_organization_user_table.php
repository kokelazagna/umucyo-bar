<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B3 M1 (P-006, P-018): organization membership.
 *
 * Additive only: `users.organization_id`/`role_id` stay as the legacy default
 * organization and role, which the legacy app keeps using. Every existing user
 * gets one active membership for that organization (idempotent backfill; the
 * same statement is run by `umucyo:reconcile-memberships`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_user', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('organization_id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->unsignedInteger('invited_by')->nullable();
            $table->dateTime('joined_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['organization_id', 'user_id'], 'uq_org_user');
            $table->index(['user_id', 'status'], 'idx_org_user_user_status');
            $table->foreign('organization_id', 'fk_org_user_organization')->references('id')->on('organizations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('user_id', 'fk_org_user_user')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('role_id', 'fk_org_user_role')->references('id')->on('roles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('invited_by', 'fk_org_user_invited_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        DB::statement(self::BACKFILL);
    }

    /** One active membership per user for the user's legacy organization and role. */
    public const BACKFILL = <<<'SQL'
        INSERT INTO organization_user (organization_id, user_id, role_id, status, joined_at, created_at, updated_at)
        SELECT u.organization_id, u.id, u.role_id, 'active', u.created_at, NOW(), NOW()
          FROM users u
          LEFT JOIN organization_user m ON m.organization_id = u.organization_id AND m.user_id = u.id
         WHERE m.id IS NULL
        SQL;

    public function down(): void
    {
        throw new RuntimeException('Refused: memberships are never dropped automatically. Rollback = leave the table unused (P-018).');
    }
};
