<?php

namespace App\Domain\Campaigns;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class NewsletterOutbox
{
    public function enqueueRun(int $runId): void
    {
        $now = now();

        DB::table('newsletter_outbox')->insertOrIgnore([
            'event_key' => self::eventKey($runId),
            'event_type' => 'newsletter.run.dispatch',
            'aggregate_type' => 'newsletter_run',
            'aggregate_id' => $runId,
            'payload' => json_encode(['run_id' => $runId], JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function rearmRun(int $runId): void
    {
        $this->enqueueRun($runId);
        $now = now();
        DB::table('newsletter_outbox')->where('event_key', self::eventKey($runId))
            ->whereIn('status', ['pending', 'publishing', 'published'])
            ->update([
                'status' => 'pending',
                'available_at' => $now,
                'locked_at' => null,
                'published_at' => null,
                'last_error_code' => null,
                'updated_at' => $now,
            ]);

        DB::table('newsletter_outbox')->where('event_type', 'newsletter.delivery.dispatch')
            ->whereIn('aggregate_id', DB::table('newsletter_deliveries')->select('id')
                ->where('newsletter_run_id', $runId)->where('status', 'pending')
                ->where(fn ($query) => $query->whereNull('deferred_until')->orWhere('deferred_until', '<=', $now)))
            ->whereIn('status', ['pending', 'publishing', 'published'])
            ->update([
                'status' => 'pending',
                'available_at' => $now,
                'locked_at' => null,
                'published_at' => null,
                'last_error_code' => null,
                'updated_at' => $now,
            ]);
    }

    /** @param list<int> $deliveryIds */
    public function enqueueDeliveries(array $deliveryIds): void
    {
        if ($deliveryIds === []) {
            return;
        }

        $now = now();
        $rows = DB::table('newsletter_deliveries')->whereIn('id', $deliveryIds)->where('status', 'pending')
            ->get(['id', 'deferred_until'])->map(static fn (object $delivery): array => [
                'event_key' => self::deliveryEventKey((int) $delivery->id),
                'event_type' => 'newsletter.delivery.dispatch',
                'aggregate_type' => 'newsletter_delivery',
                'aggregate_id' => $delivery->id,
                'payload' => json_encode(['delivery_id' => (int) $delivery->id], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => $delivery->deferred_until ?? $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

        if ($rows !== []) {
            DB::table('newsletter_outbox')->insertOrIgnore($rows);
        }
    }

    public function deferDelivery(int $deliveryId, DateTimeInterface $availableAt): void
    {
        $this->enqueueDeliveries([$deliveryId]);
        DB::table('newsletter_outbox')->where('event_key', self::deliveryEventKey($deliveryId))
            ->whereIn('status', ['pending', 'publishing', 'published'])
            ->update([
                'status' => 'pending',
                'available_at' => $availableAt,
                'locked_at' => null,
                'published_at' => null,
                'last_error_code' => null,
                'updated_at' => now(),
            ]);
    }

    public function holdDelivery(int $deliveryId): void
    {
        DB::table('newsletter_outbox')->where('event_key', self::deliveryEventKey($deliveryId))
            ->whereIn('status', ['pending', 'publishing', 'published'])
            ->update([
                'status' => 'published',
                'available_at' => now(),
                'locked_at' => null,
                'published_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function cancelDelivery(int $deliveryId): void
    {
        DB::table('newsletter_outbox')->where('event_key', self::deliveryEventKey($deliveryId))
            ->whereIn('status', ['pending', 'publishing'])
            ->update(['status' => 'cancelled', 'locked_at' => null, 'updated_at' => now()]);
    }

    public static function eventKey(int $runId): string
    {
        return "newsletter-run:{$runId}:deliver";
    }

    public static function deliveryEventKey(int $deliveryId): string
    {
        return "newsletter-delivery:{$deliveryId}:deliver";
    }
}
