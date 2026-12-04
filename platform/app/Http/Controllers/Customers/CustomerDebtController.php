<?php

namespace App\Http\Controllers\Customers;

use App\Actions\Debts\PayCustomerDebt;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Debts\DebtPaymentRequest;
use App\Http\Resources\RowResource;
use App\Models\Customer;
use App\Models\CustomerDebt;
use App\Models\DebtPayment;
use App\Reports\CustomerStatement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Customer debts (W21): repayments (legacy debt_controller.php, `debts.pay`)
 * and the statement pages (legacy customer_controller.php
 * customer_statement, `customers.manage`). A customer of another
 * organization is a 404.
 */
class CustomerDebtController extends Controller
{
    public function pay(DebtPaymentRequest $request, int $customer, PayCustomerDebt $pay): JsonResponse
    {
        Gate::authorize('pay', Customer::query()->findOrFail($customer));
        $result = $pay($customer, $request->text('amount'), $request->text('payment_method'), $request->reference(), $request->notes(), $request->user()->id);

        return response()->json(['data' => (new RowResource($result['payment']->refresh()))->resolve(), 'remaining' => $result['remaining']], 201);
    }

    /** Legacy get_customer_debts: each credit sale with receipt and sale date, by id. */
    public function debts(Request $request, int $customer): AnonymousResourceCollection
    {
        $record = $this->customer($customer);

        return RowResource::collection(CustomerDebt::query()
            ->select('customer_debts.*', 's.receipt_no', 's.sale_date')
            ->join('sales as s', fn ($j) => $j->on('s.id', '=', 'customer_debts.sale_id')->on('s.organization_id', '=', 'customer_debts.organization_id'))
            ->where('customer_debts.customer_id', $record->id)
            ->orderBy('customer_debts.id')
            ->paginate(PerPage::from($request)));
    }

    /** Legacy get_customer_payments: repayments with the receiver's name, by id. */
    public function payments(Request $request, int $customer): AnonymousResourceCollection
    {
        $record = $this->customer($customer);

        return RowResource::collection(DebtPayment::query()
            ->select('debt_payments.*', 'u.full_name as received_name')
            ->leftJoin('users as u', 'u.id', '=', 'debt_payments.received_by')
            ->where('debt_payments.customer_id', $record->id)
            ->orderBy('debt_payments.id')
            ->paginate(PerPage::from($request)));
    }

    /** The statement (P-026, Option A); optional period `from`/`to` (Y-m-d). */
    public function statement(Request $request, int $customer, CustomerStatement $statement): JsonResponse
    {
        $record = $this->customer($customer);
        $date = fn (string $key) => is_string($request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query($key)) ? $request->query($key) : null;

        return response()->json([
            'customer' => (new RowResource($record))->resolve(),
            ...$statement->build($record, $date('from'), $date('to')),
        ]);
    }

    private function customer(int $id): Customer
    {
        $record = Customer::query()->findOrFail($id);
        Gate::authorize('view', $record);

        return $record;
    }
}
