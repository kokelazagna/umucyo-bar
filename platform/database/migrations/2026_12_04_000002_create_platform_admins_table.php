<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B3 M2 (D-010, P-017, P-018): the dedicated SUPER_ADMIN identity.
 *
 * Its own credentials, unrelated to organizations, `users` and `roles`. It
 * starts empty; the first admin is created only by the operator command
 * `umucyo:platform-admin:create`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_admins', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->string('full_name', 120);
            $table->string('username', 50)->unique('uq_platform_admins_username');
            $table->string('email', 120)->unique('uq_platform_admins_email');
            $table->string('password_hash', 255);
            $table->enum('status', ['active', 'disabled'])->default('active')->index('idx_platform_admins_status');
            $table->dateTime('last_login_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->dateTime('disabled_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('created_by', 'fk_platform_admins_created_by')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Refused: platform_admins is never dropped automatically. Rollback = leave the table unused (P-018).');
    }
};
