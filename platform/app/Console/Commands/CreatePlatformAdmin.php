<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the first SUPER_ADMIN (P-017): run by the server operator. Since
 * B13 G3 (D-056) an active SUPER_ADMIN can also add others (platform/admins).
 * The password is prompted (hidden), never passed as an argument, logged or
 * stored anywhere but as a bcrypt hash. No seeder, no web sign-up.
 */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'umucyo:platform-admin:create
        {--username= : Login name}
        {--email= : E-mail address}
        {--full-name= : Full name}';

    protected $description = 'Create a SUPER_ADMIN platform account (operator only; prompts for the password)';

    public function handle(AuditLogger $audit): int
    {
        $data = [
            'full_name' => $this->option('full-name') ?: $this->ask('Full name'),
            'username' => $this->option('username') ?: $this->ask('Username'),
            'email' => $this->option('email') ?: $this->ask('E-mail'),
            'password' => $this->secret('Password (at least 12 characters)'),
            'password_confirmation' => $this->secret('Repeat the password'),
        ];

        $validator = Validator::make($data, [
            'full_name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.-]+$/', 'unique:platform_admins,username'],
            'email' => ['required', 'email', 'max:120', 'unique:platform_admins,email'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = new PlatformAdmin([
            'full_name' => $data['full_name'],
            'username' => $data['username'],
            'email' => $data['email'],
        ]);
        $admin->forceFill(['password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'status' => 'active'])->save();

        $audit->record('platform_admin_created', details: 'platform_admin_id: '.$admin->id);
        $this->info("Platform admin #{$admin->id} ({$admin->username}) created.");

        return self::SUCCESS;
    }
}
