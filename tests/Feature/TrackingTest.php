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
