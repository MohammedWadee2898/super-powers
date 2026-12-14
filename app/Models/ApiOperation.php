<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A write made through API v2, kept by the operation id the app gave it
 * (see App\Support\Api\OperationLedger).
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
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'locked_until' => 'datetime',
            'status_code' => 'integer',
        ];
    }
}
