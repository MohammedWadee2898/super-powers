<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * The owners' digest of one day (platform:daily-digest): kept for the
 * panel's overview, and its day claimed so it is made once; mailed to the
 * owners once (`emailed_at`), tried again each hour until it is.
 *
 * @property array<string, mixed> $summary
 */
#[Fillable(['day', 'summary', 'emailed_at'])]
class DailyDigest extends Model
{
    use CentralConnection;

    protected $table = 'platform_digests';

    protected function casts(): array
    {
        return ['day' => 'date', 'summary' => 'array', 'emailed_at' => 'datetime'];
    }
}
