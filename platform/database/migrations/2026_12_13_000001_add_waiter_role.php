<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Waiter role (D-102, docs/reports/WAITER_ROLE_PROPOSAL.md): a member who takes table orders
 * (open a tab, draft a round, send it) and never takes money. Additive: one row in the shared,
 * global `roles` table; existing roles and users are untouched. New app only: the live database
 * gets this row with the tables cutover, under its own approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('roles')->where('name', 'waiter')->exists()) {
            return;
        }
        DB::table('roles')->insert([
            'name' => 'waiter',
            'description' => 'Take table orders and send them; no payments',
        ]);
    }

    public function down(): void
    {
        // Users may hold this role (roles.id is a foreign key of users): never remove it automatically.
        throw new RuntimeException('The waiter role is not removed automatically.');
    }
};
