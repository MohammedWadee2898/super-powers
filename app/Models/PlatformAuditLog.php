<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * What was done in the platform panel, by whom and to which company:
 * sign-ins, companies created, suspended or resumed, plans changed.
 * Lines are only ever added.
 */
#[Fillable(['platform_admin_id', 'action', 'tenant_id', 'details', 'ip_address'])]
class PlatformAuditLog extends Model
{
    use CentralConnection;

    protected $table = 'platform_audit_log';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /**
     * Record an action of the signed-in platform account (or of the given one).
     *
     * @param  array<string, mixed>  $details
     */
    public static function record(string $action, ?string $tenantId = null, array $details = [], ?PlatformAdmin $admin = null): self
    {
        return self::query()->create([
            'platform_admin_id' => ($admin ?? auth('platform')->user())?->getKey(),
            'action' => $action,
            'tenant_id' => $tenantId,
            'details' => $details === [] ? null : $details,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * @return BelongsTo<PlatformAdmin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
