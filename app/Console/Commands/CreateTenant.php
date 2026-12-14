<?php

namespace App\Console\Commands;

use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Console\Command;
use Throwable;

use function Laravel\Prompts\password;

class CreateTenant extends Command
{
    protected $signature = 'tenants:create
        {id : The company code, used in its address and database name (ma, north-power)}
        {name : The company name}
        {--domain= : Its address (default: <id>.TENANCY_SUBDOMAIN_BASE)}
        {--database= : Its database name (default: TENANCY_DATABASE_PREFIX followed by the code)}
        {--existing-database : Use a database already made on the hosting panel instead of creating one}
        {--db-host= : Its database server, when not the central one}
        {--db-port= : The port of that server}
        {--db-username= : The database user, when not the central one}
        {--db-password : Ask for that user\'s password (kept encrypted)}
        {--admin-username=admin : The first Super Admin\'s username}
        {--admin-name=مدير الشركة : The first Super Admin\'s name}';

    protected $description = 'Add a company: its record and address, its database (created, or one made beforehand), its tables, the permissions list and its first Super Admin';

    public function handle(TenantProvisioner $provisioner): int
    {
        $id = (string) $this->argument('id');
        $domain = $this->option('domain') ?: $this->defaultDomain($id);

        if ($domain === null) {
            $this->components->error('Give --domain, or set TENANCY_SUBDOMAIN_BASE for the default address.');

            return self::FAILURE;
        }

        $database = [
            'name' => $this->option('database'),
            'host' => $this->option('db-host'),
            'port' => $this->option('db-port'),
            'username' => $this->option('db-username'),
            'password' => $this->option('db-password') ? password('The database password') : null,
        ];

        try {
            $password = $provisioner->create($id, (string) $this->argument('name'), $domain, $database, ! $this->option('existing-database'), (string) $this->option('admin-username'), (string) $this->option('admin-name'));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("The company {$id} is ready at {$domain}.");
        $this->components->twoColumnDetail('Super Admin', (string) $this->option('admin-username'));
        $this->components->twoColumnDetail('Password (shown once)', $password);

        return self::SUCCESS;
    }

    private function defaultDomain(string $id): ?string
    {
        $base = config('tenancy.subdomain_base');

        return filled($base) ? strtolower("{$id}.{$base}") : null;
    }
}
