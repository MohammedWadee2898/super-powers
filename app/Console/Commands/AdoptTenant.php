<?php

namespace App\Console\Commands;

use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Console\Command;
use Throwable;

use function Laravel\Prompts\password;

/**
 * Brings the single-company install (MA) onto the platform as its first
 * company, on its own database as it is. The steps, in order:
 *
 * 1. Back up (backup:run) and let the queue empty (queue:work --stop-when-empty):
 *    jobs still waiting in the install's own `jobs` table are not run afterwards.
 * 2. Make an empty database for the platform and point DB_DATABASE (or DB_URL)
 *    at it; the install's database keeps its name and its data.
 * 3. Deploy, then `php artisan migrate --force`: only the platform's tables.
 * 4. `php artisan tenants:adopt ma "MA" --domain=<its address> --database=<its database>`
 *    (with --db-host/--db-port/--db-username/--db-password when it is on another server).
 *    Its branches' addresses come with it and its files move into tenantma/ on each disk.
 * 5. `php artisan tenants:migrate-all` on every deployment from now on: it finds
 *    nothing to run on the adopted database, whose migrations have all run.
 */
class AdoptTenant extends Command
{
    protected $signature = 'tenants:adopt
        {id : The company code (ma)}
        {name : The company name}
        {--domain=* : Its addresses, the main one first (its branches\' addresses are added from its database)}
        {--database= : The existing database\'s name}
        {--db-host= : Its database server, when not the central one}
        {--db-port= : The port of that server}
        {--db-username= : The database user, when not the central one}
        {--db-password : Ask for that user\'s password (kept encrypted)}
        {--keep-files : Leave the files where they are (they must then be moved into tenant<id>/ by hand)}';

    protected $description = 'Bring an existing single-company database in as a company, as it is: no migration, no seeding, no data changed; its files move into its folder on each disk';

    public function handle(TenantProvisioner $provisioner): int
    {
        $domains = array_values(array_filter((array) $this->option('domain')));

        if ($domains === [] || ! $this->option('database')) {
            $this->components->error('Give the existing --database and at least one --domain.');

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
            $adopted = $provisioner->adopt((string) $this->argument('id'), (string) $this->argument('name'), $domains, $database, ! $this->option('keep-files'));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('The company '.$this->argument('id').' is in, on its database as it was.');
        $this->components->bulletList($adopted['domains']);
        $this->components->twoColumnDetail('Files moved into its folder', (string) $adopted['files']);
        $this->components->warn('Next: point those addresses at this server, and set TENANCY_CENTRAL_DOMAINS to the platform\'s own.');

        return self::SUCCESS;
    }
}
