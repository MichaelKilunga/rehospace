<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\LoginController;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Sets the owner's admin password from the server (typed hidden, never shown or logged). */
class OwnerPassword extends Command
{
    protected $signature = 'hub:owner-password';

    protected $description = 'Set the owner admin password (sign-in by email without SMS)';

    public function handle(): int
    {
        $this->line('Sign-in email: '.config('hub.owner_email').' (HUB_OWNER_EMAIL)');
        $password = (string) $this->secret('New password (10 or more characters)');
        if (mb_strlen($password) < 10) {
            $this->error('Too short: use 10 or more characters.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Type it again')) {
            $this->error('The two passwords do not match.');

            return self::FAILURE;
        }

        Setting::put(LoginController::PASSWORD, Hash::make($password));
        AuditLog::record('admin.password_set', null, ['via' => 'console']);
        $this->info('Password saved.');

        return self::SUCCESS;
    }
}
