<?php

/*
 * B10 concurrency worker (used by tests/Feature/Sync/SyncConcurrencyTest.php).
 * One process = one queued offline item pushed through ProcessSyncItem, started
 * at an agreed moment so that several processes really run at the same time.
 *
 * Input (argv[1]): a JSON file {user_id, organization_id, start (unix time, float), item}.
 * Output: one JSON line, the item result {status, client_id, message, ref?}.
 *
 * SAFETY: refuses unless the connected database name ends in "_test".
 */

use App\Actions\Sync\ProcessSyncItem;
use App\Models\Membership;
use App\Models\User;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, "REFUSED: not a _test database.\n");
    exit(2);
}
$job = json_decode((string) file_get_contents($argv[1] ?? ''), true);
$membership = Membership::query()->with('role')->where('user_id', $job['user_id'])
    ->where('organization_id', $job['organization_id'])->firstOrFail();
CurrentMembership::current()->set($membership);
TenantContext::current()->set((int) $job['organization_id']);
Auth::setUser(User::query()->findOrFail($job['user_id'])); // the abilities are checked with Gate
DB::connection()->getPdo(); // connect before the start signal

while (microtime(true) < $job['start']) {
    usleep(500);
}

try {
    $result = app(ProcessSyncItem::class)($job['item'], (int) $job['user_id']);
} catch (Throwable $e) {
    $result = ['status' => 'error', 'message' => get_class($e).': '.$e->getMessage()];
}
echo json_encode($result)."\n";
