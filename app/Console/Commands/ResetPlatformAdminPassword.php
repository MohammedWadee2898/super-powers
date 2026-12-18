<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResetPlatformAdminPassword extends Command
{
    protected $signature = 'platform:password
        {email : The panel account\'s email}';

    protected $description = 'Give a platform panel account a new password (shown once) and sign it out everywhere';

    public function handle(): int
    {
        $admin = PlatformAdmin::query()->where('email', strtolower((string) $this->argument('email')))->first();

        if ($admin === null) {
            $this->components->error('No panel account has that email.');

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        $admin->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        // Its open panel sessions end too (the central sessions are keyed by the platform guard's id).
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $admin->getKey())->delete();
        }

        $this->components->info("{$admin->email} has a new password and is signed out everywhere.");
        $this->components->twoColumnDetail('Password (shown once)', $password);

        return self::SUCCESS;
    }
}
