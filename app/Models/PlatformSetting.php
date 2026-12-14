<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A setting of the platform itself (its identity), kept in the central
 * database under a key, so the panel changes it without editing files.
 */
#[Fillable(['key', 'value'])]
class PlatformSetting extends Model
{
    use CentralConnection;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
