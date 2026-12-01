<?php

namespace App\Domain\Campaigns;

use Carbon\CarbonImmutable;

final readonly class DeliveryQuotaDecision
{
    public function __construct(public bool $allowed, public ?CarbonImmutable $retryAt = null) {}
}
