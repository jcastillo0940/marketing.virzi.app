<?php

namespace Tests\Feature;

use App\Mail\NewsletterPreview;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulation_instruments_click_and_open_with_opaque_tokens_and_deduplicates_events(): void
    {
        config(['queue.default' => 'sync']);
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $contact = Contact::create(['email' => 'private@example.test', 'email_key' => 'private@example.test']);
        $list = DB::table('lists')->insertGetId(['name' => 'QA']);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => 'private@example.test',
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $segment = DB::table('segments')->insertGetId(['name' => 'QA']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all', 'version' => 1,
            'rules' => '[]', 'created_at' => now(),
        ]);
        $this->post('/newsletters', [
            'name' => 'QA', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
            'link_url' => 'https://example.test/destino?campana=1', 'link_label' => 'Abrir',
            'track_opens' => true, 'track_clicks' => true,
            'segment_version_id' => $version,
        ])->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');
        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $run = (int) DB::table('newsletter_runs')->value('id');
        $snapshot = json_decode(DB::table('newsletter_runs')->where('id', $run)->value('content'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($snapshot['track_opens']);
        $this->assertTrue($snapshot['track_clicks']);
        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();

        $delivery = DB::table('newsletter_deliveries')->first();
        $this->assertSame(hash('sha256', $contact->email), hash('sha256', $delivery->email_key));
        $this->assertNotEmpty($delivery->tracking_token_hash);
        $token = DB::table('newsletter_deliveries')->where('id', $delivery->id)->value('tracking_token_encrypted');
        $plainToken = Crypt::decryptString($token);
        Mail::assertSent(NewsletterPreview::class, function ($mail) use ($contact): bool {
            $html = $mail->render();
            $this->assertStringNotContainsString($contact->email, $html);
            $this->assertStringContainsString('/t/click/', $html);
            $this->assertStringContainsString('/t/open/', $html);

            return $mail->hasTo($contact->email);
        });

        $this->get("/t/open/{$plainToken}.gif")->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get("/t/open/{$plainToken}.gif")->assertOk();
        $this->assertDatabaseCount('newsletter_tracking_events', 1);
        $this->assertDatabaseHas('newsletter_tracking_events', ['delivery_id' => $delivery->id, 'type' => 'open']);
        $this->assertDatabaseMissing('newsletter_tracking_events', ['email_key' => 'private@example.test']);

        $this->get("/t/click/{$plainToken}")->assertRedirect('https://example.test/destino?campana=1');
        $this->get("/t/click/{$plainToken}")->assertRedirect('https://example.test/destino?campana=1');
        $this->assertSame(1, DB::table('newsletter_tracking_events')->where('delivery_id', $delivery->id)->where('type', 'click')->count());
        $this->assertDatabaseHas('newsletter_tracking_events', ['delivery_id' => $delivery->id, 'type' => 'click']);
    }

    public function test_mjml_campaign_tracks_every_link_and_redirects_only_to_approved_destinations(): void
    {
        config(['queue.default' => 'sync']);
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $contact = Contact::create(['email' => 'mjml@example.test', 'email_key' => 'mjml@example.test']);
        $list = DB::table('lists')->insertGetId(['name' => 'QA']);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => 'mjml@example.test',
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $segment = DB::table('segments')->insertGetId(['name' => 'QA']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all', 'version' => 1,
            'rules' => '[]', 'created_at' => now(),
        ]);
        $mjml = '<mjml><mj-body><mj-section><mj-column>'
            .'<mj-button href="https://wa.me/50760000000">WhatsApp</mj-button>'
            .'<mj-image src="https://cdn.example.test/foto.jpg" href="https://wa.me/50760000000"></mj-image>'
            .'<mj-button href="https://tienda.example.test/canastas">Tienda</mj-button>'
            .'</mj-column></mj-section></mj-body></mjml>';
        $this->post('/newsletters', [
            'name' => 'MJML', 'subject' => 'Canastas', 'mjml_source' => $mjml,
            'track_opens' => true, 'track_clicks' => true, 'segment_version_id' => $version,
        ])->assertRedirect();
        $newsletter = (int) DB::table('newsletters')->value('id');
        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $run = (int) DB::table('newsletter_runs')->value('id');
        $this->post("/newsletter-runs/{$run}/send")->assertRedirect();

        $delivery = DB::table('newsletter_deliveries')->first();
        $token = Crypt::decryptString($delivery->tracking_token_encrypted);
        Mail::assertSent(NewsletterPreview::class, function ($mail) use ($token): bool {
            $html = $mail->render();
            $this->assertStringContainsString("/t/click/{$token}?l=0", $html);
            $this->assertStringContainsString("/t/click/{$token}?l=1", $html);
            $this->assertStringNotContainsString('href="https://wa.me/', $html);
            $this->assertStringNotContainsString('href="https://tienda.example.test', $html);
            $this->assertMatchesRegularExpression('#href="[^"]*/u/[A-Za-z0-9]+"#', $html);

            return true;
        });

        $this->get("/t/click/{$token}?l=1")->assertRedirect('https://tienda.example.test/canastas');
        $this->get("/t/click/{$token}?l=0")->assertRedirect('https://wa.me/50760000000');
        $this->get("/t/click/{$token}?l=0")->assertRedirect('https://wa.me/50760000000');
        $this->get("/t/click/{$token}?l=9")->assertNotFound();
        $this->assertSame(1, DB::table('newsletter_tracking_events')->where('type', 'click')->count());
        $this->assertSame(2, DB::table('newsletter_link_clicks')->where('delivery_id', $delivery->id)->count());
        $this->assertDatabaseHas('newsletter_link_clicks', ['link_index' => 1, 'url' => 'https://tienda.example.test/canastas']);
    }

    public function test_only_explicit_tests_and_simulations_prefix_the_subject(): void
    {
        $this->assertSame('Canastas', (new NewsletterPreview('Canastas', '', '', null))->envelope()->subject);
        $this->assertSame('[PRUEBA] Canastas', (new NewsletterPreview('Canastas', '', '', null, test: true))->envelope()->subject);
        $this->assertSame('[SIMULACIÓN] Canastas', (new NewsletterPreview('Canastas', '', '', null, simulation: true))->envelope()->subject);
    }

    public function test_invalid_tracking_token_does_not_create_an_event(): void
    {
        $this->get('/t/open/'.str_repeat('z', 64).'.gif')->assertNotFound();
        $this->get('/t/click/'.str_repeat('z', 64))->assertNotFound();
        $this->assertDatabaseCount('newsletter_tracking_events', 0);
    }

    public function test_tracking_is_off_by_default_for_new_newsletters(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/newsletters', [
            'name' => 'Sin medición', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
        ])->assertRedirect();
        $this->assertDatabaseHas('newsletters', [
            'name' => 'Sin medición', 'track_opens' => false, 'track_clicks' => false,
        ]);
    }
}
