<?php

namespace Tests\Feature;

use App\Domain\Campaigns\ContactFrequencyLimiter;
use App\Domain\Campaigns\DeliveryQuotaDecision;
use App\Domain\Campaigns\DeliveryQuotaLimiter;
use App\Domain\Campaigns\FrequencyReservationStatus;
use App\Domain\Campaigns\NewsletterOutbox;
use App\Domain\Campaigns\PublishNewsletterOutbox;
use App\Jobs\DeliverLocalNewsletter;
use App\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ContactFrequencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_frequency_reservations_are_persisted_with_safe_defaults(): void
    {
        $this->assertTrue(Schema::hasTable('contact_frequency_reservations'));
        $this->assertTrue(Schema::hasColumn('newsletter_deliveries', 'deferred_until'));
        $this->assertSame(1, config('campaigns.frequency_daily_limit'));
        $this->assertSame(3, config('campaigns.frequency_weekly_limit'));
    }

    public function test_daily_limit_is_reserved_once_and_returns_next_business_day(): void
    {
        $this->assertTrue(class_exists(ContactFrequencyLimiter::class));
        $fixture = $this->makeContactAndVersion('daily@example.test');
        $first = $this->makeRunDelivery($fixture['version'], 'daily-first', $fixture['contact'], 'submitting');
        $second = $this->makeRunDelivery($fixture['version'], 'daily-second', $fixture['contact'], 'submitting');

        $limiter = app(ContactFrequencyLimiter::class);
        $reserved = $limiter->reserve($first['run'], $first['delivery'], $fixture['contact']);
        $same = $limiter->reserve($first['run'], $first['delivery'], $fixture['contact']);
        $limited = $limiter->reserve($second['run'], $second['delivery'], $fixture['contact']);
        $expected = CarbonImmutable::now(config('app.business_timezone'))->startOfDay()->addDay()->utc();

        $this->assertSame(FrequencyReservationStatus::Reserved, $reserved->status);
        $this->assertSame(FrequencyReservationStatus::Reserved, $same->status);
        $this->assertSame(FrequencyReservationStatus::Deferred, $limited->status);
        $this->assertTrue($limited->retryAt?->equalTo($expected));
        $this->assertDatabaseCount('contact_frequency_reservations', 1);
    }

    public function test_weekly_limit_uses_the_later_week_boundary_when_daily_capacity_remains(): void
    {
        $this->assertTrue(class_exists(ContactFrequencyLimiter::class));
        config(['campaigns.frequency_daily_limit' => 5, 'campaigns.frequency_weekly_limit' => 2]);
        $fixture = $this->makeContactAndVersion('weekly@example.test');
        $deliveries = [];
        for ($index = 0; $index < 3; $index++) {
            $deliveries[] = $this->makeRunDelivery($fixture['version'], "weekly-{$index}", $fixture['contact'], 'submitting');
        }
        $limiter = app(ContactFrequencyLimiter::class);

        $limiter->reserve($deliveries[0]['run'], $deliveries[0]['delivery'], $fixture['contact']);
        $limiter->reserve($deliveries[1]['run'], $deliveries[1]['delivery'], $fixture['contact']);
        $limited = $limiter->reserve($deliveries[2]['run'], $deliveries[2]['delivery'], $fixture['contact']);
        $expected = CarbonImmutable::now(config('app.business_timezone'))->startOfWeek()->addWeek()->utc();

        $this->assertSame(FrequencyReservationStatus::Deferred, $limited->status);
        $this->assertTrue($limited->retryAt?->equalTo($expected));
        $this->assertDatabaseCount('contact_frequency_reservations', 2);
    }

    public function test_releasing_an_excluded_reservation_frees_contact_capacity(): void
    {
        $this->assertTrue(class_exists(ContactFrequencyLimiter::class));
        $fixture = $this->makeContactAndVersion('released@example.test');
        $first = $this->makeRunDelivery($fixture['version'], 'release-first', $fixture['contact'], 'submitting');
        $second = $this->makeRunDelivery($fixture['version'], 'release-second', $fixture['contact'], 'submitting');
        $limiter = app(ContactFrequencyLimiter::class);
        $limiter->reserve($first['run'], $first['delivery'], $fixture['contact']);

        $limiter->release($first['delivery']);
        $next = $limiter->reserve($second['run'], $second['delivery'], $fixture['contact']);

        $this->assertSame(FrequencyReservationStatus::Reserved, $next->status);
        $this->assertDatabaseHas('contact_frequency_reservations', [
            'delivery_id' => $first['delivery'],
        ]);
        $this->assertSame(2, DB::table('contact_frequency_reservations')->count());
        $this->assertSame(1, DB::table('contact_frequency_reservations')->whereNull('released_at')->count());
    }

    public function test_second_campaign_is_deferred_then_sent_when_daily_window_opens(): void
    {
        config(['campaigns.frequency_daily_limit' => 1, 'campaigns.frequency_weekly_limit' => 3, 'queue.default' => 'sync']);
        Mail::fake();
        $fixture = $this->makeContactAndVersion('twice@example.test');
        $first = $this->makeRunDelivery($fixture['version'], 'campaign-first', $fixture['contact'], 'pending');
        $second = $this->makeRunDelivery($fixture['version'], 'campaign-second', $fixture['contact'], 'pending');
        app(NewsletterOutbox::class)->enqueueDeliveries([$second['delivery']]);

        DeliverLocalNewsletter::dispatchSync($first['delivery']);
        DeliverLocalNewsletter::dispatchSync($first['delivery']);
        DeliverLocalNewsletter::dispatchSync($second['delivery']);

        Mail::assertSentCount(1);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $first['delivery'], 'status' => 'accepted']);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $second['delivery'], 'status' => 'pending']);
        $retryAt = CarbonImmutable::parse(
            DB::table('newsletter_deliveries')->where('id', $second['delivery'])->value('deferred_until'), 'UTC'
        );
        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => NewsletterOutbox::deliveryEventKey($second['delivery']),
            'status' => 'pending', 'available_at' => $retryAt->toDateTimeString(),
        ]);

        $this->travelTo($retryAt);
        app(PublishNewsletterOutbox::class)->dispatchDue();

        Mail::assertSentCount(2);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $second['delivery'], 'status' => 'accepted']);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $second['run'], 'status' => 'completed']);
        $this->assertDatabaseHas('contact_frequency_reservations', [
            'delivery_id' => $second['delivery'], 'consumed_at' => now(), 'released_at' => null,
        ]);
    }

    public function test_weekly_limit_defers_a_delivery_until_next_business_week(): void
    {
        config(['campaigns.frequency_daily_limit' => 5, 'campaigns.frequency_weekly_limit' => 2]);
        Mail::fake();
        $fixture = $this->makeContactAndVersion('weekly-delivery@example.test');
        $existing = [
            $this->makeRunDelivery($fixture['version'], 'weekly-used-1', $fixture['contact'], 'submitting'),
            $this->makeRunDelivery($fixture['version'], 'weekly-used-2', $fixture['contact'], 'submitting'),
        ];
        $limiter = app(ContactFrequencyLimiter::class);
        foreach ($existing as $delivery) {
            $limiter->reserve($delivery['run'], $delivery['delivery'], $fixture['contact']);
            DB::table('newsletter_deliveries')->where('id', $delivery['delivery'])->update(['status' => 'accepted']);
            $limiter->consume($delivery['delivery']);
        }

        $third = $this->makeRunDelivery($fixture['version'], 'weekly-used-3', $fixture['contact'], 'pending');
        app(NewsletterOutbox::class)->enqueueDeliveries([$third['delivery']]);
        DeliverLocalNewsletter::dispatchSync($third['delivery']);

        $nextMonday = CarbonImmutable::now(config('app.business_timezone'))->startOfWeek()->addWeek()->utc();
        $this->assertDatabaseHas('newsletter_deliveries', [
            'id' => $third['delivery'], 'status' => 'pending', 'deferred_until' => $nextMonday->toDateTimeString(),
        ]);
        Mail::assertNothingSent();
    }

    public function test_paused_deferred_delivery_waits_until_resume_then_consumes_capacity(): void
    {
        config(['campaigns.frequency_daily_limit' => 1, 'campaigns.frequency_weekly_limit' => 3]);
        Mail::fake();
        $fixture = $this->makeContactAndVersion('resume-deferred@example.test');
        $first = $this->makeRunDelivery($fixture['version'], 'resume-first', $fixture['contact'], 'pending');
        $second = $this->makeRunDelivery($fixture['version'], 'resume-second', $fixture['contact'], 'pending');
        app(NewsletterOutbox::class)->enqueueDeliveries([$second['delivery']]);
        DeliverLocalNewsletter::dispatchSync($first['delivery']);
        DeliverLocalNewsletter::dispatchSync($second['delivery']);
        $retryAt = CarbonImmutable::parse(
            DB::table('newsletter_deliveries')->where('id', $second['delivery'])->value('deferred_until'), 'UTC'
        );

        DB::table('newsletter_runs')->where('id', $second['run'])->update(['status' => 'paused']);
        $this->travelTo($retryAt);
        DeliverLocalNewsletter::dispatchSync($second['delivery']);
        Mail::assertSentCount(1);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $second['delivery'], 'status' => 'pending']);

        DB::table('newsletter_runs')->where('id', $second['run'])->update(['status' => 'queued']);
        app(NewsletterOutbox::class)->rearmRun($second['run']);
        DeliverLocalNewsletter::dispatchSync($second['delivery']);

        Mail::assertSentCount(2);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $second['delivery'], 'status' => 'accepted']);
    }

    public function test_delivery_with_exhausted_quota_is_deferred_without_sending(): void
    {
        Mail::fake();
        $fixture = $this->makeContactAndVersion('quota-full@example.test');
        $delivery = $this->makeRunDelivery($fixture['version'], 'quota-full', $fixture['contact'], 'pending');
        app(NewsletterOutbox::class)->enqueueDeliveries([$delivery['delivery']]);
        $retryAt = CarbonImmutable::now('UTC')->addSeconds(15)->startOfSecond();
        $quota = Mockery::mock(DeliveryQuotaLimiter::class);
        $quota->shouldReceive('reserve')->once()->with($delivery['delivery'], 'example.test')
            ->andReturn(new DeliveryQuotaDecision(false, $retryAt));
        $this->app->instance(DeliveryQuotaLimiter::class, $quota);

        DeliverLocalNewsletter::dispatchSync($delivery['delivery']);

        Mail::assertNothingSent();
        $this->assertDatabaseHas('newsletter_deliveries', [
            'id' => $delivery['delivery'], 'status' => 'pending',
            'deferred_until' => $retryAt->toDateTimeString(), 'deferred_reason' => 'quota',
        ]);
        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => NewsletterOutbox::deliveryEventKey($delivery['delivery']),
            'status' => 'pending', 'available_at' => $retryAt->toDateTimeString(),
        ]);
        $this->assertNotNull(DB::table('contact_frequency_reservations')
            ->where('delivery_id', $delivery['delivery'])->value('released_at'));
    }

    public function test_unavailable_quota_backend_fails_closed_and_requeues(): void
    {
        Mail::fake();
        $fixture = $this->makeContactAndVersion('quota-unavailable@example.test');
        $delivery = $this->makeRunDelivery($fixture['version'], 'quota-unavailable', $fixture['contact'], 'pending');
        app(NewsletterOutbox::class)->enqueueDeliveries([$delivery['delivery']]);
        $quota = Mockery::mock(DeliveryQuotaLimiter::class);
        $quota->shouldReceive('reserve')->once()->andThrow(new RuntimeException('redis unavailable'));
        $this->app->instance(DeliveryQuotaLimiter::class, $quota);

        DeliverLocalNewsletter::dispatchSync($delivery['delivery']);

        Mail::assertNothingSent();
        $deferred = DB::table('newsletter_deliveries')->where('id', $delivery['delivery'])->first();
        $this->assertSame('pending', $deferred->status);
        $this->assertSame('quota', $deferred->deferred_reason);
        $this->assertGreaterThanOrEqual(now()->addSeconds(58)->timestamp, strtotime($deferred->deferred_until));
    }

    /** @return array{contact: int, version: int} */
    private function makeContactAndVersion(string $email): array
    {
        $list = DB::table('lists')->insertGetId(['name' => Str::random(10)]);
        $segment = DB::table('segments')->insertGetId(['name' => Str::random(10)]);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        $contact = Contact::create(['email' => $email, 'email_key' => $email]);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['contact' => (int) $contact->id, 'version' => $version];
    }

    /** @return array{run: int, delivery: int} */
    private function makeRunDelivery(int $version, string $name, int $contactId, string $deliveryStatus): array
    {
        $newsletter = DB::table('newsletters')->insertGetId([
            'name' => $name, 'subject' => $name, 'heading' => 'Hola', 'body' => 'Texto',
            'segment_version_id' => $version, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('newsletter_runs')->insertGetId([
            'newsletter_id' => $newsletter, 'segment_version_id' => $version, 'status' => 'queued',
            'content' => json_encode(['subject' => $name, 'heading' => 'Hola', 'body' => 'Texto', 'link' => null]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = Str::random(64);
        $delivery = DB::table('newsletter_deliveries')->insertGetId([
            'newsletter_run_id' => $run, 'contact_id' => $contactId,
            'email_key' => Contact::query()->findOrFail($contactId)->email_key,
            'status' => $deliveryStatus,
            'unsubscribe_token_hash' => hash('sha256', $token),
            'unsubscribe_token_encrypted' => encrypt($token),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['run' => $run, 'delivery' => $delivery];
    }
}
