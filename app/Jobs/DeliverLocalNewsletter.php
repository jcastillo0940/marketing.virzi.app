<?php

namespace App\Jobs;

use App\Domain\Audience\ContactPreferenceToken;
use App\Domain\Audience\SegmentRecipients;
use App\Domain\Campaigns\ContactFrequencyLimiter;
use App\Domain\Campaigns\DeliveryQuotaLimiter;
use App\Domain\Campaigns\FrequencyReservationStatus;
use App\Domain\Campaigns\NewsletterOutbox;
use App\Mail\NewsletterPreview;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class DeliverLocalNewsletter implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue('mail');
    }

    public function handle(
        SegmentRecipients $recipients,
        ContactFrequencyLimiter $frequency,
        DeliveryQuotaLimiter $quotas,
        NewsletterOutbox $outbox,
        ContactPreferenceToken $preferences,
    ): void {
        if (! app()->environment('local', 'testing', 'production')) {
            return;
        }

        $delivery = DB::table('newsletter_deliveries')->where('id', $this->deliveryId)->first();
        if ($delivery === null) {
            return;
        }

        if ($delivery->deferred_until !== null && $delivery->deferred_until > now()->toDateTimeString()) {
            return;
        }

        $claimed = DB::transaction(function () use ($delivery): ?object {
            $run = DB::table('newsletter_runs')->where('id', $delivery->newsletter_run_id)
                ->lockForUpdate()->first(['id', 'status']);
            if ($run?->status !== 'queued') {
                return null;
            }

            $changed = DB::table('newsletter_deliveries')->where([
                'id' => $this->deliveryId,
                'newsletter_run_id' => $delivery->newsletter_run_id,
                'status' => 'pending',
            ])->update(['status' => 'submitting', 'updated_at' => now()]);
            if ($changed !== 1) {
                return null;
            }

            DB::table('newsletter_runs')->where('id', $run->id)->update(['updated_at' => now()]);

            return DB::table('newsletter_deliveries')->where('id', $this->deliveryId)->first();
        });

        if ($claimed === null) {
            return;
        }

        $run = DB::table('newsletter_runs')->where('id', $claimed->newsletter_run_id)->first();
        $version = DB::table('segment_versions')->where('id', $run?->segment_version_id)->first();
        if ($run === null || $version === null) {
            $this->finish((int) $claimed->id, (int) $claimed->newsletter_run_id, 'excluded', $frequency);

            return;
        }

        $content = json_decode($run->content, true, flags: JSON_THROW_ON_ERROR);
        $deliveryContent = $claimed->variant_key === null
            ? $content
            : ($content['variants'][$claimed->variant_key] ?? $content);
        $rules = json_decode($version->rules, true, flags: JSON_THROW_ON_ERROR);
        $status = 'excluded';

        $contact = $recipients->forRules((int) $version->list_id, $version->operator, $rules)
            ->whereKey($claimed->contact_id)->where('email_key', $claimed->email_key)->first();
        $syntheticRecipient = $contact !== null && Str::endsWith(Str::lower($contact->email), '.test');
        if ($contact === null || (app()->environment('local', 'testing') && ! $syntheticRecipient)
            || (app()->environment('production') && $syntheticRecipient)) {
            $this->finish((int) $claimed->id, (int) $claimed->newsletter_run_id, 'excluded', $frequency);

            return;
        }

        $decision = $frequency->reserve((int) $claimed->newsletter_run_id, (int) $claimed->id, (int) $claimed->contact_id);
        if ($decision->status === FrequencyReservationStatus::Deferred) {
            $this->defer((int) $claimed->id, (int) $claimed->newsletter_run_id, $decision->retryAt, 'frequency', $outbox);

            return;
        }
        if ($decision->status === FrequencyReservationStatus::Stopped) {
            $this->stop((int) $claimed->id, (int) $claimed->newsletter_run_id, $outbox);

            return;
        }

        // Recheck live consent and suppression immediately before the transport call.
        $contact = $recipients->forRules((int) $version->list_id, $version->operator, $rules)
            ->whereKey($claimed->contact_id)->where('email_key', $claimed->email_key)->first();
        $syntheticRecipient = $contact !== null && Str::endsWith(Str::lower($contact->email), '.test');
        if ($contact === null || (app()->environment('local', 'testing') && ! $syntheticRecipient)
            || (app()->environment('production') && $syntheticRecipient)) {
            $this->finish((int) $claimed->id, (int) $claimed->newsletter_run_id, 'excluded', $frequency);

            return;
        }

        try {
            $quotaDecision = $quotas->reserve((int) $claimed->id, (string) Str::afterLast($contact->email, '@'));
        } catch (Throwable) {
            $frequency->release((int) $claimed->id);
            Log::warning('Newsletter delivery quota backend unavailable.', [
                'delivery_id' => (int) $claimed->id,
                'error_code' => 'quota_backend_unavailable',
            ]);
            $this->defer(
                (int) $claimed->id,
                (int) $claimed->newsletter_run_id,
                now('UTC')->addMinute()->toImmutable(),
                'quota',
                $outbox,
            );

            return;
        }
        if (! $quotaDecision->allowed) {
            $frequency->release((int) $claimed->id);
            $this->defer(
                (int) $claimed->id,
                (int) $claimed->newsletter_run_id,
                $quotaDecision->retryAt,
                'quota',
                $outbox,
            );

            return;
        }

        try {
            Mail::mailer(app()->environment('testing') ? 'array' : (app()->environment('local') ? 'mailpit' : 'smtp'))
                ->to($contact->email)->send(
                new NewsletterPreview(
                    $deliveryContent['subject'], $deliveryContent['heading'], $deliveryContent['body'], $deliveryContent['link'],
                    route('unsubscribe.show', Crypt::decryptString($claimed->unsubscribe_token_encrypted)),
                    simulation: app()->environment('local', 'testing'),
                    preheader: $deliveryContent['preheader'] ?? null,
                    trackingUrl: ($content['track_opens'] ?? false)
                        ? route('tracking.open', Crypt::decryptString($claimed->tracking_token_encrypted))
                        : null,
                    trackedLink: $content['link'] === null || ! ($content['track_clicks'] ?? false) ? null : [
                        'url' => route('tracking.click', Crypt::decryptString($claimed->tracking_token_encrypted)),
                        'label' => $deliveryContent['link']['label'],
                    ],
                    contentBlocks: $deliveryContent['content_blocks'] ?? null,
                    preferencesUrl: route('preferences.show', $preferences->forContact((int) $claimed->contact_id)),
                    compiledHtml: $deliveryContent['compiled_html'] ?? null,
                    plainText: $deliveryContent['plain_text'] ?? null,
                    clickTrackingUrl: ($content['track_clicks'] ?? false) && filled($deliveryContent['compiled_html'] ?? null)
                        ? route('tracking.click', Crypt::decryptString($claimed->tracking_token_encrypted))
                        : null,
                ),
            );
            $status = 'accepted';
        } catch (Throwable) {
            // A transport exception can follow provider acceptance; keep the outcome ambiguous.
            $status = 'unknown';
        } finally {
            try {
                $quotas->release((int) $claimed->id);
            } catch (Throwable) {
                Log::warning('Newsletter delivery quota lease could not be released.', [
                    'delivery_id' => (int) $claimed->id,
                    'error_code' => 'quota_lease_release_failed',
                ]);
            }
        }

        $this->finish((int) $claimed->id, (int) $claimed->newsletter_run_id, $status, $frequency);
    }

    private function defer(
        int $deliveryId,
        int $runId,
        ?CarbonImmutable $retryAt,
        string $reason,
        NewsletterOutbox $outbox,
    ): void {
        if ($retryAt === null) {
            $this->stop($deliveryId, $runId, $outbox);

            return;
        }

        DB::transaction(function () use ($deliveryId, $runId, $retryAt, $reason, $outbox): void {
            $run = DB::table('newsletter_runs')->where('id', $runId)->lockForUpdate()->first(['status', 'experiment_status']);
            $delivery = DB::table('newsletter_deliveries')->where(['id' => $deliveryId, 'status' => 'submitting'])
                ->lockForUpdate()->first(['id']);
            if ($delivery === null) {
                return;
            }
            if ($run?->status === 'queued') {
                DB::table('newsletter_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'pending', 'deferred_until' => $retryAt->utc(),
                    'deferred_reason' => $reason, 'updated_at' => now(),
                ]);
                $outbox->deferDelivery($deliveryId, $retryAt->utc());
                DB::table('newsletter_runs')->where('id', $runId)->update(['updated_at' => now()]);
            } else {
                DB::table('newsletter_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'pending', 'deferred_until' => null, 'deferred_reason' => null, 'updated_at' => now(),
                ]);
                if ($run?->status === 'cancelled') {
                    DB::table('newsletter_deliveries')->where('id', $deliveryId)->update([
                        'status' => 'cancelled', 'deferred_reason' => null,
                    ]);
                    $outbox->cancelDelivery($deliveryId);
                } else {
                    $outbox->holdDelivery($deliveryId);
                }
            }
        });
    }

    private function stop(int $deliveryId, int $runId, NewsletterOutbox $outbox): void
    {
        DB::transaction(function () use ($deliveryId, $runId, $outbox): void {
            $run = DB::table('newsletter_runs')->where('id', $runId)->lockForUpdate()->first(['status']);
            $delivery = DB::table('newsletter_deliveries')->where(['id' => $deliveryId, 'status' => 'submitting'])
                ->lockForUpdate()->first(['id']);
            if ($delivery === null) {
                return;
            }
            if ($run?->status === 'cancelled') {
                DB::table('newsletter_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'cancelled', 'deferred_reason' => null, 'updated_at' => now(),
                ]);
                $outbox->cancelDelivery($deliveryId);
            } elseif ($run?->status === 'paused') {
                DB::table('newsletter_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'pending', 'deferred_reason' => null, 'updated_at' => now(),
                ]);
                $outbox->holdDelivery($deliveryId);
            } else {
                DB::table('newsletter_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'excluded', 'deferred_reason' => null, 'updated_at' => now(),
                ]);
            }
        });
    }

    private function finish(int $deliveryId, int $runId, string $status, ContactFrequencyLimiter $frequency): void
    {
        DB::transaction(function () use ($deliveryId, $runId, $status, $frequency): void {
            $run = DB::table('newsletter_runs')->where('id', $runId)->lockForUpdate()->first(['status', 'experiment_status']);
            $changed = DB::table('newsletter_deliveries')->where(['id' => $deliveryId, 'status' => 'submitting'])
                ->update(['status' => $status, 'deferred_until' => null, 'deferred_reason' => null, 'updated_at' => now()]);
            if ($changed === 1) {
                if (in_array($status, ['accepted', 'unknown'], true)) {
                    $frequency->consume($deliveryId);
                } else {
                    $frequency->release($deliveryId);
                }
            }

            if ($run?->status !== 'queued') {
                return;
            }

            DB::table('newsletter_runs')->where('id', $runId)->update(['updated_at' => now()]);

            if (in_array($run->experiment_status, ['testing', 'awaiting_winner', 'tie'], true)) {
                $sampleUnfinished = DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
                    ->whereIn('variant_key', ['A', 'B'])->whereIn('status', ['pending', 'submitting'])->exists();
                if (! $sampleUnfinished && $run->experiment_status === 'testing') {
                    DB::table('newsletter_runs')->where('id', $runId)->update([
                        'experiment_status' => 'awaiting_winner', 'updated_at' => now(),
                    ]);
                }

                return;
            }

            $unfinished = DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
                ->whereIn('status', ['pending', 'submitting'])->exists();
            if (! $unfinished) {
                DB::table('newsletter_runs')->where(['id' => $runId, 'status' => 'queued'])
                    ->update(['status' => 'completed', 'updated_at' => now()]);
            } elseif ($run->experiment_status === 'winner_selected') {
                $heldOrPending = DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
                    ->whereIn('status', ['pending', 'submitting'])->exists();
                if (! $heldOrPending) {
                    DB::table('newsletter_runs')->where(['id' => $runId, 'status' => 'queued'])
                        ->update(['status' => 'completed', 'updated_at' => now()]);
                }
            }
        });
    }
}
