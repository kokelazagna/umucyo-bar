<?php

namespace App\Support\Admin;

use App\Reports\Export\CsvWriter;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * The per-organization export (B11 P-053, design §6): one ZIP with a
 * README.txt and one CSV per table (UTF-8 with BOM, legacy fputcsv format),
 * holding only the organization's rows. The same table rules as the legacy
 * K1 export (app/Models/backup_model.php backup_export_tables), plus the
 * organization's memberships. Password hashes and tokens are never exported.
 *
 * Built in a temporary file (key-set chunks of 1,000 rows, the B9 XLSX
 * pattern); the caller sends it and deletes it.
 */
final class OrganizationExport
{
    public const CHUNK = 1000;

    /** table => 'org' | 'self' | 'lookup' | 'members' | [parent table, column] */
    public const TABLES = [
        'organizations' => 'self',
        'organization_profiles' => 'org',
        'roles' => 'lookup',
        'users' => 'members',
        'organization_user' => 'org',
        'locations' => 'org',
        'categories' => 'org',
        'products' => 'org',
        'product_units' => ['products', 'product_id'],
        'product_price_history' => ['products', 'product_id'],
        'suppliers' => 'org',
        'purchases' => 'org',
        'purchase_items' => ['purchases', 'purchase_id'],
        'stock_adjustments' => 'org',
        'stock_movements' => 'org',
        'customers' => 'org',
        'sales' => 'org',
        'sale_items' => ['sales', 'sale_id'],
        'payments' => ['sales', 'sale_id'],
        'customer_debts' => 'org',
        'debt_payments' => 'org',
        'cash_sessions' => 'org',
        'cash_transactions' => 'org',
        'expense_categories' => 'org',
        'expenses' => 'org',
        'bar_areas' => 'org',
        'bar_tables' => ['bar_areas', 'area_id'],
        'table_sessions' => 'org',
        'orders' => 'org',
        'order_items' => 'org',
        'sync_log' => 'org',
        'audit_logs' => 'org',
    ];

    /** Columns never exported. */
    public const HIDDEN = ['users' => ['password_hash', 'remember_token'], 'organization_profiles' => ['logo']];

    /**
     * @return array{file: string, name: string, tables: int, rows: int, counts: array<string, int>}
     */
    public static function build(int $organizationId, string $exportedBy): array
    {
        $org = DB::selectOne('SELECT name, slug FROM organizations WHERE id = ?', [$organizationId]);
        if ($org === null) {
            throw new RuntimeException('The organization was not found.');
        }
        $slug = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $org->slug) ?: 'organization';

        $zipFile = self::tempFile();
        $csvFiles = [];
        $counts = [];
        try {
            $zip = new ZipArchive;
            if ($zip->open($zipFile, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The export file could not be created.');
            }
            foreach (self::tables() as $table) {
                $csv = self::tempFile();
                $csvFiles[] = $csv;
                $counts[$table] = self::writeTable($table, $organizationId, $csv);
                $zip->addFile($csv, $table.'.csv');
            }
            $logo = DB::table('organization_profiles')->where('organization_id', $organizationId)->value('logo');
            if ($logo !== null) {
                $zip->addFromString('logo.png', (string) base64_decode($logo));
            }
            $zip->addFromString('README.txt', self::readme((string) $org->name, $slug, $exportedBy, $counts));
            if ($zip->close() !== true) {
                throw new RuntimeException('The export file could not be written.');
            }
        } catch (Throwable $e) {
            @unlink($zipFile);
            throw $e;
        } finally {
            foreach ($csvFiles as $csv) {
                @unlink($csv);
            }
        }

        return [
            'file' => $zipFile,
            'name' => 'bssbms_export_'.$slug.'_'.now()->format('Ymd_His').'.zip',
            'tables' => count($counts),
            'rows' => array_sum($counts),
            'counts' => $counts,
        ];
    }

    /** @return list<string> the exported tables that exist, in export order */
    public static function tables(): array
    {
        $exists = array_flip(array_map(fn ($r) => $r->name, DB::select(
            'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()')));

        return array_values(array_filter(array_keys(self::TABLES), fn ($t) => isset($exists[$t])));
    }

