<?php

namespace App\Actions\Customers;

use App\Models\Customer;
use App\Services\AuditLogger;
use App\Support\Catalog\LegacyCodes;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a customer (legacy customer_controller.php `customer_save`,
 * customer_model.php `create_customer`/`update_customer`) with the legacy
 * audit rows: `customer_create`, or `credit_limit_change` (when the limit
 * changed) followed by `customer_update`.
 *
 * current_debt is never edited here; it only changes through sales and
 * repayments (B6/B7).
 */
class SaveCustomer
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{full_name: string, phone: ?string, address: ?string, credit_limit: string, status: string} $data */
    public function create(array $data, ?int $userId): Customer
    {
        $customer = Customer::create([...$data, 'customer_code' => LegacyCodes::nextCustomerCode()]);
        $this->audit->record('customer_create', $userId, 'customer', $customer->id, $data['full_name']);

        return $customer;
    }

    /** @param array{full_name: string, phone: ?string, address: ?string, credit_limit: string, status: string} $data */
    public function update(Customer $customer, array $data, ?int $userId): Customer
    {
        $oldLimit = DB::transaction(function () use ($customer, $data): string {
            /** @var Customer $locked */
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->getKey());
            $oldLimit = (string) $locked->credit_limit;
            $locked->fill($data)->save();

            return $oldLimit;
        });

        if ((float) $oldLimit != (float) $data['credit_limit']) {
            $this->audit->record('credit_limit_change', $userId, 'customer', $customer->id,
                $data['full_name'].': '.$oldLimit.' -> '.$data['credit_limit']);
        }
        $this->audit->record('customer_update', $userId, 'customer', $customer->id, $data['full_name']);

        return $customer->refresh();
    }
}
