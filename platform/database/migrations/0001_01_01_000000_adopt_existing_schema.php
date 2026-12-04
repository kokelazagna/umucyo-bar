<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Baseline: adopts the existing legacy schema (31 tables, 76 FKs, legacy
 * migrations 001–003) as it is. It never creates, changes or drops a table.
 *
 * - An existing database (umucyo_dev, later the real one with approval) is
 *   adopted with `php artisan umucyo:adopt-baseline`, which records this
 *   migration as already run.
 * - An empty *_test database gets the tables from database/schema/
 *   mariadb-schema.sql, which already contains this migration's row.
 *
 * All later Laravel migrations are additive only (CLAUDE.md §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('organizations') || ! Schema::hasTable('schema_migrations')) {
            throw new RuntimeException(
                'The baseline adopts an existing schema and never creates it. Load database/schema/mariadb-schema.sql or adopt an existing copy with umucyo:adopt-baseline.'
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException('The baseline cannot be rolled back: it would mean dropping business tables.');
    }
};
