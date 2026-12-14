<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsInEveryTenant;
use Illuminate\Database\Console\PruneCommand;

/**
 * Laravel's model:prune, in every active company's database (the prunable
 * models, such as API v2's operation records, live there).
 */
class PruneCompanyModels extends PruneCommand
{
    use RunsInEveryTenant;

    protected $signature = 'tenants:prune
                                {--model=* : Class names of the models to be pruned}
                                {--except=* : Class names of the models to be excluded from pruning}
                                {--path=* : Absolute path(s) to directories where models are located}
                                {--chunk=1000 : The number of models to retrieve per chunk of models to be deleted}
                                {--pretend : Display the number of prunable records found instead of deleting them}';

    protected $description = 'Prune the models that are no longer needed, in every company';
}
