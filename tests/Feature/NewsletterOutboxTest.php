<?php

namespace Tests\Feature;

use App\Domain\Campaigns\NewsletterOutbox;
use App\Domain\Campaigns\PublishNewsletterOutbox;
use App\Jobs\DeliverLocalNewsletter;
use App\Jobs\PrepareNewsletterRun;
use App\Models\Contact;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class NewsletterOutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_failure_keeps_intent_pending_with_a_sanitized_retry(): void
    {
        $run = $this->makeRun('queue-failure');
        app(NewsletterOutbox::class)->enqueueRun($run);
        $dispatcher = Mockery::mock(Dispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once()->with(Mockery::type(PrepareNewsletterRun::class))
            ->andThrow(new RuntimeException('redis password and recipient@example.test'));
        $this->app->instance(Dispatcher::class, $dispatcher);

        $this->assertSame(0, app(PublishNewsletterOutbox::class)->dispatchDue());

        $event = DB::table('newsletter_outbox')->where('aggregate_id', $run)->first();
        $this->assertSame('pending', $event->status);
        $this->assertSame(1, (int) $event->attempts);
        $this->assertSame('dispatch_failed', $event->last_error_code);
        $this->assertGreaterThan(now()->addSeconds(29)->timestamp, strtotime($event->available_at));
        $this->assertStringNotContainsString('redis password', json_encode($event, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('recipient@example.test', json_encode($event, JSON_THROW_ON_ERROR));
    }

    public function test_stale_published_event_is_reopened_and_ambiguous_delivery_is_not_retried(): void
    {
        Queue::fake();
        $run = $this->makeRun('stale-run');
        $delivery = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('id');
        $contactId = (int) DB::table('newsletter_deliveries')->where('id', $delivery)->value('contact_id');
        DB::table('contact_frequency_reservations')->insert([
            'delivery_id' => $delivery, 'contact_id' => $contactId, 'reserved_at' => now()->subMinutes(7),
            'created_at' => now()->subMinutes(7), 'updated_at' => now()->subMinutes(7),
        ]);
        DB::table('newsletter_deliveries')->where('id', $delivery)->update([
            'status' => 'submitting', 'updated_at' => now()->subMinutes(7),
        ]);
        DB::table('newsletter_runs')->where('id', $run)->update(['updated_at' => now()->subMinutes(7)]);
        app(NewsletterOutbox::class)->enqueueRun($run);
        DB::table('newsletter_outbox')->where('aggregate_id', $run)->update([
            'status' => 'published', 'attempts' => 1,
            'published_at' => now()->subMinutes(7), 'updated_at' => now()->subMinutes(7),
        ]);

        $this->assertSame(1, app(PublishNewsletterOutbox::class)->dispatchDue());

        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $delivery, 'status' => 'unknown']);
        $this->assertDatabaseHas('contact_frequency_reservations', [
            'delivery_id' => $delivery, 'released_at' => null,
        ]);
        $this->assertNotNull(DB::table('contact_frequency_reservations')->where('delivery_id', $delivery)->value('consumed_at'));
        $this->assertDatabaseHas('newsletter_outbox', [
            'aggregate_id' => $run, 'status' => 'published', 'attempts' => 2,
        ]);
        Queue::assertPushed(PrepareNewsletterRun::class, 1);
    }

    public function test_freshly_published_event_is_not_recovered(): void
    {
        Queue::fake();
        $run = $this->makeRun('fresh-run');
        app(NewsletterOutbox::class)->enqueueRun($run);
        DB::table('newsletter_outbox')->where('aggregate_id', $run)->update([
            'status' => 'published', 'published_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, app(PublishNewsletterOutbox::class)->dispatchDue());
        Queue::assertNothingPushed();
    }

    public function test_expired_publisher_lease_is_reclaimed(): void
    {
        Queue::fake();
        $run = $this->makeRun('expired-lease');
        app(NewsletterOutbox::class)->enqueueRun($run);
        DB::table('newsletter_outbox')->where('aggregate_id', $run)->update([
            'status' => 'publishing', 'attempts' => 1, 'locked_at' => now()->subMinutes(3),
        ]);

        $this->assertSame(1, app(PublishNewsletterOutbox::class)->dispatchDue());

        $this->assertDatabaseHas('newsletter_outbox', [
            'aggregate_id' => $run, 'status' => 'published', 'attempts' => 2,
        ]);
        Queue::assertPushed(PrepareNewsletterRun::class, 1);
    }

    public function test_run_outbox_intent_publishes_a_campaign_preparation_job(): void
    {
        Queue::fake();
        $run = $this->makeRun('prepare-queue');
        app(NewsletterOutbox::class)->enqueueRun($run);

        $this->assertSame(1, app(PublishNewsletterOutbox::class)->dispatchDue());

        Queue::assertPushedOn('campaigns', PrepareNewsletterRun::class);
        Queue::assertPushed(PrepareNewsletterRun::class, 1);
        Queue::assertNotPushed(DeliverLocalNewsletter::class);
    }

    public function test_run_preparation_creates_and_publishes_one_outbox_event_per_delivery(): void
    {
        Queue::fake();
        $run = $this->makeRun('per-delivery-outbox');
        $deliveryId = (int) DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('id');

        (new PrepareNewsletterRun($run))->handle(app(NewsletterOutbox::class), app(PublishNewsletterOutbox::class));

        $event = DB::table('newsletter_outbox')->where('event_key', NewsletterOutbox::deliveryEventKey($deliveryId))->first();
        $this->assertNotNull($event);
        $this->assertSame('newsletter.delivery.dispatch', $event->event_type);
        $this->assertSame('newsletter_delivery', $event->aggregate_type);
        $this->assertSame('published', $event->status);
        $this->assertSame(['delivery_id' => $deliveryId], json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('@', $event->payload);
        Queue::assertPushedOn('mail', DeliverLocalNewsletter::class);
    }

    public function test_large_run_prepares_in_pages_and_limits_each_publish_pass_to_one_hundred(): void
    {
        Queue::fake();
        $run = $this->makeRun('paged-run');
        $listId = DB::table('newsletter_runs')->join('segment_versions', 'segment_versions.id', '=', 'newsletter_runs.segment_version_id')
            ->where('newsletter_runs.id', $run)->value('segment_versions.list_id');
        $subscriptions = [];
        $deliveries = [];
        for ($index = 0; $index < 100; $index++) {
            $email = "paged-{$index}@example.test";
            $contactId = DB::table('contacts')->insertGetId([
                'email' => $email, 'email_key' => $email, 'gender' => 'unspecified',
                'archived' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $subscriptions[] = [
                'list_id' => $listId, 'contact_id' => $contactId, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ];
            $deliveries[] = [
                'newsletter_run_id' => $run, 'contact_id' => $contactId, 'email_key' => $email,
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('subscriptions')->insert($subscriptions);
        DB::table('newsletter_deliveries')->insert($deliveries);

        (new PrepareNewsletterRun($run))->handle(app(NewsletterOutbox::class), app(PublishNewsletterOutbox::class));

        $this->assertDatabaseCount('newsletter_outbox', 101);
        $this->assertSame(100, DB::table('newsletter_outbox')->where('event_type', 'newsletter.delivery.dispatch')
            ->where('status', 'published')->count());
        $this->assertSame(1, DB::table('newsletter_outbox')->where('event_type', 'newsletter.delivery.dispatch')
            ->where('status', 'pending')->count());
        Queue::assertPushed(DeliverLocalNewsletter::class, 100);
    }

    public function test_mail_job_processes_only_its_single_recipient(): void
    {
        Mail::fake();
        $run = $this->makeRun('one-recipient');
        $firstDeliveryId = (int) DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('id');
        $version = DB::table('newsletter_runs')->join('segment_versions', 'segment_versions.id', '=', 'newsletter_runs.segment_version_id')
            ->where('newsletter_runs.id', $run)->first(['segment_versions.list_id']);
        $email = 'second-one-recipient@example.test';
        $contact = Contact::create(['email' => $email, 'email_key' => $email]);
        DB::table('subscriptions')->insert([
            'list_id' => $version->list_id, 'contact_id' => $contact->id, 'email_key' => $email,
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = Str::random(64);
        DB::table('newsletter_deliveries')->insert([
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => $email,
            'status' => 'pending', 'unsubscribe_token_hash' => hash('sha256', $token),
            'unsubscribe_token_encrypted' => encrypt($token), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $secondDeliveryId = (int) DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)
            ->where('email_key', $email)->value('id');

        DeliverLocalNewsletter::dispatchSync($firstDeliveryId);
        DeliverLocalNewsletter::dispatchSync($firstDeliveryId);

        Mail::assertSentCount(1);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $firstDeliveryId, 'status' => 'accepted']);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $secondDeliveryId, 'status' => 'pending']);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'queued']);

        DeliverLocalNewsletter::dispatchSync($secondDeliveryId);

        Mail::assertSentCount(2);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'completed']);
    }

    public function test_stale_run_reopens_published_intents_for_pending_deliveries(): void
    {
        Queue::fake();
        $run = $this->makeRun('stale-pending-delivery');
        $deliveryId = (int) DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('id');
        $outbox = app(NewsletterOutbox::class);
        $outbox->enqueueRun($run);
        $outbox->enqueueDeliveries([$deliveryId]);
        DB::table('newsletter_outbox')->whereIn('event_key', [
            NewsletterOutbox::eventKey($run), NewsletterOutbox::deliveryEventKey($deliveryId),
        ])->update(['status' => 'published', 'published_at' => now()->subMinutes(7)]);
        DB::table('newsletter_runs')->where('id', $run)->update(['updated_at' => now()->subMinutes(7)]);

        $this->assertSame(2, app(PublishNewsletterOutbox::class)->dispatchDue());

        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => NewsletterOutbox::deliveryEventKey($deliveryId), 'status' => 'published', 'attempts' => 1,
        ]);
        Queue::assertPushed(PrepareNewsletterRun::class, 1);
        Queue::assertPushed(DeliverLocalNewsletter::class, 1);
        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $deliveryId, 'status' => 'pending']);
    }

    private function makeRun(string $name): int
    {
        $list = DB::table('lists')->insertGetId(['name' => $name]);
        $segment = DB::table('segments')->insertGetId(['name' => $name]);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        $email = $name.'@example.test';
        $contact = Contact::create(['email' => $email, 'email_key' => $email]);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newsletter = DB::table('newsletters')->insertGetId([
            'name' => $name, 'subject' => $name, 'heading' => $name, 'body' => 'Test',
            'segment_version_id' => $version, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('newsletter_runs')->insertGetId([
            'newsletter_id' => $newsletter, 'segment_version_id' => $version, 'status' => 'queued',
            'content' => json_encode(['subject' => $name, 'heading' => $name, 'body' => 'Test', 'link' => null]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = Str::random(64);
        DB::table('newsletter_deliveries')->insert([
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => $email,
            'status' => 'pending', 'unsubscribe_token_hash' => hash('sha256', $token),
            'unsubscribe_token_encrypted' => encrypt($token),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $run;
    }
}
