<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D-126 ("migration 004", docs/migration/MIGRATION_004_PLAN.md): a category, expense category, area, table code or
 * barcode is unique inside one organization, no longer on the whole platform. Only five indexes are removed; no row,
 * column or foreign key changes. MariaDB commits each ALTER at once: after an interruption, run it again.
 *
 * Table codes: `bar_tables` has no organization column, so FloorController keeps them unique per organization.
 */
return new class extends Migration
{
    /** table => [column, platform-wide index to remove, index that must stay, its columns] */
    private const RULES = [
        'categories' => ['name', 'name', 'uq_categories_name_org', ['organization_id', 'name']],
        'expense_categories' => ['name', 'name', 'uq_expense_categories_name_org', ['organization_id', 'name']],
        'bar_areas' => ['name', 'uq_area_name', 'uq_bar_areas_name_org', ['organization_id', 'name']],
        'products' => ['barcode', 'barcode', 'uq_products_barcode_org', ['organization_id', 'barcode']],
        'bar_tables' => ['code', 'uq_table_code', 'uq_bar_tables_area_code', ['area_id', 'code']],
    ];

    public function up(): void
    {
        foreach (self::RULES as $table => [$column, $old, $keep, $columns]) {
            if ($this->uniqueColumns($table, $keep) !== $columns) {
                throw new RuntimeException("Nothing was changed: {$table} has no unique index {$keep} (".implode(', ', $columns).').');
            }
            $found = $this->uniqueColumns($table, $old);
            if ($found !== null && $found !== [$column]) {
                throw new RuntimeException("Nothing was changed: index {$old} on {$table} is not the expected unique index on {$column}.");
            }
        }
        foreach (self::RULES as $table => [, $old]) {
            if ($this->uniqueColumns($table, $old) !== null) {
                DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$old}`");
            }
        }
    }

    /** Possible only while no two organizations share a name; it never changes data to make it fit. */
    public function down(): void
    {
        $shared = [];
        foreach (self::RULES as $table => [$column]) {
            if (DB::table($table)->whereNotNull($column)->groupBy($column)->havingRaw('COUNT(*) > 1')->exists()) {
                $shared[] = "{$table}.{$column}";
            }
        }
        if ($shared !== []) {
            throw new RuntimeException('Nothing was changed: the same name is now used more than once in '.implode(', ', $shared).'.');
        }
        foreach (self::RULES as $table => [$column, $old]) {
            if ($this->uniqueColumns($table, $old) === null) {
                DB::statement("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$old}` (`{$column}`)");
            }
        }
    }

    /** @return list<string>|null the columns of a unique index, or null when there is none with this name */
    private function uniqueColumns(string $table, string $index): ?array
    {
        foreach (Schema::getIndexes($table) as $found) {
            if (strcasecmp($found['name'], $index) === 0) {
                return $found['unique'] ? $found['columns'] : [];
            }
        }

        return null;
    }
};
