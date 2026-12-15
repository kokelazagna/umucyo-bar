<?php

namespace App\Support\Billing;

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * D-120: the platform settings the super admin edits: the seller printed on invoices, the set-up fee and the days
 * until an invoice is due. A saved value wins over config/billing.php. The fee and days apply to new invoices only;
 * the seller block is read when an invoice is printed.
 */
final class PlatformSettings
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{seller_name: ?string, seller_address: ?string, seller_phone: ?string, seller_email: ?string, seller_tin: ?string, setup_fee: int, due_days: int} */
    public function all(): array
    {
        $values = [
            'seller_name' => config('billing.seller.name'),
            'seller_address' => config('billing.seller.address'),
            'seller_phone' => config('billing.seller.phone'),
            'seller_email' => config('billing.seller.email'),
            'seller_tin' => config('billing.seller.tin'),
            'setup_fee' => config('billing.setup_fee'),
            'due_days' => config('billing.due_days'),
        ];
        $values = [...$values, ...PlatformSetting::query()->whereIn('name', array_keys($values))->pluck('value', 'name')->all()];

        return [...$values, 'setup_fee' => (int) $values['setup_fee'], 'due_days' => (int) $values['due_days']];
    }

    public function save(array $data, PlatformAdmin $admin): array
    {
        return DB::transaction(function () use ($data, $admin) {
            $before = $this->all();
            $changes = [];
            foreach (array_intersect_key($data, $before) as $name => $value) {
                if ((string) $before[$name] === (string) $value) {
                    continue;
                }
                $row = PlatformSetting::query()->lockForUpdate()->find($name) ?? new PlatformSetting;
                $row->fill(['name' => $name, 'value' => $value === null ? null : (string) $value, 'updated_by' => $admin->id])
                    ->forceFill(['updated_at' => now()])->save();
                $changes[] = $name.': '.($before[$name] ?? '-').' -> '.($value ?? '-');
            }
            if ($changes !== []) {
                $this->audit->record('platform_settings_update', null, 'platform_settings', null,
                    mb_strimwidth('platform_admin_id: '.$admin->id.'; '.implode('; ', $changes), 0, 250, '…'));
            }

            return $this->all();
        });
    }
}
