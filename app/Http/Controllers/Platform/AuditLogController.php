<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform's audit log, newest first.
 */
class AuditLogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Platform/Audit/Index', [
            'lines' => PlatformAuditLog::query()->with('admin:id,name')->latest('id')->paginate(50)->through(fn (PlatformAuditLog $line): array => self::line($line)),
        ]);
    }

    /**
     * @return array{id: int, action: string, tenantId: ?string, admin: ?string, details: ?array<string, mixed>, ip: ?string, at: string}
     */
    public static function line(PlatformAuditLog $line): array
    {
        return [
            'id' => $line->id,
            'action' => $line->action,
            'tenantId' => $line->tenant_id,
            'admin' => $line->admin?->name,
            'details' => $line->details,
            'ip' => $line->ip_address,
            'at' => $line->created_at->copy()->setTimezone(config('app.business_timezone'))->toDateTimeString(),
        ];
    }
}
