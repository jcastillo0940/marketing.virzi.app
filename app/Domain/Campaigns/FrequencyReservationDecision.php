<?php

namespace App\Domain\Campaigns;

use Carbon\CarbonImmutable;

final readonly class FrequencyReservationDecision
{
    public function __construct(
        public FrequencyReservationStatus $status,
        public ?CarbonImmutable $retryAt = null,
    ) {}
}
