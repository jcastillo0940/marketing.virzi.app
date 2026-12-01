<?php

namespace Tests\Feature;

use App\Domain\Campaigns\NewsletterOutbox;
use App\Domain\Campaigns\PublishNewsletterOutbox;
use App\Jobs\DeliverLocalNewsletter;
use App\Jobs\PrepareNewsletterRun;
use App\Mail\NewsletterPreview;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewsletterRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_snapshot_is_delivered_once_and_rechecks_suppression(): void
    {
        config(['queue.default' => 'sync']);
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $list = DB::table('lists')->insertGetId(['name' => 'QA']);
        $segment = DB::table('segments')->insertGetId(['name' => 'QA']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        foreach (['good@example.test', 'blocked@example.test', 'outside@example.com'] as $email) {
            $contact = Contact::create(['email' => $email, 'email_key' => $email]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email, 'status' => 'subscribed',
            ]);
        }
        $this->post('/newsletters', [
            'name' => 'QA', 'subject' => 'Asunto aprobado', 'preheader' => 'Resumen aprobado',
            'heading' => 'Hola', 'body' => 'Texto original',
            'content_blocks' => [
                ['type' => 'heading', 'text' => 'Título en snapshot'],
                ['type' => 'paragraph', 'text' => '<script>texto escapado</script>'],
            ],
            'segment_version_id' => $version,
        ])->assertRedirect();
        $newsletter = DB::table('newsletters')->value('id');

        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $run = DB::table('newsletter_runs')->value('id');
        $this->assertSame('Resumen aprobado', json_decode(
            DB::table('newsletter_runs')->where('id', $run)->value('content'), true, flags: JSON_THROW_ON_ERROR
        )['preheader']);
        $snapshotBlocks = json_decode(DB::table('newsletter_runs')->where('id', $run)->value('content'), true, flags: JSON_THROW_ON_ERROR)['content_blocks'];
        $this->assertSame('Título en snapshot', $snapshotBlocks[0]['text']);
        $this->assertDatabaseCount('newsletter_deliveries', 2);

        DB::table('suppression_entries')->insert(['email_key' => 'blocked@example.test', 'reason' => 'unsubscribe', 'created_at' => now()]);
        DB::table('newsletters')->where('id', $newsletter)->update(['subject' => 'Cambio posterior']);

        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();
        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();
        Mail::assertSentCount(1);
        Mail::assertSent(NewsletterPreview::class, fn ($mail) => $mail->hasTo('good@example.test')
            && $mail->envelope()->subject === '[SIMULACIÓN] Asunto aprobado'
            && str_contains($mail->render(), 'Resumen aprobado')
            && str_contains($mail->render(), '/preferences/')
            && str_contains($mail->render(), '&lt;script&gt;texto escapado&lt;/script&gt;')
            && preg_match('/\/u\/[A-Za-z0-9]{64}/', $mail->render()) === 1);
        $this->assertDatabaseHas('newsletter_deliveries', ['email_key' => 'blocked@example.test', 'status' => 'excluded']);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'completed']);
    }

    public function test_sending_a_run_persists_and_publishes_one_idempotent_outbox_intent(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $run = $this->makeRun('outbox-send');
        $newsletter = DB::table('newsletter_runs')->where('id', $run)->value('newsletter_id');
        DB::table('newsletter_runs')->where('id', $run)->update(['status' => 'approved']);

        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();
        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();

        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'queued']);
        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => "newsletter-run:{$run}:deliver",
            'event_type' => 'newsletter.run.dispatch',
            'aggregate_type' => 'newsletter_run',
            'aggregate_id' => $run,
            'status' => 'published',
        ]);
        $event = DB::table('newsletter_outbox')->where('aggregate_id', $run)->first();
        $this->assertSame(['run_id' => $run], json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('email', strtolower($event->payload));
        Queue::assertPushed(PrepareNewsletterRun::class, 1);
        $this->assertSame($newsletter, DB::table('newsletter_runs')->where('id', $run)->value('newsletter_id'));
    }

    public function test_paused_run_resumes_only_pending_deliveries(): void
    {
        config(['queue.default' => 'sync']);
        Mail::fake();
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor);
        $run = $this->makeRun('paused');

        $this->post("/newsletter-runs/{$run}/pause")->assertRedirect();
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'paused']);
        $newsletter = DB::table('newsletter_runs')->where('id', $run)->value('newsletter_id');
        $this->post("/newsletters/{$newsletter}/approve")->assertSessionHasErrors('campaign');
        $this->assertSame(1, DB::table('newsletter_runs')->where('newsletter_id', $newsletter)->count());
        PrepareNewsletterRun::dispatchSync($run);
        Mail::assertNothingSent();

        $this->post("/newsletter-runs/{$run}/resume")->assertRedirect();
        Mail::assertSentCount(1);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'completed']);
        $this->assertDatabaseHas('newsletter_deliveries', ['newsletter_run_id' => $run, 'status' => 'accepted']);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id, 'newsletter_run_id' => $run, 'action' => 'campaign.paused',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id, 'newsletter_run_id' => $run, 'action' => 'campaign.resumed',
        ]);
    }

    public function test_resuming_a_published_run_rearms_its_existing_outbox_intent(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $run = $this->makeRun('rearm-outbox');
        $deliveryId = (int) DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('id');
        DB::table('newsletter_runs')->where('id', $run)->update(['status' => 'approved']);

        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();
        app(NewsletterOutbox::class)->enqueueDeliveries([$deliveryId]);
        app(PublishNewsletterOutbox::class)->dispatchDue();
        $this->post("/newsletter-runs/{$run}/pause")->assertRedirect();
        $this->post("/newsletter-runs/{$run}/resume")->assertRedirect();
        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => NewsletterOutbox::deliveryEventKey($deliveryId), 'status' => 'pending',
        ]);
        app(PublishNewsletterOutbox::class)->dispatchDue();

        Queue::assertPushed(PrepareNewsletterRun::class, 2);
        Queue::assertPushed(DeliverLocalNewsletter::class, 2);
        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => "newsletter-run:{$run}:deliver", 'status' => 'published', 'attempts' => 2,
        ]);
    }

    public function test_completed_run_cannot_create_an_outbox_intent(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $run = $this->makeRun('completed-outbox');
        DB::table('newsletter_runs')->where('id', $run)->update(['status' => 'completed']);

        $this->post("/newsletter-runs/{$run}/send")->assertSessionHasErrors('campaign');

        $this->assertDatabaseMissing('newsletter_outbox', ['aggregate_id' => $run]);
        Queue::assertNothingPushed();
    }

    public function test_cancelled_run_cancels_pending_delivery_and_queued_job_cannot_send(): void
    {
        config(['queue.default' => 'sync']);
        Mail::fake();
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor);
        $run = $this->makeRun('cancelled');
        $deliveryId = (int) DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('id');
        $outbox = app(NewsletterOutbox::class);
        $outbox->enqueueRun($run);
        $outbox->enqueueDeliveries([$deliveryId]);

        $this->post("/newsletter-runs/{$run}/cancel")->assertRedirect();
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'cancelled']);
        $this->assertDatabaseHas('newsletter_deliveries', ['newsletter_run_id' => $run, 'status' => 'cancelled']);
        $this->assertDatabaseHas('newsletter_outbox', [
            'event_key' => NewsletterOutbox::deliveryEventKey($deliveryId), 'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id, 'newsletter_run_id' => $run, 'action' => 'campaign.cancelled',
        ]);
        PrepareNewsletterRun::dispatchSync($run);
        Mail::assertNothingSent();
    }

    public function test_scheduled_run_is_stored_as_utc_and_dispatched_once_when_due(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $this->actingAs($actor);
        $run = $this->makeRun('scheduled');
        DB::table('newsletter_runs')->where('id', $run)->update(['status' => 'approved']);
        $newsletter = DB::table('newsletter_runs')->where('id', $run)->value('newsletter_id');
        Queue::fake();

        $this->postJson("/api/v1/campaigns/{$newsletter}/schedule", [
            'scheduled_for' => '2030-01-01T12:00',
        ])->assertAccepted()->assertJsonPath('status', 'scheduled')
            ->assertJsonPath('scheduled_at_utc', '2030-01-01T17:00:00+00:00')
            ->assertJsonPath('scheduled_timezone', 'America/Panama');

        $this->assertDatabaseHas('newsletter_runs', [
            'id' => $run,
            'status' => 'scheduled',
            'scheduled_at_utc' => '2030-01-01 17:00:00',
            'scheduled_timezone' => 'America/Panama',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $actor->id, 'newsletter_run_id' => $run, 'action' => 'campaign.scheduled',
        ]);
        $this->get("/newsletters/{$newsletter}")
            ->assertInertia(fn ($page) => $page->where('run.status', 'scheduled')
                ->where('run.scheduled_at_local', '2030-01-01 12:00'));

        $this->artisan('newsletters:dispatch-scheduled')->assertExitCode(0);
        Queue::assertNothingPushed();

        $this->travelTo(Carbon::parse('2030-01-01 17:00:00', 'UTC'));
        $this->artisan('newsletters:dispatch-scheduled')->assertExitCode(0);
        $this->artisan('newsletters:dispatch-scheduled')->assertExitCode(0);
        Queue::assertPushed(PrepareNewsletterRun::class, 1);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'queued']);
    }

    public function test_scheduling_rejects_past_times_and_runs_without_approval(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $run = $this->makeRun('not-approved');
        $newsletter = DB::table('newsletter_runs')->where('id', $run)->value('newsletter_id');

        $this->post("/newsletters/{$newsletter}/schedule", [
            'scheduled_for' => '2030-01-01T12:00',
        ])->assertSessionHasErrors('campaign');

        DB::table('newsletter_runs')->where('id', $run)->update(['status' => 'approved']);
        $this->travelTo(Carbon::parse('2030-01-01 17:00:00', 'UTC'));
        $this->post("/newsletters/{$newsletter}/schedule", [
            'scheduled_for' => '2030-01-01T12:00',
        ])->assertSessionHasErrors('scheduled_for');
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'approved']);
    }

    public function test_scheduled_run_can_be_paused_resumed_and_cancelled_without_early_delivery(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $run = $this->makeRun('scheduled-controls');
        DB::table('newsletter_runs')->where('id', $run)->update([
            'status' => 'scheduled',
            'scheduled_at_utc' => '2030-01-01 17:00:00',
            'scheduled_timezone' => 'America/Panama',
        ]);

        $this->post("/newsletter-runs/{$run}/pause")->assertRedirect();
        $this->post("/newsletter-runs/{$run}/resume")->assertRedirect();
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'scheduled']);
        Queue::assertNothingPushed();

        $this->post("/newsletter-runs/{$run}/cancel")->assertRedirect();
        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'cancelled']);
        $this->assertDatabaseHas('newsletter_deliveries', ['newsletter_run_id' => $run, 'status' => 'cancelled']);
    }

    public function test_scheduled_dispatch_command_is_disabled_outside_local_and_testing(): void
    {
        Queue::fake();
        $run = $this->makeRun('production-safety');
        DB::table('newsletter_runs')->where('id', $run)->update([
            'status' => 'scheduled', 'scheduled_at_utc' => '2020-01-01 00:00:00',
            'scheduled_timezone' => 'America/Panama',
        ]);
        app()->detectEnvironment(fn (): string => 'production');

        $this->artisan('newsletters:dispatch-scheduled')->assertExitCode(0);

        $this->assertDatabaseHas('newsletter_runs', ['id' => $run, 'status' => 'scheduled']);
        Queue::assertNothingPushed();
    }

    private function makeRun(string $name): int
    {
        $list = DB::table('lists')->insertGetId(['name' => $name]);
        $segment = DB::table('segments')->insertGetId(['name' => $name]);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        $contact = Contact::create(['email' => $name.'@example.test', 'email_key' => $name.'@example.test']);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $contact->email_key,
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
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => $contact->email_key,
            'status' => 'pending', 'unsubscribe_token_hash' => hash('sha256', $token),
            'unsubscribe_token_encrypted' => Crypt::encryptString($token),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $run;
    }
}
