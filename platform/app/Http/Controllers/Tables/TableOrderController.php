<?php

namespace App\Http\Controllers\Tables;

use App\Actions\Tables\PlaceTableOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tables\PlaceTableOrderRequest;
use App\Models\TableSession;
use App\Support\Tables\WaiterTables;
use Illuminate\Http\JsonResponse;

/**
 * D-105 POST tables/orders (`tables.order` by route): the product-first "Take an order" page sends the
 * round and the chosen table together. A waiter may only choose one of their tables (403 before
 * anything is written); the manager and cashier may choose any table.
 */
class TableOrderController extends Controller
{
    public function __invoke(PlaceTableOrderRequest $request, PlaceTableOrder $place): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $tableId = $request->postInt('table_id');
        $myTab = TableSession::query()->where('table_id', $tableId)->where('status', 'open')->where('assigned_waiter_id', $userId)->exists();
        abort_unless($myTab || WaiterTables::mayWorkOn($userId, $tableId), 403, WaiterTables::NOT_YOURS);

        $result = $place($tableId, $request->lines(), $request->clientId(), $userId, PlaceTableOrder::waiterFor($tableId, $userId));

        return response()->json(['data' => $result,
            'message' => 'Order sent: '.$result['served'].' '.($result['served'] === 1 ? 'line' : 'lines').' on the bill of table '.$result['table_code'].'.'], 201);
    }
}
