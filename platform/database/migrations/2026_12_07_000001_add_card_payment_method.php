<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * B13 G5 (D-056): `card` is a payment method, counted like bank (never drawer
 * cash). Additive: existing values and defaults are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payments MODIFY method ENUM('cash','mobile_money','bank','card') NOT NULL");
        DB::statement("ALTER TABLE debt_payments MODIFY method ENUM('cash','mobile_money','bank','card') NOT NULL");
        DB::statement("ALTER TABLE expenses MODIFY payment_method ENUM('cash','mobile_money','bank','card') NOT NULL DEFAULT 'cash'");
    }

    public function down(): void
    {
        // Narrowing an enum would fail on (or silently change) recorded card rows: never shrink it.
        throw new RuntimeException('The card payment method is not removed automatically (financial history).');
    }
};
