<?php

namespace App\Jobs;

use App\Domain\Campaigns\NewsletterOutbox;
use App\Domain\Campaigns\PublishNewsletterOutbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class PrepareNewsletterRun implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $runId)
    {
        $this->onQueue('campaigns');
    }

    public function handle(NewsletterOutbox $outbox, PublishNewsletterOutbox $publisher): void
    {
        if (! app()->environment('local', 'testing', 'production')) {
            return;
        }

        $batch = [];
        foreach (DB::table('newsletter_deliveries')->where('newsletter_run_id', $this->runId)
            ->where('status', 'pending')->orderBy('id')->lazyById(100) as $delivery) {
            $batch[] = (int) $delivery->id;
            if (count($batch) === 100) {
                if (! $this->enqueueBatch($batch, $outbox)) {
                    return;
                }
                $batch = [];
            }
        }

        if ($batch !== [] && ! $this->enqueueBatch($batch, $outbox)) {
            return;
        }

        $publisher->dispatchDue();
    }

    /** @param list<int> $deliveryIds */
    private function enqueueBatch(array $deliveryIds, NewsletterOutbox $outbox): bool
    {
        return DB::transaction(function () use ($deliveryIds, $outbox): bool {
            $run = DB::table('newsletter_runs')->where('id', $this->runId)->lockForUpdate()->first(['status']);
            if ($run?->status !== 'queued') {
                return false;
            }

            $outbox->enqueueDeliveries($deliveryIds);
            DB::table('newsletter_runs')->where(['id' => $this->runId, 'status' => 'queued'])
                ->update(['updated_at' => now()]);

            return true;
        });
    }
}
