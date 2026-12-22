<?php

namespace App\Actions\Sync;

use App\Actions\Expenses\CreateExpense;
use App\Actions\Sales\CreateSale;
use App\Actions\Tables\AddDraftItem;
use App\Actions\Tables\PlaceTableOrder;
use App\Actions\Tables\ServeRound;
use App\Actions\Tables\SettleTab;
use App\Actions\Tables\UpdateDraftItem;
use App\Enums\SyncStatus;
use App\Http\Requests\Tables\PlaceTableOrderRequest;
use App\Models\ExpenseCategory;
use App\Models\SyncLog;
use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Support\Expenses\ExpenseInput;
use App\Support\Sales\CheckoutInput;
use App\Support\Sync\SyncRejected;
use App\Support\Tables\SettleInput;
use App\Support\Tables\WaiterTables;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One queued offline action (legacy sync_service.php sync_process_one and
 * sync_run_action, :107-318, with the fixes Y1-Y3 of P-049).
 *
 * P-047: ONE transaction per item. Its first statement is the legacy-shaped
 * sync_log row (action_type = the item type, payload = the item JSON,
 * client_created_at), then the B6/B7/B8 action runs inside the same
 * transaction with no key of its own (null client id: "already claimed").
 * - accepted: the row, the action and the sync_<type> audit row commit together;
 * - refused by a business rule: everything rolls back, then a `rejected` row
 *   is recorded on its own (the key keeps its history, as legacy);
 * - a key of this organization that was rejected may run again (Y2), under
 *   a FOR UPDATE lock of its row;
 * - an unexpected error: a generic message, nothing recorded, so a retry
 *   runs again (X3); the error is logged on the server.
 * The server stays the authority: every rule is the online action's.
 *
 * @phpstan-type Result array{status: string, client_id: string, message: string, ref?: array<string, mixed>}
 */
class ProcessSyncItem
{
    public const TYPES = ['pos_sale', 'table_draft_add', 'table_draft_update', 'table_serve', 'table_settle', 'expense_create',
        'table_order']; // F7b (D-132 Q1): one whole order of the new app, all or nothing

    /** P-049 Y1: the online ability of each type (pos_controller:14, table_controller:42, expense_controller:11). */
    public const ABILITIES = [
        'pos_sale' => 'pos.sell',
        'table_draft_add' => 'tables.order',   // D-102
        'table_draft_update' => 'tables.order',
        'table_serve' => 'tables.order',
        'table_settle' => 'tables.serve',
        'expense_create' => 'expenses.manage',
        'table_order' => 'tables.order',
    ];

    /**
     * P5: a deadlock or lock timeout undoes the whole item (its key included) and runs it again from the start,
     * so many devices sending at once never see a refusal that was only bad timing.
     */
    public const ATTEMPTS = 3;

    public const KEY_FORMAT = '/^[A-Za-z0-9._-]{8,64}$/';

    public const BAD_KEY = 'Invalid idempotency key (this action cannot be accepted).';

    public const BAD_TYPE = 'This offline action type is not allowed on the server.';

    public const NO_PERMISSION = 'You do not have permission for this action.';

    public const UNKNOWN = 'This action is already being processed or its result is unknown. Check the server records before re-creating it.';

    public const FAILED = 'The server could not process this action. Retry it later.';

