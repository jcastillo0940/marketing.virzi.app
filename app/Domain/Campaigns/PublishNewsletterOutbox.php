<?php

namespace App\Domain\Campaigns;

use App\Jobs\DeliverLocalNewsletter;
use App\Jobs\PrepareNewsletterRun;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishNewsletterOutbox
{
    public function __construct(
        private readonly NewsletterOutbox $outbox,
        private readonly Dispatcher $dispatcher,
    ) {}

    public function publishRun(int $runId): bool
    {
        if (! app()->environment('local', 'testing', 'production')) {
            return false;
        }

        $eventId = DB::table('newsletter_outbox')
            ->where('event_key', NewsletterOutbox::eventKey($runId))->value('id');

        return $eventId === null ? false : $this->publish((int) $eventId);
    }

    public function dispatchDue(int $limit = 100): int
    {
        if (! app()->environment('local', 'testing', 'production')) {
            return 0;
        }

        $this->recoverStaleRuns();
        DB::table('newsletter_outbox')->where('status', 'publishing')
            ->where('locked_at', '<', now()->subMinutes(2))
            ->update(['status' => 'pending', 'locked_at' => null, 'available_at' => now(), 'updated_at' => now()]);

        $ids = DB::table('newsletter_outbox')->where('status', 'pending')
            ->where('available_at', '<=', now())->orderBy('id')->limit(min(max($limit, 1), 500))->pluck('id');

        $published = 0;
        foreach ($ids as $id) {
            if ($this->publish((int) $id)) {
                $published++;
            }
        }

        return $published;
    }

    private function publish(int $eventId): bool
    {
        if (! app()->environment('local', 'testing', 'production')) {
            return false;
        }

        $lease = now();
        $event = DB::transaction(function () use ($eventId, $lease): ?object {
            $row = DB::table('newsletter_outbox')->where('id', $eventId)->lockForUpdate()->first();
            if ($row === null || $row->status !== 'pending' || $row->available_at > $lease->toDateTimeString()) {
                return null;
            }

            DB::table('newsletter_outbox')->where('id', $eventId)->update([
                'status' => 'publishing',
                'attempts' => $row->attempts + 1,
                'locked_at' => $lease,
                'updated_at' => $lease,
            ]);

            return $row;
        });

        if ($event === null) {
            return false;
        }

        try {
            $payload = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($payload)) {
                throw new \UnexpectedValueException('Invalid newsletter outbox payload.');
            }
            $job = match ([$event->event_type, $event->aggregate_type]) {
                ['newsletter.run.dispatch', 'newsletter_run'] => $this->runJob($payload, (int) $event->aggregate_id),
                ['newsletter.delivery.dispatch', 'newsletter_delivery'] => $this->deliveryJob($payload, (int) $event->aggregate_id),
                default => throw new \UnexpectedValueException('Invalid newsletter outbox event type.'),
            };

            $this->dispatcher->dispatch($job);
        } catch (Throwable) {
            $attempt = min((int) $event->attempts, 5);
            $delay = min(900, 30 * (2 ** max(0, $attempt - 1)));
            DB::table('newsletter_outbox')->where('id', $eventId)->where('status', 'publishing')->update([
                'status' => 'pending',
                'available_at' => now()->addSeconds($delay),
                'locked_at' => null,
                'last_error_code' => 'dispatch_failed',
                'updated_at' => now(),
            ]);

            return false;
        }

        DB::table('newsletter_outbox')->where('id', $eventId)->where('status', 'publishing')->update([
            'status' => 'published',
            'published_at' => now(),
            'locked_at' => null,
            'last_error_code' => null,
            'updated_at' => now(),
        ]);

        return true;
    }

    private function recoverStaleRuns(): void
    {
        $cutoff = now()->subMinutes(5);
        $runIds = DB::table('newsletter_runs')->where('status', 'queued')->where('updated_at', '<', $cutoff)
            ->orderBy('id')->limit(100)->pluck('id');

        foreach ($runIds as $runId) {
            DB::transaction(function () use ($runId, $cutoff): void {
                $run = DB::table('newsletter_runs')->where('id', $runId)->lockForUpdate()->first();
                if ($run === null || $run->status !== 'queued' || $run->updated_at >= $cutoff->toDateTimeString()) {
                    return;
                }

                $staleDeliveryIds = DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
                    ->where('status', 'submitting')->where('updated_at', '<', $cutoff)
                    ->pluck('id');
                DB::table('newsletter_deliveries')->whereIn('id', $staleDeliveryIds)
                    ->update(['status' => 'unknown', 'updated_at' => now()]);
                DB::table('contact_frequency_reservations')->whereIn('delivery_id', $staleDeliveryIds)
                    ->whereNull('released_at')->whereNull('consumed_at')
                    ->update(['consumed_at' => now(), 'updated_at' => now()]);

                $event = DB::table('newsletter_outbox')->where('event_key', NewsletterOutbox::eventKey((int) $runId))
                    ->lockForUpdate()->first();
                if ($event === null) {
                    $this->outbox->enqueueRun((int) $runId);
                } elseif ($event->status === 'published' || ($event->status === 'publishing'
                    && $event->locked_at !== null && $event->locked_at < $cutoff->toDateTimeString())) {
                    DB::table('newsletter_outbox')->where('id', $event->id)->update([
                        'status' => 'pending', 'locked_at' => null, 'available_at' => now(), 'updated_at' => now(),
                    ]);
                }

                DB::table('newsletter_outbox')->where('event_type', 'newsletter.delivery.dispatch')
                    ->whereIn('aggregate_id', DB::table('newsletter_deliveries')->select('id')
                        ->where('newsletter_run_id', $runId)->where('status', 'pending')
                        ->where(fn ($query) => $query->whereNull('deferred_until')->orWhere('deferred_until', '<=', now())))
                    ->where('status', 'published')->update([
                        'status' => 'pending', 'locked_at' => null, 'available_at' => now(), 'updated_at' => now(),
                    ]);
            });
        }
    }

    /** @param array<string, mixed> $payload */
    private function runJob(array $payload, int $aggregateId): PrepareNewsletterRun
    {
        $runId = filter_var($payload['run_id'] ?? null, FILTER_VALIDATE_INT);
        if ($runId === false || $runId !== $aggregateId) {
            throw new \UnexpectedValueException('Invalid newsletter run outbox payload.');
        }

        return new PrepareNewsletterRun($runId);
    }

    /** @param array<string, mixed> $payload */
    private function deliveryJob(array $payload, int $aggregateId): DeliverLocalNewsletter
    {
        $deliveryId = filter_var($payload['delivery_id'] ?? null, FILTER_VALIDATE_INT);
        if ($deliveryId === false || $deliveryId !== $aggregateId) {
            throw new \UnexpectedValueException('Invalid newsletter delivery outbox payload.');
        }

        return new DeliverLocalNewsletter($deliveryId);
    }
}
