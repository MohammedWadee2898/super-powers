<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A write made through API v2, kept by the operation id the app gave it
 * (see App\Support\Api\OperationLedger), for 30 days (`tenants:prune`).
 *
 * @property string $operation_id
 * @property int $user_id
 * @property string $route
 * @property string $fingerprint
 * @property ?int $status_code
 * @property ?string $response
 */
#[Fillable(['operation_id', 'user_id', 'route', 'fingerprint', 'locked_until', 'status_code', 'response'])]
class ApiOperation extends Model
{
    use MassPrunable;

    /** How long an operation is kept: far longer than any app keeps a write to retry. */
    public const KEEP_DAYS = 30;

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'locked_until' => 'datetime',
            'status_code' => 'integer',
        ];
    }
}
