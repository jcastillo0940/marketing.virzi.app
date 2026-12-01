<?php

namespace App\Domain\Reports;

final readonly class CampaignReportRow
{
    public function __construct(
        public int $runId,
        public string $campaignName,
        public string $subject,
        public string $segmentName,
        public string $status,
        public string $createdAt,
        public int $eligible,
        public int $accepted,
        public int $deliveredConfirmed,
        public int $uniqueOpens,
        public int $uniqueClicks,
        public int $unsubscribes,
        public int $tracked,
    ) {}
}
