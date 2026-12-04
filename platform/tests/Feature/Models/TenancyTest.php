<?php

namespace Tests\Feature\Models;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Support\Tenancy\TenantContextMissing;
use App\Support\Tenancy\TenantViolation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use DatabaseTransactions, TenantFixtures;

    public function test_reads_are_limited_to_the_current_organization(): void
    {
        [$a] = $this->organizationWithUser();
        [$b] = $this->organizationWithUser();
        $pa = $this->productFor($a, 'TA-1');
        $pb = $this->productFor($b, 'TB-1');

        $this->tenant()->set($a->id);
        $this->assertSame([$pa->id], Product::pluck('id')->all());
        $this->assertNull(Product::find($pb->id), 'Another organization\'s product must be invisible.');
        $this->assertSame(1, Category::count());

        $this->tenant()->set($b->id);
        $this->assertSame([$pb->id], Product::pluck('id')->all());
    }

    public function test_queries_fail_closed_without_a_context(): void
    {
        $this->expectException(TenantContextMissing::class);
        Product::count();
    }

    public function test_inserts_fail_closed_without_a_context(): void
    {
        $this->expectException(TenantContextMissing::class);
        Category::create(['name' => 'No context', 'status' => 'active']);
    }

    public function test_insert_takes_the_organization_from_the_context_and_ignores_mass_assignment(): void
    {
        [$a] = $this->organizationWithUser();
        [$b] = $this->organizationWithUser();
        $this->tenant()->set($a->id);

        $category = Category::create(['name' => 'Mass', 'status' => 'active', 'organization_id' => $b->id]);

        $this->assertSame($a->id, $category->organization_id);
        $this->assertSame($a->id, (int) Category::withoutGlobalScopes()->whereKey($category->id)->value('organization_id'));
    }

    public function test_creating_for_another_organization_is_refused(): void
    {
        [$a] = $this->organizationWithUser();
        [$b] = $this->organizationWithUser();
        $this->tenant()->set($a->id);

        $category = new Category(['name' => 'Forced', 'status' => 'active']);
        $category->organization_id = $b->id;

        $this->expectException(TenantViolation::class);
        $category->save();
    }

    public function test_the_organization_of_a_record_cannot_change(): void
    {
        [$a] = $this->organizationWithUser();
        [$b] = $this->organizationWithUser();
        $product = $this->productFor($a, 'TA-2');
        $this->tenant()->set($a->id);

        $product->organization_id = $b->id;
        $this->expectException(TenantViolation::class);
        $product->save();
    }

    public function test_bulk_inserts_that_skip_the_organization_hook_are_refused(): void
    {
        [$a] = $this->organizationWithUser();
        $this->tenant()->set($a->id);

        $this->expectException(TenantViolation::class);
        Category::insert(['organization_id' => $a->id, 'name' => 'Raw', 'status' => 'active']);
    }

    public function test_bulk_updates_stay_inside_the_organization(): void
    {
        [$a] = $this->organizationWithUser();
        [$b] = $this->organizationWithUser();
        $this->productFor($a, 'TA-3');
        $pb = $this->productFor($b, 'TB-3');

        $this->tenant()->set($a->id);
        Product::query()->update(['min_stock' => 99]);

        $this->assertSame(2, (int) Product::withoutGlobalScopes()->whereKey($pb->id)->value('min_stock'));
    }

    public function test_relationships_of_a_scoped_parent_stay_in_its_organization(): void
    {
        [$a] = $this->organizationWithUser();
        $product = $this->productFor($a, 'TA-4');
        $this->tenant()->set($a->id);

        $loaded = Product::with('category')->findOrFail($product->id);
        $this->assertSame($a->id, $loaded->category->organization_id);
    }

    public function test_platform_audit_events_may_have_no_organization_but_tenant_events_get_one(): void
    {
        $platform = AuditLog::create(['action' => 'login_failed', 'details' => 'test']);
        $this->assertNull($platform->organization_id);

        [$a, $user] = $this->organizationWithUser();
        $this->tenant()->set($a->id);
        $event = AuditLog::create(['user_id' => $user->id, 'action' => 'test_event']);
        $this->assertSame($a->id, $event->organization_id);
        $this->assertSame([$event->id], AuditLog::pluck('id')->all(), 'Platform rows are not visible to a tenant.');
    }

    public function test_run_for_restores_the_previous_context(): void
    {
        [$a] = $this->organizationWithUser();
        [$b] = $this->organizationWithUser();
        $this->tenant()->set($a->id);

        $inner = $this->tenant()->runFor($b->id, fn () => $this->tenant()->id());

        $this->assertSame($b->id, $inner);
        $this->assertSame($a->id, $this->tenant()->id());
    }
}
