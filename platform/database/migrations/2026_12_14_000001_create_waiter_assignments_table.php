<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Waiter areas (D-105, docs/reports/WAITER_AREAS_PROPOSAL.md §4a): the manager puts a waiter on an
 * area (every table in it) or on a single table. Each row is exactly one of the two. Additive and new
 * app only: the legacy app never reads this table; the live database gets it with the tables cutover,
 * under its own approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waiter_assignments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('organization_id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('area_id')->nullable();
            $table->unsignedInteger('table_id')->nullable();
            $table->unsignedInteger('assigned_by');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['organization_id', 'user_id', 'area_id'], 'uq_waiter_assignments_area');
            $table->unique(['organization_id', 'user_id', 'table_id'], 'uq_waiter_assignments_table');
            $table->index(['organization_id', 'area_id'], 'idx_waiter_assignments_org_area');
            $table->index(['organization_id', 'table_id'], 'idx_waiter_assignments_org_table');

            $table->foreign('organization_id', 'fk_waiter_assignments_organization')->references('id')->on('organizations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('user_id', 'fk_waiter_assignments_user')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('area_id', 'fk_waiter_assignments_area')->references('id')->on('bar_areas')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('table_id', 'fk_waiter_assignments_table')->references('id')->on('bar_tables')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('assigned_by', 'fk_waiter_assignments_assigned_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        DB::statement('ALTER TABLE waiter_assignments ADD CONSTRAINT chk_waiter_assignments_one_target
            CHECK ((area_id IS NULL) <> (table_id IS NULL))');
    }

    public function down(): void
    {
        // Assignments are the manager's floor plan: never dropped automatically (CLAUDE.md §6).
        throw new RuntimeException('waiter_assignments is not dropped automatically.');
    }
};
