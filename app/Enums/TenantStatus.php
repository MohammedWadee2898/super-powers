<?php

namespace App\Enums;

enum TenantStatus: string
{
    /** The company's site, app and scheduled work run. */
    case Active = 'active';

    /** Closed by the platform: its addresses answer that the company's account is stopped, and nothing runs for it. Its data is kept. */
    case Suspended = 'suspended';
}
