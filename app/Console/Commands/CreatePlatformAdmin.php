<?php

namespace App\Console\Commands;

use App\Enums\PlatformRole;
use App\Models\PlatformAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:admin
        {email : The account\'s email, used to sign in to the panel}
        {name : The account holder\'s name}
        {--role=owner : owner, support or finance}';

    protected $description = 'Add a Super Powers account for the platform panel; its password is made here and shown once';

    public function handle(): int
    {
        $data = ['email' => strtolower((string) $this->argument('email')), 'name' => (string) $this->argument('name'), 'role' => (string) $this->option('role')];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', Rule::unique(PlatformAdmin::class, 'email')],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::enum(PlatformRole::class)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        PlatformAdmin::query()->create([...$data, 'password' => $password]);

        $this->components->info("The {$data['role']} account {$data['email']} can sign in at /panel/login on the platform's domain.");
        $this->components->twoColumnDetail('Password (shown once)', $password);

        return self::SUCCESS;
    }
}
