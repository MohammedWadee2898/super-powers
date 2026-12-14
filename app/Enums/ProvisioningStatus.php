<?php

namespace App\Enums;

enum ProvisioningStatus: string
{
    case Pending = 'pending';
    /** Claimed by one run of ProvisionCompany: no other run may take it. */
    case Running = 'running';
    case Ready = 'ready';
    case Failed = 'failed';

    /**
     * Still being made: its code and address are taken.
     *
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return [self::Pending, self::Running];
    }
}
