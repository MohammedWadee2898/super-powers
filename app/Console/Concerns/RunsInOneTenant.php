<?php

namespace App\Console\Concerns;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A command that works on one company's data (its identity, its
 * subscriptions) and so is run inside it: `php artisan tenants:run
 * <command> --tenants=<code>`. Outside any company it does nothing and
 * says how, rather than write to the platform's own storage.
 */
trait RunsInOneTenant
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (! tenancy()->initialized) {
            $this->components->error("This works on one company: php artisan tenants:run {$this->getName()} --tenants=<code> (arguments with --argument=, options with --option=).");

            return self::FAILURE;
        }

        return parent::execute($input, $output);
    }
}
