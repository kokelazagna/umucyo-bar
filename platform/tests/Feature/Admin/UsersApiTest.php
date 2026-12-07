<?php

namespace Tests\Feature\Admin;

use App\Actions\Admin\SaveUser;
use App\Actions\Admin\ToggleUser;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UsersApiTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    public function test_create_writes_the_user_and_its_membership_in_the_session_organization(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $response = $this->api()->postJson('/api/v1/users', $this->userBody(['username' => 'new_cashier_'.$this->token(), 'organization_id' => 999999]))
            ->assertCreated()->assertJsonMissingPath('data.password_hash')
            ->assertJsonPath('data.role', 'cashier')->assertJsonPath('data.status', 'active')->assertJsonPath('data.home', true);
        $id = $response->json('data.id');

        $user = DB::table('users')->find($id);
        $this->assertSame($org->id, (int) $user->organization_id, 'organization only from the session');
        $this->assertTrue(password_verify('Secret123', $user->password_hash));
        $this->assertStringStartsWith('$2y$', $user->password_hash, 'bcrypt like legacy');
        $membership = DB::table('organization_user')->where('user_id', $id)->get();
        $this->assertCount(1, $membership);
        $this->assertSame([$org->id, (int) $user->role_id, 'active'], [(int) $membership[0]->organization_id, (int) $membership[0]->role_id, $membership[0]->status]);
        $this->assertSame([$user->username.' (cashier)'], $this->audits($org->id, 'user_create'));

        // list: newest first; show
        $list = $this->api()->getJson('/api/v1/users')->assertOk()->json('data');
        $this->assertSame($id, $list[0]['id']);
        $this->assertSame([$id, $owner->id], array_column($list, 'id'));
        $this->api()->getJson("/api/v1/users/{$id}")->assertOk()->assertJsonPath('data.username', $user->username);
        $this->assertSame(DB::table('roles')->orderBy('id')->get(['id', 'name'])->map(fn ($r) => (array) $r)->all(),
            $this->api()->getJson('/api/v1/roles')->assertOk()->json('data'), 'legacy get_roles: id order');
    }

    public function test_update_writes_role_and_status_to_both_tables_and_audits_like_legacy(): void
    {
        [, $org] = $this->actingMember('owner');
        $id = $this->createUser();
        $username = DB::table('users')->where('id', $id)->value('username');

        $body = $this->userBody(['username' => $username, 'email' => '', 'role_id' => $this->role('manager')->id, 'status' => 'inactive',
            'password' => '', 'password_confirmation' => '']);
        $this->api()->putJson("/api/v1/users/{$id}", $body)->assertOk()->assertJsonPath('data.role', 'manager')->assertJsonPath('data.status', 'inactive');
        $user = DB::table('users')->find($id);
        $member = DB::table('organization_user')->where('user_id', $id)->first();
        $this->assertSame([$this->role('manager')->id, 'inactive', null], [(int) $user->role_id, $user->status, $user->email]);
        $this->assertSame([$this->role('manager')->id, 'suspended'], [(int) $member->role_id, $member->status]);
        $this->assertTrue(password_verify('Secret123', $user->password_hash), 'empty password keeps the old one');
        $this->assertSame(["{$username}: cashier -> manager"], $this->audits($org->id, 'role_change'));
        $this->assertSame([], $this->audits($org->id, 'password_reset'));

        $body['password'] = $body['password_confirmation'] = 'Changed2026';
        $body['status'] = 'active';
        $this->api()->putJson("/api/v1/users/{$id}", $body)->assertOk();
        $this->assertTrue(password_verify('Changed2026', DB::table('users')->where('id', $id)->value('password_hash')));
        $this->assertSame('active', DB::table('organization_user')->where('user_id', $id)->value('status'));
        $this->assertSame([$username], $this->audits($org->id, 'password_reset'));
        $this->assertSame([$username, $username], $this->audits($org->id, 'user_update'));

        // toggle: both tables, audit user_inactive / user_active
        $this->api()->postJson("/api/v1/users/{$id}/toggle")->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->assertSame(['inactive', 'suspended'], [DB::table('users')->where('id', $id)->value('status'), DB::table('organization_user')->where('user_id', $id)->value('status')]);
        $this->api()->postJson("/api/v1/users/{$id}/toggle")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame([$username], $this->audits($org->id, 'user_inactive'));
        $this->assertSame([$username], $this->audits($org->id, 'user_active'));
    }

    public function test_self_edit_keeps_your_own_role_and_status_and_you_cannot_deactivate_yourself(): void
    {
        [$owner] = $this->actingMember('owner');
        $this->api()->putJson("/api/v1/users/{$owner->id}", $this->userBody(['username' => $owner->username, 'email' => '',
            'role_id' => $this->role('cashier')->id, 'status' => 'inactive', 'password' => '', 'password_confirmation' => '']))
            ->assertOk()->assertJsonPath('data.role', 'owner')->assertJsonPath('data.status', 'active');
        $this->assertSame(['You cannot deactivate your own account.'], $this->errors($this->api()->postJson("/api/v1/users/{$owner->id}/toggle")));
        $this->api()->getJson('/api/v1/users')->assertOk(); // still signed in as owner
    }

    public function test_the_last_active_owner_is_kept(): void
    {
        // Through the API an owner always counts as an active owner, so the rule only
        // fires for a concurrent change (AdminConcurrencyTest). Here the actions run
        // for an actor that is not an owner, as two racing owners would see it.
        [$owner, , $org] = $this->member('owner');
        [$manager] = $this->member('manager', $org);
        TenantContext::current()->set($org->id);

        $refused = function (callable $call, string $message): void {
            try {
                $call();
                $this->fail('expected: '.$message);
            } catch (ValidationException $e) {
                $this->assertSame([$message], array_merge(...array_values($e->errors())));
            }
        };
        $refused(fn () => app(ToggleUser::class)($owner->id, $manager), 'You cannot deactivate the last active owner.');
        $refused(fn () => app(SaveUser::class)($owner->id, ['full_name' => $owner->full_name, 'username' => $owner->username,
            'email' => (string) $owner->email, 'phone' => '', 'role_id' => $this->role('manager')->id, 'status' => 'active'], $manager), SaveUser::LAST_OWNER);
        $this->assertSame(['owner', 'active'], [DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->where('users.id', $owner->id)->value('roles.name'),
            DB::table('users')->where('id', $owner->id)->value('status')]);

        // with a second active owner both changes pass
        [$second] = $this->member('owner', $org);
        app(ToggleUser::class)($owner->id, $manager);
        $this->assertSame('inactive', DB::table('users')->where('id', $owner->id)->value('status'));
        $this->assertNotNull($second);
    }

    public function test_another_home_organization_keeps_its_account_fields(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $home = $this->organization();
        $guest = $this->foreignMember($home, $org);

        $this->api()->getJson("/api/v1/users/{$guest->id}")->assertOk()->assertJsonPath('data.home', false);
        $same = ['full_name' => $guest->full_name, 'username' => $guest->username, 'email' => (string) $guest->email, 'phone' => (string) $guest->phone,
            'role_id' => $this->role('manager')->id, 'status' => 'active', 'password' => '', 'password_confirmation' => ''];

        $this->api()->putJson("/api/v1/users/{$guest->id}", [...$same, 'full_name' => 'Taken Over'])->assertForbidden()
            ->assertJsonPath('message', SaveUser::NOT_HOME);
        $this->api()->putJson("/api/v1/users/{$guest->id}", [...$same, 'password' => 'Hijack2026', 'password_confirmation' => 'Hijack2026'])->assertForbidden();

        // the role in this organization only: the users row (home organization) is untouched
        $this->api()->putJson("/api/v1/users/{$guest->id}", $same)->assertOk()->assertJsonPath('data.role', 'manager');
        $this->assertSame($this->role('cashier')->id, (int) DB::table('users')->where('id', $guest->id)->value('role_id'));
        $this->assertSame($this->role('cashier')->id, (int) DB::table('organization_user')->where('user_id', $guest->id)->where('organization_id', $home->id)->value('role_id'));

        $this->api()->postJson("/api/v1/users/{$guest->id}/toggle")->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->assertSame('suspended', DB::table('organization_user')->where('user_id', $guest->id)->where('organization_id', $org->id)->value('status'));
        $this->assertSame('active', DB::table('organization_user')->where('user_id', $guest->id)->where('organization_id', $home->id)->value('status'));
        $this->assertSame('active', DB::table('users')->where('id', $guest->id)->value('status'));
        $this->assertNotNull($owner);
    }

    public function test_unknown_ids_and_the_legacy_messages_for_bad_input(): void
    {
        $this->actingMember('owner');
        $this->api()->getJson('/api/v1/users/999999999')->assertNotFound()->assertJsonPath('message', 'User not found.');
        $this->api()->postJson('/api/v1/users/999999999/toggle')->assertNotFound();
        $this->api()->putJson('/api/v1/users/999999999', $this->userBody())->assertNotFound();

        $messages = $this->errors($this->api()->postJson('/api/v1/users', $this->userBody([
            'full_name' => 'A', 'username' => 'x', 'email' => 'nope', 'phone' => '12', 'role_id' => 999, 'status' => 'banned',
            'password' => 'abc', 'password_confirmation' => 'abc'])));
        sort($messages);
        $this->assertSame([
            'Choose a role.', 'Choose a valid status.', 'Email address is not valid.', 'Full name is required (2 to 120 characters).',
            'Password must be at least 8 characters with at least one letter and one digit.', 'Phone number is not valid.',
            'Username must be 3 to 50 characters: letters, digits, dot, dash or underscore.',
        ], $messages);
        $this->assertSame(0, User::query()->where('full_name', 'A')->count());
    }
}
