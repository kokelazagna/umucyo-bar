<?php

/*
 * B8 concurrency worker (used by tests/Feature/Tables/TablesConcurrencyTest.php).
 * One process = one table action (open, serve, settle, merge or add a table), started at an
 * agreed moment so that several processes really run their transactions at
 * the same time.
 *
 * Input (argv[1]): a JSON file {op: "open"|"serve"|"settle"|"merge"|"table", user_id,
 * organization_id, start (unix time, float), payload}. Output: one JSON line
 * {status: 201|409|422|500, detail}.
 *
 * SAFETY: refuses unless the connected database name ends in "_test".
 */

use App\Actions\Tables\MergeTabs;
use App\Actions\Tables\OpenTab;
use App\Actions\Tables\ServeRound;
use App\Actions\Tables\SettleTab;
use App\Http\Controllers\Tables\FloorController;
use App\Http\Requests\Tables\TableRequest;
use App\Models\Membership;
use App\Models\User;
use App\Support\Tables\SettleInput;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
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
$membership = Membership::query()->with('role')->where('user_id', $job['user_id'])
    ->where('organization_id', $job['organization_id'])->firstOrFail();
CurrentMembership::current()->set($membership);
TenantContext::current()->set((int) $job['organization_id']);
DB::connection()->getPdo(); // connect before the start signal

while (microtime(true) < $job['start']) {
    usleep(500);
}

$p = $job['payload'];
$user = (int) $job['user_id'];
if ($job['op'] === 'table') { // D-126: the controller holds the rule, so the worker calls it as the signed-in user
    Auth::setUser(User::query()->findOrFail($user));
    $request = TableRequest::create('/api/v1/tables', 'POST', $p);
    $request->setUserResolver(fn () => Auth::user());
}
try {
    $detail = match ($job['op']) {
        'open' => app(OpenTab::class)((int) $p['table_id'], 0, $user)->id,
        'serve' => app(ServeRound::class)((int) $p['session_id'], $user)['sale']->id,
        'settle' => app(SettleTab::class)(new SettleInput($p['client_id'], $p['payments'], null, 0, null, false),
            (int) $p['session_id'], $user, true)['sale']->id,
        'table' => app(FloorController::class)->storeTable($request)->getData(true)['data']['id'],
        'merge' => app(MergeTabs::class)((int) $p['source_id'], (int) $p['target_id'], 'Race test', $user)['target']->id,
    };
    $result = ['status' => 201, 'detail' => $detail];
} catch (HttpResponseException $e) {
    $result = ['status' => $e->getResponse()->getStatusCode(), 'detail' => json_decode((string) $e->getResponse()->getContent(), true)];
} catch (ValidationException $e) {
    $result = ['status' => 422, 'detail' => $e->errors()];
} catch (Throwable $e) {
    $result = ['status' => 500, 'detail' => get_class($e).': '.$e->getMessage()];
}
echo json_encode($result)."\n";
