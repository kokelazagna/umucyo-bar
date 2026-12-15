<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who accepted which text of the terms of service, and when (D-129). A version is the SHA-256 of the text in
 * resources/legal, so the exact wording is found again in the Git history. Additive and new app only; the live
 * database gets it at the cutover, under its own approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms_acceptances', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('organization_id');
            $table->unsignedInteger('user_id');
            $table->char('terms_version', 64);
            $table->char('privacy_version', 64); // the privacy notice shown at the same moment
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'created_at'], 'idx_terms_acceptances_org_created');
            $table->foreign('organization_id', 'fk_terms_acceptances_organization')->references('id')->on('organizations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('user_id', 'fk_terms_acceptances_user')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        // Proof of an agreement: never dropped automatically (CLAUDE.md §6).
        throw new RuntimeException('terms_acceptances is not dropped automatically.');
    }
};
