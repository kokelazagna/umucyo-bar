<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// Legacy cost formulas evaluated by the legacy PHP (float) code, written to
// tests/reference/legacy_costing_vectors.json for the Laravel unit test
// platform/tests/Unit/MoneyAndCostingTest.php (CostingService, bcmath).
//
// The formulas are copied literally from purchase_controller.php
// (purchase_collect_input) and purchase_service.php (confirm_purchase,
// cancel_purchase) + purchase_model.php (round(..., 4) / round(..., 2)).
// No database is used.
//
// RUN WITH THE PHP THAT SERVES THE LEGACY APP (8.2.12): PHP 8.4 changed
// round() (no more pre-rounding) and gives different results on edge values.
//   C:\xampp\php\php.exe tests\legacy_costing_vectors.php
// ============================================================================

mt_srand(20261204);
$out = ['about' => 'Legacy float cost formulas (tests/legacy_costing_vectors.php). Each row: inputs..., legacy result.',
        'php' => PHP_VERSION, 'receipt' => [], 'reversal' => [], 'per_base' => [], 'line_total' => []];
for ($i = 0; $i < 1500; $i++) {
    $oldQty = mt_rand(0, 5000);
    $oldAvg = number_format(mt_rand(0, 50000000) / 10000, 4, '.', '');
    $addQty = mt_rand(1, 2400);
    $cost = number_format(mt_rand(0, 50000000) / 10000, 4, '.', '');
    $newQty = $oldQty + $addQty;
    $newAvg = $newQty > 0 ? (($oldQty * (float)$oldAvg) + ($addQty * (float)$cost)) / $newQty : (float)$cost;
    $out['receipt'][] = [$oldQty, $oldAvg, $addQty, $cost, number_format(round($newAvg, 4), 4, '.', '')];

    $qty = $newQty;
    $remove = mt_rand(1, $qty);
    $left = $qty - $remove;
    $avg = $left > 0 ? max(0, (($qty * (float)$oldAvg) - ($remove * (float)$cost)) / $left) : (float)$oldAvg;
    $out['reversal'][] = [$qty, $oldAvg, $remove, $cost, number_format(round($avg, 4), 4, '.', '')];

    $unitCost = number_format(mt_rand(0, 10000000) / 1000, mt_rand(0, 3), '.', '');
    $factor = mt_rand(1, 48);
    $units = mt_rand(1, 1000);
    $out['per_base'][] = [$unitCost, $factor, number_format(round((float)$unitCost / $factor, 4), 4, '.', '')];
    $out['line_total'][] = [$units, $unitCost, number_format(round($units * (float)$unitCost, 2), 2, '.', '')];
}
file_put_contents(dirname(__DIR__) . '/tests/reference/legacy_costing_vectors.json', json_encode($out, JSON_UNESCAPED_SLASHES) . "\n");
echo 'PHP ' . PHP_VERSION . ': wrote ' . (4 * 1500) . " vectors to tests/reference/legacy_costing_vectors.json\n";
