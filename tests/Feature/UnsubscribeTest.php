<?php

namespace Tests\Feature;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_unsubscribe_requires_post_and_suppresses_address_idempotently(): void
    {
        $contact = Contact::create(['email' => 'person@example.test', 'email_key' => 'person@example.test']);
        $list = DB::table('lists')->insertGetId(['name' => 'News']);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => 'person@example.test',
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $segment = DB::table('segments')->insertGetId(['name' => 'News']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all', 'version' => 1,
            'rules' => '[]', 'created_at' => now(),
        ]);
        $newsletter = DB::table('newsletters')->insertGetId([
            'name' => 'News', 'subject' => 'News', 'heading' => 'News', 'body' => 'News',
            'segment_version_id' => $version, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('newsletter_runs')->insertGetId([
            'newsletter_id' => $newsletter, 'segment_version_id' => $version, 'status' => 'completed',
            'content' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = str_repeat('a', 64);
        DB::table('newsletter_deliveries')->insert([
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => 'person@example.test',
            'status' => 'accepted', 'unsubscribe_token_hash' => hash('sha256', $token),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/u/'.$token)->assertOk()->assertSee('Cancelar suscripción');
        $this->assertDatabaseMissing('suppression_entries', ['email_key' => 'person@example.test']);
        $this->post('/u/'.$token)->assertRedirect('/unsubscribed');
        $this->post('/u/'.$token)->assertRedirect('/unsubscribed');
        $this->assertDatabaseHas('suppression_entries', ['email_key' => 'person@example.test', 'reason' => 'unsubscribe']);
        $this->assertDatabaseHas('subscriptions', ['email_key' => 'person@example.test', 'status' => 'unsubscribed']);
        $this->assertSame(1, DB::table('suppression_entries')->where('email_key', 'person@example.test')->count());
        $this->assertSame(1, DB::table('contact_consents')->where('source', 'email_one_click')->count());
        $this->assertNotNull(DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->value('unsubscribed_at'));
    }

    public function test_invalid_unsubscribe_tokens_do_not_mutate_the_audience(): void
    {
        $this->post('/u/'.str_repeat('b', 64))->assertNotFound();
        $this->assertDatabaseCount('suppression_entries', 0);
    }
}
