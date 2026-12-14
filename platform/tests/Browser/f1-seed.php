<?php

/*
| F1 browser-test accounts (D-063). Runs ONLY against the throwaway database
| umucyo_f1_browser_test: it refuses umucyo_dev, *_laravel_test and real data.
| Idempotent: re-running finds the same rows; nothing is ever deleted.
|
|   $env:DB_DATABASE='umucyo_f1_browser_test'; C:\xamp84\php\php.exe tests\Browser\f1-seed.php
|
| Every account below uses the local test password in F1_PASSWORD (also read by f1-flows.mjs).
*/

use App\Models\Membership;
use App\Models\Organization;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

const F1_DATABASE = 'umucyo_f1_browser_test';
const F1_PASSWORD = 'Browser-Test-1';

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$actual = (string) DB::scalar('SELECT DATABASE()');
if ($actual !== F1_DATABASE) {
    fwrite(STDERR, "Refused: this script only seeds '".F1_DATABASE."', not '{$actual}'.\n");
    exit(1);
}

$role = fn (string $name): Role => Role::firstOrCreate(['name' => $name]);

$org = function (string $slug, string $name, string $status): Organization {
    return Organization::query()->where('slug', $slug)->first()
        ?? Organization::factory()->create(['slug' => $slug, 'name' => $name, 'status' => $status]);
};

$user = function (string $username, string $name, Organization $home, string $homeRole) use ($role): User {
    return User::query()->where('username', $username)->first()
        ?? User::factory()->create([
            'organization_id' => $home->id,
            'role_id' => $role($homeRole)->id,
            'full_name' => $name,
            'username' => $username,
            'email' => $username.'@example.test',
            'password_hash' => password_hash(F1_PASSWORD, PASSWORD_DEFAULT),
            'status' => 'active',
        ]);
};

$member = function (User $u, Organization $o, string $r) use ($role): void {
    $exists = Membership::query()->where('user_id', $u->id)->where('organization_id', $o->id)->exists();
    if (! $exists) {
        Membership::factory()->create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => $role($r)->id, 'status' => 'active']);
    }
};

$a = $org('f1-akagera', 'Akagera Lounge (test)', 'active');
$b = $org('f1-kivu', 'Kivu Terrace (test)', 'active');
$c = $org('f1-closed', 'Closed Bar (test)', 'suspended');

$owner = $user('f1_owner', 'Aline Uwase', $a, 'owner');
$member($owner, $a, 'owner');
$member($owner, $b, 'cashier');            // two organizations: the switcher appears

foreach ([['f1_manager', 'Eric Mugisha', 'manager'], ['f1_cashier', 'Grace Iradukunda', 'cashier'], ['f1_stock', 'Jean Habimana', 'stock_manager'], ['f1_waiter', 'Claudine Mukamana', 'waiter']] as [$username, $name, $r]) {
    $member($user($username, $name, $a, $r), $a, $r);
}

$closed = $user('f1_closed', 'Paul Nkurunziza', $c, 'cashier');
$member($closed, $c, 'cashier');           // only a suspended organization: sign-in is refused

// D-108: a platform console account (separate guard, P-017), same local test password.
if (! PlatformAdmin::query()->where('username', 'f1_superadmin')->exists()) {
    (new PlatformAdmin(['full_name' => 'Diane Ingabire', 'username' => 'f1_superadmin', 'email' => 'f1_superadmin@example.test']))
        ->forceFill(['password_hash' => password_hash(F1_PASSWORD, PASSWORD_DEFAULT), 'status' => 'active'])->save();
}

echo 'Seeded '.F1_DATABASE.": f1_owner (2 orgs), f1_manager, f1_cashier, f1_stock, f1_waiter (D-102), f1_closed (suspended org), f1_superadmin (platform, D-108)\n";
