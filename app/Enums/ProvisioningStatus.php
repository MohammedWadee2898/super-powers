<?php

namespace App\Enums;

enum ProvisioningStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
