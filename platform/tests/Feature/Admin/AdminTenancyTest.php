<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminTenancyTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    public function test_another_organizations_users_audit_rows_and_name_are_out_of_reach(): void
    {
        [$stranger, $otherOrg] = $this->actingMember('owner');
        [$foreign] = $this->member('cashier', $otherOrg);
        DB::table('audit_logs')->insert(['organization_id' => $otherOrg->id, 'user_id' => $stranger->id, 'action' => 'zz_foreign_event', 'details' => 'foreign']);

        [$owner, $org] = $this->actingMember('owner');
        foreach ([['GET', "/api/v1/users/{$foreign->id}"], ['PUT', "/api/v1/users/{$foreign->id}"], ['POST', "/api/v1/users/{$foreign->id}/toggle"],
            ['GET', "/api/v1/users/{$stranger->id}"], ['POST', "/api/v1/users/{$stranger->id}/toggle"]] as [$method, $path]) {
            $this->api()->json($method, $path, $this->userBody(['username' => $foreign->username]))->assertNotFound();
        }
        $this->assertSame('active', DB::table('users')->where('id', $foreign->id)->value('status'));
        $this->assertSame('active', DB::table('users')->where('id', $stranger->id)->value('status'));

        $ids = array_column($this->api()->getJson('/api/v1/users?per_page=100')->assertOk()->json('data'), 'id');
        $this->assertSame([$owner->id], $ids);

        $this->assertSame([], $this->api()->getJson('/api/v1/audit-logs?action=zz_foreign_event')->assertOk()->json('data'));
        $this->assertSame([], $this->api()->getJson('/api/v1/audit-logs?user='.$stranger->id)->assertOk()->json('data'));
        $this->assertNotContains('zz_foreign_event', $this->api()->getJson('/api/v1/audit-logs/actions')->json('data'));

        // the organization is the session's, whatever the request says
        $this->api()->putJson('/api/v1/organization', ['name' => 'Mine Only', 'organization_id' => $otherOrg->id, 'id' => $otherOrg->id])->assertOk();
        $this->assertSame('Mine Only', DB::table('organizations')->where('id', $org->id)->value('name'));
        $this->assertNotSame('Mine Only', DB::table('organizations')->where('id', $otherOrg->id)->value('name'));
        $this->api()->getJson('/api/v1/organization?organization_id='.$otherOrg->id)->assertOk()->assertJsonPath('data.id', $org->id);

        // a new user always joins the session organization
        $id = $this->createUser(['organization_id' => $otherOrg->id]);
        $this->assertSame($org->id, (int) DB::table('users')->where('id', $id)->value('organization_id'));
        $this->assertSame([$org->id], DB::table('organization_user')->where('user_id', $id)->pluck('organization_id')->map(fn ($v) => (int) $v)->all());

        // global uniqueness (D-013) answers with the legacy message, without showing the other organization
        $this->assertSame(['This username is already taken.'], $this->errors($this->api()->postJson('/api/v1/users', $this->userBody(['username' => $foreign->username]))));
    }
}
