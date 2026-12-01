<?php

namespace App\Domain\Campaigns;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ContactFrequencyLimiter
{
    public function reserve(int $runId, int $deliveryId, int $contactId): FrequencyReservationDecision
    {
        $timezone = (string) config('app.business_timezone', 'America/Panama');
        $localNow = CarbonImmutable::now($timezone);
        $dayStartUtc = $localNow->startOfDay()->utc();
        $weekStartUtc = $localNow->startOfWeek(Carbon::MONDAY)->utc();

        return DB::transaction(function () use ($runId, $deliveryId, $contactId, $localNow, $dayStartUtc, $weekStartUtc): FrequencyReservationDecision {
            $run = DB::table('newsletter_runs')->where('id', $runId)->lockForUpdate()->first(['status']);
            if ($run?->status !== 'queued') {
                return new FrequencyReservationDecision(FrequencyReservationStatus::Stopped);
            }

            $contact = DB::table('contacts')->where('id', $contactId)->lockForUpdate()->first(['id']);
            if ($contact === null) {
                return new FrequencyReservationDecision(FrequencyReservationStatus::Stopped);
            }

            $delivery = DB::table('newsletter_deliveries')->where([
                'id' => $deliveryId,
                'newsletter_run_id' => $runId,
                'contact_id' => $contactId,
                'status' => 'submitting',
            ])->lockForUpdate()->first(['id']);
            if ($delivery === null) {
                return new FrequencyReservationDecision(FrequencyReservationStatus::Stopped);
            }

            $existing = DB::table('contact_frequency_reservations')->where('delivery_id', $deliveryId)
                ->lockForUpdate()->first();
            if ($existing !== null && $existing->released_at === null) {
                return new FrequencyReservationDecision(FrequencyReservationStatus::Reserved);
            }

            $dailyLimit = max(1, (int) config('campaigns.frequency_daily_limit', 1));
            $weeklyLimit = max(1, (int) config('campaigns.frequency_weekly_limit', 3));
            $active = DB::table('contact_frequency_reservations')->where('contact_id', $contactId)
                ->whereNull('released_at');
            $dailyCount = (clone $active)->where('reserved_at', '>=', $dayStartUtc)->count();
            $weeklyCount = (clone $active)->where('reserved_at', '>=', $weekStartUtc)->count();

            $retryAt = null;
            if ($dailyCount >= $dailyLimit) {
                $retryAt = $localNow->startOfDay()->addDay();
            }
            if ($weeklyCount >= $weeklyLimit) {
                $weeklyRetryAt = $localNow->startOfWeek(Carbon::MONDAY)->addWeek();
                if ($retryAt === null || $weeklyRetryAt->greaterThan($retryAt)) {
                    $retryAt = $weeklyRetryAt;
                }
            }
            if ($retryAt !== null) {
                return new FrequencyReservationDecision(FrequencyReservationStatus::Deferred, $retryAt->utc());
            }

            $now = now('UTC');
            $reservation = [
                'contact_id' => $contactId,
                'reserved_at' => $now,
                'consumed_at' => null,
                'released_at' => null,
                'updated_at' => $now,
            ];
            if ($existing === null) {
                DB::table('contact_frequency_reservations')->insert([
                    ...$reservation,
                    'delivery_id' => $deliveryId,
                    'created_at' => $now,
                ]);
            } else {
                DB::table('contact_frequency_reservations')->where('id', $existing->id)->update($reservation);
            }

            return new FrequencyReservationDecision(FrequencyReservationStatus::Reserved);
        });
    }

    public function consume(int $deliveryId): void
    {
        DB::table('contact_frequency_reservations')->where('delivery_id', $deliveryId)->whereNull('released_at')
            ->update(['consumed_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }

    public function release(int $deliveryId): void
    {
        DB::table('contact_frequency_reservations')->where('delivery_id', $deliveryId)->whereNull('released_at')
            ->update(['consumed_at' => null, 'released_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }
}
