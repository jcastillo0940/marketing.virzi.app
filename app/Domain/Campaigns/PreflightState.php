<?php

namespace App\Domain\Campaigns;

enum PreflightState: string
{
    case Ready = 'ready';
    case Warning = 'warning';
    case Blocked = 'blocked';
}
