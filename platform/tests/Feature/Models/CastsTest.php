<?php

namespace Tests\Feature\Models;

use App\Enums\ActiveStatus;
use App\Enums\SalesChannel;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CastsTest extends TestCase
{
    use DatabaseTransactions, TenantFixtures;

    public function test_money_and_cost_round_trip_as_exact_strings_and_quantities_as_int(): void
    {
        [$org] = $this->organizationWithUser();
        $product = $this->productFor($org, 'CT-1');
        $this->tenant()->set($org->id);
        $product->update(['avg_cost' => '1234.5678', 'selling_price' => '99999999999.99']);

        $fresh = Product::findOrFail($product->id);
        $this->assertSame('1234.5678', $fresh->avg_cost);
        $this->assertSame('99999999999.99', $fresh->selling_price);
        $this->assertSame(10, $fresh->quantity_in_stock);
        $this->assertSame(ActiveStatus::Active, $fresh->status);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->created_at);
    }

    public function test_upper_case_enum_values_and_datetimes_round_trip(): void
    {
        [$org, $user] = $this->organizationWithUser();
        $this->tenant()->set($org->id);

        $order = Order::create(['sales_channel' => SalesChannel::WalkIn, 'created_by' => $user->id, 'state' => 'draft'])->refresh();

        $this->assertSame(SalesChannel::WalkIn, $order->sales_channel);
        $this->assertSame('WALK_IN', $order->getRawOriginal('sales_channel'));
        $this->assertInstanceOf(CarbonInterface::class, $order->created_at);
    }

    public function test_the_user_maps_to_the_legacy_columns(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertSame('password_hash', $user->getAuthPasswordName());
        $this->assertTrue(password_verify('test-password', $user->getAuthPassword()));
        $this->assertArrayNotHasKey('password_hash', $user->toArray(), 'The hash must never be serialized.');
        $this->assertSame('', $user->getRememberTokenName());
        $this->assertSame(ActiveStatus::Active, $user->status);
    }
}
