<?php
// ============================================================================
// Organization export (business logic, owner only).
//
// K1 (DECISIONS.md P-054, closes audit C5): the owner downloads the data of
// the SESSION organization only, as a ZIP with one CSV file per table and a
// README.txt. Password hashes are never exported. Restoring a database is a
// platform operation (mysqldump by the operator, D-010) and is not part of the
// web app. The queries live in backup_model.
// ============================================================================

require_once __DIR__ . '/../Helpers/php_helper.php';
require_once __DIR__ . '/../Helpers/xlsx_helper.php';
require_once __DIR__ . '/../Models/backup_model.php';
require_once __DIR__ . '/audit_service.php';

// The message shown instead of the old web restore.
const BACKUP_RESTORE_REFUSED = 'Restoring a database is a platform operation. Contact the platform administrator.';

// One table as CSV text: UTF-8 marker, a header line, then one line per row
// (NULL becomes an empty cell).
function backup_table_csv(array $columns, array $rows): string
{
    $out = fopen('php://temp', 'w+');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $columns, ',', '"', '\\');
    foreach ($rows as $row) {
        $line = [];
        foreach ($columns as $column) {
            $line[] = $row[$column] ?? '';
        }
        fputcsv($out, $line, ',', '"', '\\');
    }
    rewind($out);
    $csv = (string)stream_get_contents($out);
    fclose($out);
    return $csv;
}

// Builds the export of the session organization.
// Returns ['zip' => binary ZIP, 'tables' => count, 'rows' => count, 'file' => file name].
function build_organization_export(string $createdBy, $conn): array
{
    $files  = [];
    $counts = [];
    foreach (get_backup_table_names($conn) as $table) {
        $rows = get_all_table_rows($table, $conn);
        if (!$rows['success']) {
            throw new RuntimeException('The export could not read the table "' . $table . '". Nothing was downloaded.');
        }
        $files[$table . '.csv'] = backup_table_csv(get_backup_columns($table, $conn), $rows['data']);
        $counts[$table] = count($rows['data']);
    }

    $org  = executeQuery('SELECT name, slug FROM organizations WHERE id = ?', [current_organization_id()], $conn)['data'][0] ?? [];
    $slug = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($org['slug'] ?? '')) ?: 'organization';

    $readme = [
        'Umucyo Bar BSSBMS - organization export',
        'Organization: ' . ($org['name'] ?? '') . ' (' . $slug . ')',
        'Exported: ' . date('Y-m-d H:i:s') . ' by ' . $createdBy,
        'One CSV file per table (UTF-8). Only this organization\'s rows; passwords are never exported.',
        '',
        'Table rows:',
    ];
    foreach ($counts as $table => $count) {
        $readme[] = '  ' . $table . ': ' . $count;
    }
    $files = ['README.txt' => implode("\r\n", $readme) . "\r\n"] + $files;

    return [
        'zip'    => zip_build($files),
        'tables' => count($counts),
        'rows'   => array_sum($counts),
        'file'   => 'bssbms_export_' . $slug . '_' . date('Ymd_His') . '.zip',
    ];
}
