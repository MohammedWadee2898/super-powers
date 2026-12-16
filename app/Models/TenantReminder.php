<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A renewal reminder sent to a company: one per end date and threshold
 * (platform:send-reminders), claimed before it is sent so it goes once.
 */
#[Fillable(['tenant_id', 'ends_on', 'days_before'])]
class TenantReminder extends Model
{
    use CentralConnection;

    protected function casts(): array
    {
        return ['ends_on' => 'date', 'days_before' => 'integer'];
    }
}
