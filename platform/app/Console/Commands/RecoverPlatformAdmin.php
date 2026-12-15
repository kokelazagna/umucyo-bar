<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use App\Models\PlatformPasswordReset;
use App\Services\AuditLogger;
use App\Support\Auth\SecondFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * D-120: the last resort for a platform administrator who lost the password together with the phone and the
 * backup codes. Run by the server operator. Sets a new password (prompted, hidden) and turns the authenticator app
 * off, so it must be set up again. Every open session of the account ends. Does not enable a disabled account.
 */
class RecoverPlatformAdmin extends Command
{
    protected $signature = 'umucyo:platform-admin:recover {--username= : Login name}';

    protected $description = 'Set a new password for a SUPER_ADMIN and turn its authenticator app off (operator only)';

    public function handle(AuditLogger $audit, SecondFactor $secondFactor): int
    {
        $admin = PlatformAdmin::query()->where('username', $this->option('username') ?: $this->ask('Username'))->first();
        if ($admin === null) {
            $this->error('No platform admin has this username.');

            return self::FAILURE;
        }
        $data = [
            'password' => $this->secret('New password (at least 12 characters)'),
            'password_confirmation' => $this->secret('Repeat the password'),
        ];
        $validator = Validator::make($data, ['password' => ['required', 'string', 'min:12', 'max:255', 'confirmed']]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($admin, $data, $audit, $secondFactor) {
            $admin->forceFill(['password_hash' => password_hash($data['password'], PASSWORD_BCRYPT)])->save();
            PlatformPasswordReset::query()->whereKey($admin->id)->delete();
            $secondFactor->disable($admin);
            $audit->record('platform_admin_recovered', null, 'platform_admin', $admin->id,
                $admin->username.'; by the server operator; platform_admin_id: '.$admin->id);
        });
        $this->info("New password set for {$admin->username}. The authenticator app is off: set it up again on the Profile page.");

        return self::SUCCESS;
    }
}
