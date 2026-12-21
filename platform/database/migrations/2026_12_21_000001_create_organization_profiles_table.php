<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D-143: a bar's business details, printed on its receipts and documents. One row per organization; no row means
 * nothing was filled in. A table of its own, so `organizations` (shared with the legacy app) does not change. The logo
 * is a small PNG in the row: the normal database backup holds it. Additive; the live database gets it at the cutover.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_profiles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('organization_id');
            $table->string('legal_name', 150)->nullable();
            $table->string('tin', 9)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('website', 150)->nullable();
            $table->string('address', 250)->nullable();
            $table->string('receipt_note', 200)->nullable();
            $table->mediumText('logo')->nullable(); // base64 of a PNG written by App\Support\Admin\LogoImage
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();

            $table->unique('organization_id', 'uq_organization_profiles_org');
            $table->foreign('organization_id', 'fk_organization_profiles_organization')->references('id')->on('organizations')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        // Details typed by the owner of a bar: never dropped automatically (CLAUDE.md §6).
        throw new RuntimeException('organization_profiles is not dropped automatically.');
    }
};
