<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-120: platform administrators' authenticator app, one-time backup codes and password reset tokens, and the
 * editable platform settings. Additive; applied on the copies only. Kept apart from the members' tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->table('platform_admin_authenticators', function (Blueprint $t) {
            $t->unsignedInteger('platform_admin_id')->primary();
            $t->text('secret'); // encrypted with APP_KEY
            $t->dateTime('confirmed_at')->nullable();
            $t->unsignedBigInteger('last_used_step')->nullable(); // a code works once
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('platform_admin_id', 'fk_platform_authenticator_admin')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
        $this->table('platform_admin_backup_codes', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('platform_admin_id');
            $t->char('code_hash', 64);
            $t->dateTime('used_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['platform_admin_id', 'code_hash'], 'uq_platform_backup_code');
            $t->foreign('platform_admin_id', 'fk_platform_backup_code_admin')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
        $this->table('platform_password_resets', function (Blueprint $t) {
            $t->unsignedInteger('platform_admin_id')->primary();
            $t->char('token_hash', 64);
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('platform_admin_id', 'fk_platform_password_reset_admin')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
        $this->table('platform_settings', function (Blueprint $t) {
            $t->string('name', 50)->primary();
            $t->string('value', 255)->nullable();
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $t->foreign('updated_by', 'fk_platform_setting_admin')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('platform_password_resets');
        Schema::dropIfExists('platform_admin_backup_codes');
        Schema::dropIfExists('platform_admin_authenticators');
    }

    private function table(string $name, Closure $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $columns($table);
        });
    }
};
