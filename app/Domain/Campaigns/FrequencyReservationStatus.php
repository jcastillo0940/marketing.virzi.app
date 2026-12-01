<?php

namespace App\Domain\Campaigns;

enum FrequencyReservationStatus: string
{
    case Reserved = 'reserved';
    case Deferred = 'deferred';
    case Stopped = 'stopped';
}
