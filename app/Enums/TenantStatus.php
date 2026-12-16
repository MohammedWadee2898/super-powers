<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TenantStatus: string
{
    use HasOptions;

    /** On a free trial: open as an active company until the platform says otherwise. */
    case Trial = 'trial';

    /** The company's site, app and scheduled work run. */
    case Active = 'active';

    /** Closed by the platform: its addresses answer that the company's account is stopped, and nothing runs for it. Its data is kept. */
    case Suspended = 'suspended';

    /** Its subscription ended: closed as a suspended company is, its data kept. */
    case Cancelled = 'cancelled';

    /** Suspended long enough to be put away (platform:archive-companies, after a final backup): closed, its data kept until the owner deletes it from the panel. */
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Company on trial',
            self::Active => 'Company active',
            self::Suspended => 'Company suspended',
            self::Cancelled => 'Company cancelled',
            self::Archived => 'Company archived',
        };
    }

    /** Whether the company's site, app and scheduled work run. */
    public function isOpen(): bool
    {
        return $this === self::Active || $this === self::Trial;
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Trial, self::Active];
    }

    /**
     * Closed by the platform or its end, before the archive: archived after
     * platform.archive_after_days (platform:archive-companies), or at once
     * from the panel.
     *
     * @return list<self>
     */
    public static function closed(): array
    {
        return [self::Suspended, self::Cancelled];
    }
}
