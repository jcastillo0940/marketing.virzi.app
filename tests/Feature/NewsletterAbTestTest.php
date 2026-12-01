<?php

namespace Tests\Feature;

use App\Jobs\DeliverLocalNewsletter;
use App\Mail\NewsletterPreview;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NewsletterAbTestTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_can_save_an_ab_draft_with_a_second_content_variant(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));

        $this->post('/newsletters', $this->abDraft())->assertRedirect()->assertSessionHasNoErrors();

        $draft = DB::table('newsletters')->first();
        $this->assertSame(1, (int) $draft->ab_enabled);
        $this->assertSame(30, (int) $draft->ab_test_percent);
        $this->assertSame(90, (int) $draft->ab_duration_minutes);
        $this->assertSame('click_rate', $draft->ab_metric);
        $this->assertSame('Asunto B', json_decode($draft->ab_variant_b, true, flags: JSON_THROW_ON_ERROR)['subject']);
    }

    public function test_click_rate_requires_click_tracking_and_valid_ab_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));

        $this->from('/newsletters')->post('/newsletters', $this->abDraft(['track_clicks' => false]))
            ->assertRedirect('/newsletters')->assertSessionHasErrors('ab_metric');
        $this->from('/newsletters')->post('/newsletters', $this->abDraft(['ab_test_percent' => 9]))
            ->assertRedirect('/newsletters')->assertSessionHasErrors('ab_test_percent');
        $this->from('/newsletters')->post('/newsletters', $this->abDraft(['ab_duration_minutes' => 1441]))
            ->assertRedirect('/newsletters')->assertSessionHasErrors('ab_duration_minutes');

        $this->assertDatabaseCount('newsletters', 0);
    }

    public function test_approval_snapshots_variants_and_holds_the_unselected_cohort(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $version = $this->createAudience(10);
        $this->post('/newsletters', $this->abDraft(['segment_version_id' => $version, 'ab_test_percent' => 40]))->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');

        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect()->assertSessionHasNoErrors();

        $run = DB::table('newsletter_runs')->first();
        $deliveries = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)->get();
        $snapshot = json_decode($run->content, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Asunto A', $snapshot['variants']['A']['subject']);
        $this->assertSame('Asunto B', $snapshot['variants']['B']['subject']);
        $this->assertSame(90, $snapshot['ab_test']['duration_minutes']);
        $this->assertSame(2, $deliveries->where('variant_key', 'A')->count());
        $this->assertSame(2, $deliveries->where('variant_key', 'B')->count());
        $this->assertSame(6, $deliveries->where('status', 'held')->count());
        $this->assertSame(4, $deliveries->where('status', 'pending')->count());
        $this->assertSame(6, $deliveries->whereNull('variant_key')->count());
    }

    public function test_preflight_blocks_ab_audiences_too_small_to_hold_a_winner_cohort(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $version = $this->createAudience(2);
        $this->post('/newsletters', $this->abDraft(['segment_version_id' => $version]))->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');

        $this->post("/newsletters/{$newsletter}/approve")
            ->assertRedirect()->assertSessionHasErrors('campaign');

        $this->assertDatabaseCount('newsletter_runs', 0);
    }

    public function test_delivery_and_tracking_use_the_assigned_variant_snapshot(): void
    {
        config(['queue.default' => 'sync']);
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $version = $this->createAudience(10);
        $this->post('/newsletters', $this->abDraft(['segment_version_id' => $version, 'ab_test_percent' => 40]))->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');
        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $run = DB::table('newsletter_runs')->first();
        $delivery = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
            ->where('variant_key', 'B')->first();
        DB::table('newsletter_runs')->where('id', $run->id)->update(['status' => 'queued']);

        DeliverLocalNewsletter::dispatchSync((int) $delivery->id);

        Mail::assertSent(NewsletterPreview::class, fn (NewsletterPreview $mail): bool => $mail->envelope()->subject === '[SIMULACIÓN] Asunto B'
            && str_contains($mail->render(), 'Contenido B')
        );
        $token = Crypt::decryptString($delivery->tracking_token_encrypted);
        $this->get("/t/click/{$token}")->assertRedirect('https://example.test/b');
    }

    public function test_ab_window_starts_on_send_and_auto_winner_releases_held_deliveries_once(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $version = $this->createAudience(20);
        $this->post('/newsletters', $this->abDraft([
            'segment_version_id' => $version, 'ab_test_percent' => 40, 'ab_duration_minutes' => 15,
        ]))->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');
        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $run = DB::table('newsletter_runs')->first();

        $this->post("/newsletter-runs/{$run->id}/send")->assertRedirect();
        $run = DB::table('newsletter_runs')->where('id', $run->id)->first();
        $this->assertSame('awaiting_winner', $run->experiment_status);
        $this->assertSame('2026-11-27 12:15:00', Carbon::parse($run->ab_test_ends_at)->toDateTimeString());

        $a = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)->where('variant_key', 'A')->get();
        $b = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)->where('variant_key', 'B')->get();
        foreach ($a as $index => $delivery) {
            DB::table('newsletter_deliveries')->where('id', $delivery->id)->update(['status' => 'accepted']);
            if ($index === 0) {
                DB::table('newsletter_tracking_events')->insert([
                    'delivery_id' => $delivery->id, 'type' => 'click', 'first_seen_at' => now(),
                ]);
            }
        }
        foreach ($b as $delivery) {
            DB::table('newsletter_deliveries')->where('id', $delivery->id)->update(['status' => 'accepted']);
        }
        Carbon::setTestNow('2026-11-27 12:15:00');

        $this->artisan('newsletters:resolve-ab-tests')->assertExitCode(0);
        $this->assertDatabaseHas('newsletter_runs', [
            'id' => $run->id, 'experiment_status' => 'winner_selected', 'ab_winner_variant' => 'A',
        ]);
        $this->assertSame(16, DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
            ->where('variant_key', 'A')->count());
        $this->assertSame(0, DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)->where('status', 'held')->count());
        $this->artisan('newsletters:resolve-ab-tests')->assertExitCode(0);
        $this->assertSame(20, DB::table('newsletter_outbox')->where('event_type', 'newsletter.delivery.dispatch')->count());
    }

    public function test_tie_requires_authorized_manual_winner_after_the_window(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $version = $this->createAudience(10);
        $this->post('/newsletters', $this->abDraft([
            'segment_version_id' => $version, 'ab_test_percent' => 40, 'ab_duration_minutes' => 15,
        ]))->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');
        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $runId = (int) DB::table('newsletter_runs')->value('id');
        $this->post("/newsletter-runs/{$runId}/send")->assertRedirect();
        DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
            ->whereIn('variant_key', ['A', 'B'])->update(['status' => 'accepted']);
        Carbon::setTestNow('2026-11-27 12:15:00');

        $this->artisan('newsletters:resolve-ab-tests')->assertExitCode(0);
        $this->assertDatabaseHas('newsletter_runs', ['id' => $runId, 'experiment_status' => 'tie']);
        $this->post("/newsletter-runs/{$runId}/winner", ['winner' => 'A'])->assertRedirect();
        $this->assertDatabaseHas('newsletter_runs', [
            'id' => $runId, 'experiment_status' => 'winner_selected', 'ab_winner_variant' => 'A',
        ]);
        $this->assertSame(8, DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
            ->where('variant_key', 'A')->count());
        $this->assertDatabaseHas('audit_logs', ['newsletter_run_id' => $runId, 'action' => 'campaign.ab_winner_selected']);
    }

    private function createAudience(int $count): int
    {
        $list = DB::table('lists')->insertGetId(['name' => 'A/B audience']);
        $segment = DB::table('segments')->insertGetId(['name' => 'A/B segment']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);

        for ($index = 1; $index <= $count; $index++) {
            $email = "ab{$index}@example.test";
            $contact = Contact::create(['email' => $email, 'email_key' => $email]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id,
                'email_key' => $email, 'status' => 'subscribed',
            ]);
        }

        return $version;
    }

    /** @return array<string, mixed> */
    private function abDraft(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Campaña A/B',
            'subject' => 'Asunto A',
            'preheader' => null,
            'heading' => 'Título A',
            'body' => 'Contenido A',
            'link_label' => 'Ver oferta',
            'link_url' => 'https://example.test/oferta',
            'track_clicks' => true,
            'ab_enabled' => true,
            'ab_test_percent' => 30,
            'ab_duration_minutes' => 90,
            'ab_metric' => 'click_rate',
            'ab_variant_b' => [
                'subject' => 'Asunto B',
                'preheader' => 'Resumen B',
                'heading' => 'Título B',
                'body' => 'Contenido B',
                'link_label' => 'Descubrir B',
                'link_url' => 'https://example.test/b',
            ],
        ], $overrides);
    }
}
