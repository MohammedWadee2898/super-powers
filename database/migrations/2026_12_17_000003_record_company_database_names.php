<?php

use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;

/**
 * Every company keeps the name of its database. One made on a hosting
 * panel (tenants:create --existing-database) without --database kept none:
 * its name came from TENANCY_DATABASE_PREFIX on every request, so a later
 * change of the prefix would have pointed it at a missing database (and a
 * restore at a new, empty one). The name it uses now is written down.
 */
return new class extends Migration
{
    public function up(): void
    {
        Tenant::query()->orderBy('id')->each(function (Tenant $tenant): void {
            if ($tenant->getInternal('db_name') === null) {
                $tenant->setInternal('db_name', $tenant->database()->getName());
                $tenant->save();
            }
        });
    }

    public function down(): void
    {
        //
    }
};
