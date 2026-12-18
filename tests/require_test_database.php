<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// Shared guard for the old CLI tests (2026-12-18): they write and delete rows,
// so they run ONLY on a database whose name ends in "_test". Since D-024 the
// project .env points at the real database, so an unset DB_DATABASE is refused.
//
//   require __DIR__ . '/require_test_database.php';      // before connection.php
//   require_test_database_connected($conn);              // right after it
// ============================================================================

$requestedTestDb = (string)(getenv('DB_DATABASE') ?: '');
if (!preg_match('/_test$/', $requestedTestDb)) {
    fwrite(STDERR, "REFUSED: set DB_DATABASE to a database ending in _test (got '"
        . ($requestedTestDb === '' ? '(unset, would use the database in .env)' : $requestedTestDb) . "').\n");
    exit(2);
}

function require_test_database_connected($conn): void
{
    $db = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
    if (!preg_match('/_test$/', $db)) {
        fwrite(STDERR, "REFUSED: connected database is '$db', not *_test.\n");
        exit(2);
    }
}