    public function __construct(
        private readonly CreateSale $createSale,
        private readonly AddDraftItem $addDraftItem,
        private readonly UpdateDraftItem $updateDraftItem,
        private readonly ServeRound $serveRound,
        private readonly SettleTab $settleTab,
        private readonly CreateExpense $createExpense,
        private readonly PlaceTableOrder $placeOrder,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  mixed  $item  one element of `actions` as decoded from the JSON body
     * @return Result
     */
    public function __invoke(mixed $item, int $userId): array
    {
        $item = is_array($item) ? $item : [];
        $clientId = trim(self::str($item['client_id'] ?? ''));
        $type = self::str($item['type'] ?? '');
        $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
        $madeAt = self::str($item['created_at'] ?? '');

        if (preg_match(self::KEY_FORMAT, $clientId) !== 1) {
            return ['status' => 'rejected', 'client_id' => $clientId, 'message' => self::BAD_KEY];
        }
        if (! in_array($type, self::TYPES, true)) {
            return ['status' => 'rejected', 'client_id' => $clientId, 'message' => self::BAD_TYPE];
        }
        $row = [
            'client_id' => $clientId,
            'user_id' => $userId,
            'action_type' => $type,
            'payload' => json_encode($item, JSON_UNESCAPED_UNICODE),
            'client_created_at' => preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $madeAt) === 1
                ? str_replace('T', ' ', substr($madeAt, 0, 19)) : null,
        ];

        try {
            return $this->attempt($row, $type, $payload, $userId, retry: false);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), "for key 'uq_sync_client'")) {
                return $this->failed($clientId, $type, $e);
            }
        } catch (Throwable $e) {
            return $this->failed($clientId, $type, $e);
        }

        // The key exists. Y2: a rejected key of this organization runs again.
        $existing = SyncLog::query()->where('client_id', $clientId)->first(); // tenant-scoped
        if ($existing !== null && $existing->getRawOriginal('status') === SyncStatus::Rejected->value) {
            try {
                return $this->attempt($row, $type, $payload, $userId, retry: true);
            } catch (Throwable $e) {
                return $this->failed($clientId, $type, $e);
            }
        }

        return $this->duplicate($clientId);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $payload
     * @return Result
     */
    private function attempt(array $row, string $type, array $payload, int $userId, bool $retry): array
    {
        $clientId = $row['client_id'];
        try {
            return DB::transaction(function () use ($row, $type, $payload, $userId, $retry, $clientId): array {
                if ($retry) {
                    $key = SyncLog::query()->where('client_id', $clientId)->where('status', SyncStatus::Rejected->value)->lockForUpdate()->first();
                    if ($key === null) {
                        return $this->duplicate($clientId); // another retry took it first
                    }
                    $key->update($row + ['status' => SyncStatus::Accepted, 'message' => null]);
                } else {
                    $key = SyncLog::create($row + ['status' => SyncStatus::Accepted]);
                }

                $ref = $this->run($type, $payload, $userId);
                $key->update(['message' => mb_substr($ref['message'], 0, 500), 'result_ref_type' => $ref['ref_type'], 'result_ref_id' => $ref['ref_id']]);
                $this->audit->record('sync_'.$type, $userId, $ref['ref_type'], $ref['ref_id'],
                    'Synced from offline queue (key '.$clientId.'): '.$ref['message']);

                return ['status' => 'accepted', 'client_id' => $clientId, 'message' => $ref['message'], 'ref' => $ref];
            }, self::ATTEMPTS);
        } catch (SyncRejected|ValidationException $e) {
            $message = $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage();
            $this->recordRejected($row, $message, $retry);

            return ['status' => 'rejected', 'client_id' => $clientId, 'message' => $message];
        }
    }

    /** @param  array<string, mixed>  $row */
    private function recordRejected(array $row, string $message, bool $retry): void
    {
        $values = $row + ['status' => SyncStatus::Rejected, 'message' => mb_substr($message, 0, 500), 'result_ref_type' => null, 'result_ref_id' => null];
        if ($retry) {
            SyncLog::query()->where('client_id', $row['client_id'])->update($values);

            return;
        }
        try {
            SyncLog::create($values);
        } catch (UniqueConstraintViolationException) {
            // a concurrent push of the same key recorded it first: its row stands
        }
    }

    /** @return Result */
    private function duplicate(string $clientId): array
    {
        $existing = SyncLog::query()->where('client_id', $clientId)->first(); // tenant-scoped: another organization's key reveals nothing
        $status = $existing?->getRawOriginal('status');
        if (in_array($status, [SyncStatus::Accepted->value, SyncStatus::Rejected->value], true)) {
            return ['status' => 'duplicate', 'client_id' => $clientId, 'message' => 'Already synced earlier ('.$status.'). Nothing was done again.'];
        }

        return ['status' => 'duplicate', 'client_id' => $clientId, 'message' => self::UNKNOWN];
    }

    /** @return Result */
    private function failed(string $clientId, string $type, Throwable $e): array
    {
        Log::error('Offline sync item failed', ['client_id' => $clientId, 'type' => $type, 'exception' => $e]);

        return ['status' => 'rejected', 'client_id' => $clientId, 'message' => self::FAILED];
    }

    /**
     * Maps one item to its online action (legacy sync_run_action). Business
     * refusals throw ValidationException (the action's message) or SyncRejected.
     *
     * @param  array<string, mixed>  $p
     * @return array{ref_type: string, ref_id: int, message: string}
     */
    private function run(string $type, array $p, int $userId): array
    {
        if (! Gate::allows(self::ABILITIES[$type])) {
            throw new SyncRejected(self::NO_PERMISSION);
        }
        if (in_array($type, ['table_draft_add', 'table_draft_update', 'table_serve'], true) && WaiterTables::restricted()) {
            // D-105: a waiter's queued round counts only on their own tables (or a tab assigned to them).
            $session = TableSession::query()->find(self::int($p['session_id'] ?? 0));
            if ($session !== null && (int) $session->assigned_waiter_id !== $userId && ! WaiterTables::owns($userId, (int) $session->table_id)) {
                throw new SyncRejected(WaiterTables::NOT_YOURS);
            }
        }

        switch ($type) {
            case 'pos_sale':
                // Offline sales: walk-in customer, cash or Mobile Money, fully paid.
                $payments = $this->payments($p, 'Bank payments are online only. This sale was rejected.', 'Invalid payment method in the offline sale.');
                $items = [];
                foreach (self::list($p['items'] ?? []) as $line) {
                    $line = is_array($line) ? $line : [];
                    $items[] = ['product_id' => self::int($line['product_id'] ?? 0), 'unit_id' => self::int($line['unit_id'] ?? 0),
                        'quantity' => self::int($line['quantity'] ?? 0)];
                }
                if ($items === []) {
                    throw new SyncRejected('The offline sale had no items.');
                }
                if ($payments === []) {
                    throw new SyncRejected('Offline sales must be fully paid (cash or Mobile Money). Credit sales are online only.');
                }
                if (self::int($p['customer_id'] ?? 0) !== 0) {
                    throw new SyncRejected('Offline sales can only be for the walk-in customer. Credit sales are online only.');
                }
                $sale = ($this->createSale)(new CheckoutInput(null, $items, $payments, self::money($p['discount'] ?? 0), 0, null, false),
                    $userId, Gate::allows('sales.discount'));

                return ['ref_type' => 'sale', 'ref_id' => (int) $sale->id,
                    'message' => 'Sale '.$sale->receipt_no.' accepted ('.CashLedger::rwf0((string) $sale->getRawOriginal('total_amount')).' RWF)'];

            case 'table_draft_add':
                $item = ($this->addDraftItem)(self::int($p['session_id'] ?? 0), self::int($p['product_id'] ?? 0),
                    self::int($p['unit_id'] ?? 0), self::int($p['quantity'] ?? 0), $userId);

                return ['ref_type' => 'order_item', 'ref_id' => (int) $item->id, 'message' => 'Draft item added to the table tab.'];

            case 'table_draft_update':
                $quantity = self::int($p['quantity'] ?? 0);
                ($this->updateDraftItem)(self::int($p['session_id'] ?? 0), self::int($p['item_id'] ?? 0), $quantity);

                return ['ref_type' => 'order_item', 'ref_id' => self::int($p['item_id'] ?? 0),
                    'message' => $quantity === 0 ? 'Draft item removed.' : 'Draft item quantity updated.'];

            case 'table_serve':
                $served = ($this->serveRound)(self::int($p['session_id'] ?? 0), $userId);

                return ['ref_type' => 'sale', 'ref_id' => (int) $served['sale']->id, 'message' => 'Serving round confirmed on the table tab.'];

            case 'table_settle':
                $payments = $this->payments($p, 'Bank payments are online only. This settlement was rejected.', 'Invalid payment method in the offline settlement.');
                if (self::int($p['customer_id'] ?? 0) !== 0) {
                    throw new SyncRejected('Settling a tab on customer credit is online only. This settlement was rejected.');
                }
                if ($payments === []) {
                    throw new SyncRejected('A settlement needs at least one payment (cash or Mobile Money while offline).');
                }
                $isManager = Gate::allows('sales.discount');
                // F7b: `discount: null` (the new app) keeps the stored discount; a missing key stays 0 as in the old app.
                $keeps = ! $isManager || (array_key_exists('discount', $p) && $p['discount'] === null);
                $result = ($this->settleTab)(new SettleInput(null, $payments, $keeps ? null : self::money($p['discount'] ?? 0), 0, null, false),
                    self::int($p['session_id'] ?? 0), $userId, $isManager); // P-035 T3: a non-manager keeps the stored discount

                return ['ref_type' => 'sale', 'ref_id' => (int) $result['sale']->id, 'message' => 'Table tab payment recorded (synced).'];

            case 'expense_create':
                return $this->expense($p, $userId);

            case 'table_order':
                return $this->order($p, $userId);
        }

        throw new SyncRejected('Unknown offline action type.');
    }

    /**
     * F7b: POST tables/orders made offline. `session_id` is the tab it was taken for (followed when a
     * manager moved it to another table), `not_session_id` a tab already paid on that device. `draft` names
     * the server's draft lines this round already counts: their ids, and the keys of adds whose answer was lost.
     *
     * @param  array<string, mixed>  $p
     * @return array{ref_type: string, ref_id: int, message: string}
     */
    private function order(array $p, int $userId): array
    {
        $lines = [];
        foreach (self::list($p['items'] ?? []) as $line) {
            $line = is_array($line) ? $line : [];
            $lines[] = ['product_id' => self::int($line['product_id'] ?? 0), 'unit_id' => self::int($line['unit_id'] ?? 0),
                'quantity' => self::int($line['quantity'] ?? 0)];
        }
        if ($lines === [] || count($lines) > PlaceTableOrderRequest::MAX_LINES) {
            throw new SyncRejected('An order needs 1 to '.PlaceTableOrderRequest::MAX_LINES.' products.');
        }
        $tab = self::int($p['session_id'] ?? 0);
        $tableId = self::int($p['table_id'] ?? 0);
        if ($tab > 0) { // tenant-scoped: a tab of another bar is simply not found
            $tableId = (int) (TableSession::query()->whereKey($tab)->where('status', 'open')->value('table_id')
                ?? throw new SyncRejected(PlaceTableOrder::CLOSED));
        }
        $mine = TableSession::query()->where('table_id', $tableId)->where('status', 'open')->where('assigned_waiter_id', $userId)->exists();
        if (! $mine && ! WaiterTables::mayWorkOn($userId, $tableId)) {
            throw new SyncRejected(WaiterTables::NOT_YOURS);
        }
        $draft = is_array($p['draft'] ?? null) ? $p['draft'] : [];
        $keys = array_slice(array_filter(self::list($draft['keys'] ?? []), 'is_string'), 0, PlaceTableOrderRequest::MAX_LINES);
        $replaces = array_merge(array_map(self::int(...), self::list($draft['items'] ?? [])),
            $keys === [] ? [] : SyncLog::query()->whereIn('client_id', $keys)->where('user_id', $userId)
                ->where('result_ref_type', 'order_item')->pluck('result_ref_id')->map(fn ($id): int => (int) $id)->all());
        $result = ($this->placeOrder)($tableId, $lines, null, $userId, PlaceTableOrder::waiterFor($tableId, $userId), $tab, self::int($p['not_session_id'] ?? 0), $replaces);

        return ['ref_type' => 'sale', 'ref_id' => $result['sale_id'], 'message' => 'Order accepted for table '.$result['table_code'].'.'];
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{ref_type: string, ref_id: int, message: string}
     */
    private function expense(array $p, int $userId): array
    {
        $method = self::str($p['payment_method'] ?? '');
        if ($method === 'bank') {
            throw new SyncRejected('Bank expenses are online only. This expense was rejected.');
        }
        if ($method === 'card') { // B13 G5: card is online only, like bank
            throw new SyncRejected('Card expenses are online only. This expense was rejected.');
        }
        if (! in_array($method, ['cash', 'mobile_money'], true)) {
            throw new SyncRejected('Invalid payment method in the offline expense.');
        }
        $input = new ExpenseInput;
        // P-049 Y3: "Other / New category" (offline.js sends new_category instead of category_id).
        if (! isset($p['category_id']) && array_key_exists('new_category', $p)) {
            $name = trim(self::str($p['new_category']));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
                throw new SyncRejected('Type the category name (2 to 80 characters).');
            }
            $categoryId = (int) (ExpenseCategory::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id') ?? 0);
            if ($categoryId === 0) {
                $input->newCategory = $name; // created inside the expense transaction (B6 P-023 M6)
            }
        } else {
            $categoryId = self::int($p['category_id'] ?? 0);
            if (! ExpenseCategory::query()->whereKey($categoryId)->exists()) {
                throw new SyncRejected('The expense category no longer exists on the server.');
            }
        }
        $date = self::str($p['expense_date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new SyncRejected('The expense date is not valid.');
        }
        $amount = self::money($p['amount'] ?? 0);
        if ((float) $amount <= 0) {
            throw new SyncRejected('The expense amount must be greater than 0.');
        }
        $input->data = ['category_id' => $categoryId, 'description' => mb_substr(trim(self::str($p['description'] ?? '')), 0, 255),
            'amount' => $amount, 'payment_method' => $method, 'expense_date' => $date];
        $expense = ($this->createExpense)($input, $userId);

        return ['ref_type' => 'expense', 'ref_id' => (int) $expense->id, 'message' => 'Expense accepted ('.CashLedger::rwf0($amount).' RWF).'];
    }

    /**
     * Legacy payment filter of pos_sale and table_settle: bank refused, only
     * cash and Mobile Money, amounts rounded to 2 decimals, > 0 kept,
     * references cut to 60 characters.
     *
     * @param  array<string, mixed>  $p
     * @return list<array{method: string, amount: string, reference: string}>
     */
    private function payments(array $p, string $bank, string $invalid): array
    {
        $payments = [];
        foreach (self::list($p['payments'] ?? []) as $pay) {
            $pay = is_array($pay) ? $pay : [];
            $method = self::str($pay['method'] ?? '');
            if ($method === 'bank') {
                throw new SyncRejected($bank);
            }
            if ($method === 'card') { // B13 G5: card is online only, like bank
                throw new SyncRejected(str_replace('Bank payments', 'Card payments', $bank));
            }
            if (! in_array($method, ['cash', 'mobile_money'], true)) {
                throw new SyncRejected($invalid);
            }
            $amount = self::money($pay['amount'] ?? 0);
            if ((float) $amount > 0) {
                $payments[] = ['method' => $method, 'amount' => $amount, 'reference' => mb_substr(self::str($pay['reference'] ?? ''), 0, 60)];
            }
        }

        return $payments;
    }

    // ---- the legacy (int), (float) and (string) casts of the JSON values ----

    private static function int(mixed $value): int
    {
        return is_array($value) ? ($value === [] ? 0 : 1) : (int) $value;
    }

    /** round((float) $value, 2) as a 2-decimal string. */
    private static function money(mixed $value): string
    {
        $float = is_array($value) ? ($value === [] ? 0.0 : 1.0) : (float) $value;

        return number_format(round($float, 2), 2, '.', '');
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** (array) of a JSON value: a list stays, an object's values, a scalar becomes one element. */
    private static function list(mixed $value): array
    {
        return array_values((array) $value);
    }
}
