<?php

/*
 * B11 concurrency worker (used by tests/Feature/Admin/AdminConcurrencyTest.php).
 * One process = one owner deactivating another owner through ToggleUser,
 * started at an agreed moment so that the processes really run at the same time.
 *
 * Input (argv[1]): a JSON file {actor_id, target_id, organization_id, start (unix time, float)}.
 * Output: one JSON line {status: accepted|rejected|error, message}.
 *
 * SAFETY: refuses unless the connected database name ends in "_test".
 */

use App\Actions\Admin\ToggleUser;
use App\Models\Membership;
use App\Models\User;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, "REFUSED: not a _test database.\n");
    exit(2);
}
$job = json_decode((string) file_get_contents($argv[1] ?? ''), true);
$membership = Membership::query()->with('role')->where('user_id', $job['actor_id'])
    ->where('organization_id', $job['organization_id'])->firstOrFail();
CurrentMembership::current()->set($membership);
TenantContext::current()->set((int) $job['organization_id']);
$actor = User::query()->findOrFail($job['actor_id']);
DB::connection()->getPdo(); // connect before the start signal

while (microtime(true) < $job['start']) {
    usleep(500);
}

try {
    app(ToggleUser::class)((int) $job['target_id'], $actor);
    $result = ['status' => 'accepted', 'message' => ''];
} catch (ValidationException $e) {
    $result = ['status' => 'rejected', 'message' => implode(' ', array_merge(...array_values($e->errors())))];
} catch (Throwable $e) {
    $result = ['status' => 'error', 'message' => get_class($e).': '.$e->getMessage()];
}
echo json_encode($result)."\n";
