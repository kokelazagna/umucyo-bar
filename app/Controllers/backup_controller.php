<?php
// ============================================================================
// Organization export (owner only).
// K1 (DECISIONS.md P-054, closes audit C5): the download contains only the
// session organization; restoring a database is a platform operation.
// ============================================================================

require_once __DIR__ . '/../Models/backup_model.php';
require_once __DIR__ . '/../Services/backup_service.php';

function handleBackupRequest($action, $data, $conn) {
    require_role([]);
    switch ($action) {
        case 'index':
            return backup_index($conn);
        case 'download':
            return backup_download($conn);
        case 'restore':
            return backup_restore($conn);
        default:
            http_response_code(404);
            echo '<h1>404 - Page not found</h1>';
    }
}

function backup_index($conn): void
{
    $tables = [];
    foreach (get_backup_table_names($conn) as $table) {
        $tables[] = ['name' => $table, 'rows' => count_table_rows($table, $conn)];
    }
    $tablesTotal = count($tables);
    $tablesPage  = current_page();
    $tables      = array_slice($tables, ($tablesPage - 1) * PER_PAGE, PER_PAGE);
    render('backup/index', ['title' => 'Export', 'active' => 'backup', 'tables' => $tables, 'tablesTotal' => $tablesTotal, 'tablesPage' => $tablesPage]);
}

function backup_download($conn): void
{
    $username = (string)(current_user()['username'] ?? '');
    try {
        $export = build_organization_export($username, $conn);
    } catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());
        redirect('backup');
    }
    audit_log($conn, current_user_id(), 'backup_download', null, null,
        'Organization export: ' . $export['tables'] . ' tables, ' . $export['rows'] . ' rows, ' . strlen($export['zip']) . ' bytes');

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $export['file'] . '"');
    header('Content-Length: ' . strlen($export['zip']));
    echo $export['zip'];
    exit;
}

// The web restore was removed (K1): it replaced the data of every organization.
function backup_restore($conn): void
{
    flash('danger', BACKUP_RESTORE_REFUSED);
    redirect('backup');
}
