<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * The owners' digest of one day (platform:daily-digest): kept for the
 * panel's overview, and its day claimed so it is sent once.
 *
 * @property array<string, mixed> $summary
 */
#[Fillable(['day', 'summary'])]
class DailyDigest extends Model
{
    use CentralConnection;

    protected $table = 'platform_digests';

    protected function casts(): array
    {
        return ['day' => 'date', 'summary' => 'array'];
    }
}
