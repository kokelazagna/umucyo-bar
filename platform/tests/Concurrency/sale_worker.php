<?php

/*
 * B7 concurrency worker (used by tests/Feature/Sales/SalesConcurrencyTest.php).
 * One process = one checkout or one cancel, started at an agreed moment so
 * that two processes really run their transactions at the same time.
 *
 * Input (argv[1]): a JSON file {op: "checkout"|"cancel", user_id, organization_id,
 * start (unix time, float), payload}. Output: one JSON line
 * {status: 201|409|422|500, detail}.
 *
 * SAFETY: refuses unless the connected database name ends in "_test".
 */

use App\Actions\Sales\CancelSale;
use App\Actions\Sales\CreateSale;
use App\Models\Membership;
use App\Support\Sales\CheckoutInput;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Exceptions\HttpResponseException;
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

try {
    if ($job['op'] === 'checkout') {
        $p = $job['payload'];
        $sale = app(CreateSale::class)(new CheckoutInput($p['client_id'], $p['items'], $p['payments'], $p['discount'], $p['customer_id'], null, false),
            (int) $job['user_id'], true);
        $result = ['status' => 201, 'detail' => $sale->id];
    } else {
        $sale = app(CancelSale::class)((int) $job['payload']['sale_id'], (string) $job['payload']['reason'], (int) $job['user_id']);
        $result = ['status' => 201, 'detail' => $sale->id];
    }
} catch (HttpResponseException $e) {
    $result = ['status' => $e->getResponse()->getStatusCode(), 'detail' => json_decode((string) $e->getResponse()->getContent(), true)];
} catch (ValidationException $e) {
    $result = ['status' => 422, 'detail' => $e->errors()];
} catch (Throwable $e) {
    $result = ['status' => 500, 'detail' => get_class($e).': '.$e->getMessage()];
}
echo json_encode($result)."\n";