    /** @return list<string> */
    public static function columns(string $table): array
    {
        $names = array_map(fn ($r) => $r->name, DB::select(
            'SELECT column_name AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
            [$table]));

        return array_values(array_diff($names, self::HIDDEN[$table] ?? []));
    }

    /** FROM + WHERE limiting $table to the organization, and its bindings. @return array{0: string, 1: list<int>} */
    public static function scope(string $table, int $organizationId): array
    {
        $rule = self::TABLES[$table] ?? throw new RuntimeException("{$table} is not part of an organization export.");

        return match (true) {
            $rule === 'org' => ["`{$table}` WHERE organization_id = ?", [$organizationId]],
            $rule === 'self' => ["`{$table}` WHERE id = ?", [$organizationId]],
            $rule === 'lookup' => ["`{$table}` WHERE 1 = 1", []],
            $rule === 'members' => ["`{$table}` WHERE id IN (SELECT user_id FROM organization_user WHERE organization_id = ?)", [$organizationId]],
            default => ["`{$table}` WHERE `{$rule[1]}` IN (SELECT id FROM `{$rule[0]}` WHERE organization_id = ?)", [$organizationId]],
        };
    }

    /** Writes the table's CSV (BOM, header, rows in id order) and returns the row count. */
    private static function writeTable(string $table, int $organizationId, string $file): int
    {
        $columns = self::columns($table);
        [$from, $bindings] = self::scope($table, $organizationId);

        $out = fopen($file, 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $columns, ',', '"', '\\');
        $write = function (array $rows) use ($out, $columns): void {
            foreach ($rows as $row) {
                $row = (array) $row;
                fputcsv($out, array_map(fn ($c) => CsvWriter::safe($row[$c] ?? ''), $columns), ',', '"', '\\');
            }
        };
        $count = 0;
        $rule = self::TABLES[$table];

        if (is_array($rule)) {
            // Child tables: page through the organization's parents (organization index), then read
            // their children by the parent column. A `col IN (SELECT ...)` per chunk re-reads every
            // parent each time (B11 benchmark: 301 s for one busy year).
            [$parent, $column] = $rule;
            $lastParent = 0;
            do {
                $ids = array_map(fn ($r) => (int) $r->id, DB::select(
                    "SELECT id FROM `{$parent}` WHERE organization_id = ? AND id > ? ORDER BY id LIMIT ".self::CHUNK, [$organizationId, $lastParent]));
                if ($ids !== []) {
                    $rows = DB::select('SELECT `'.implode('`, `', $columns)."` FROM `{$table}` WHERE `{$column}` IN (".implode(',', $ids).') ORDER BY id');
                    $write($rows);
                    $count += count($rows);
                    $lastParent = end($ids);
                }
            } while (count($ids) === self::CHUNK);
        } else {
            $select = 'SELECT `'.implode('`, `', $columns).'` FROM '.$from.' AND id > ? ORDER BY id LIMIT '.self::CHUNK;
            $last = 0;
            do {
                $rows = DB::select($select, [...$bindings, $last]);
                $write($rows);
                $count += count($rows);
                if ($rows !== []) {
                    $last = (int) ((array) end($rows))['id'];
                }
            } while (count($rows) === self::CHUNK);
        }
        fclose($out);

        return $count;
    }

    /** @param  array<string, int>  $counts */
    private static function readme(string $name, string $slug, string $by, array $counts): string
    {
        $lines = [
            config('product.name').' - organization export',
            'Organization: '.$name.' ('.$slug.')',
            'Exported: '.now()->format('Y-m-d H:i:s').' by '.$by,
            "One CSV file per table (UTF-8). Only this organization's rows; passwords are never exported.",
            '',
            'Table rows:',
        ];
        foreach ($counts as $table => $count) {
            $lines[] = '  '.$table.': '.$count;
        }

        return implode("\r\n", $lines)."\r\n";
    }

    private static function tempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'orgexp');
        if ($file === false) {
            throw new RuntimeException('No temporary file could be created for the export.');
        }

        return $file;
    }
}
