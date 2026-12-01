<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewsletterPreflightTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_allows_local_simulation_for_consented_synthetic_audience_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);

        $this->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertOk()
            ->assertJsonPath('can_approve_simulation', true)
            ->assertJsonPath('can_send_real', false)
            ->assertJsonPath('counts.synthetic_eligible', 1)
            ->assertJsonPath('checks.6.key', 'preheader')
            ->assertJsonPath('checks.6.status', 'warning');

        $this->get("/newsletters/{$newsletter}")
            ->assertInertia(fn ($page) => $page->where('preflight.can_approve_simulation', true)
                ->where('preflight.can_send_real', false));
    }

    public function test_preflight_blocks_audience_without_consent_and_reports_production_gaps(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['pending@example.test'], 'pending');

        $this->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertOk()
            ->assertJsonPath('can_approve_simulation', false)
            ->assertJsonPath('checks.1.status', 'blocked')
            ->assertJsonPath('checks.1.key', 'audience')
            ->assertJsonPath('can_send_real', false);
    }

    public function test_preflight_evaluates_a_saved_nested_segment_tree(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);
        $versionId = DB::table('newsletters')->where('id', $newsletter)->value('segment_version_id');
        DB::table('segment_versions')->where('id', $versionId)->update([
            'operator' => 'all',
            'rules' => json_encode([
                'type' => 'group',
                'operator' => 'all',
                'children' => [[
                    'type' => 'rule', 'field' => 'gender', 'operator' => 'is', 'value' => 'unspecified',
                ]],
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertOk()
            ->assertJsonPath('counts.eligible', 1)
            ->assertJsonPath('counts.synthetic_eligible', 1)
            ->assertJsonPath('can_approve_simulation', true);
    }

    public function test_production_preflight_never_allows_sending_and_lists_unverified_requirements(): void
    {
        app()->detectEnvironment(fn (): string => 'production');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);
        $csrf = Str::random(40);

        $this->withSession(['_token' => $csrf])
            ->postJson("/api/v1/campaigns/{$newsletter}/preflight", [], ['X-CSRF-TOKEN' => $csrf])
            ->assertOk()
            ->assertJsonPath('can_approve_simulation', false)
            ->assertJsonPath('can_send_real', false)
            ->assertJsonPath('checks.5.key', 'sender')
            ->assertJsonPath('checks.5.status', 'blocked');
    }

    public function test_local_preflight_blocks_when_synthetic_audience_exceeds_one_hundred(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $emails = array_map(fn (int $index): string => "user{$index}@example.test", range(1, 101));
        $newsletter = $this->makeNewsletter($emails);

        $this->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertOk()
            ->assertJsonPath('can_approve_simulation', false)
            ->assertJsonPath('counts.synthetic_eligible', 101)
            ->assertJsonPath('checks.1.status', 'blocked');
    }

    public function test_preflight_blocks_invalid_saved_link_and_missing_content(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);
        DB::table('newsletters')->where('id', $newsletter)->update([
            'body' => '', 'link_url' => 'http://example.test', 'link_label' => 'Abrir',
        ]);

        $this->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertOk()
            ->assertJsonPath('checks.0.key', 'content')
            ->assertJsonPath('checks.0.status', 'blocked')
            ->assertJsonPath('checks.2.key', 'links')
            ->assertJsonPath('checks.2.status', 'blocked')
            ->assertJsonPath('can_approve_simulation', false);
    }

    public function test_preflight_blocks_local_transport_outside_mailpit_or_test_array(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);
        config(['mail.default' => 'log']);

        $this->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertOk()
            ->assertJsonPath('checks.4.key', 'transport')
            ->assertJsonPath('checks.4.status', 'blocked')
            ->assertJsonPath('can_approve_simulation', false);
    }

    public function test_users_without_newsletter_view_cannot_read_preflight(): void
    {
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);

        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->postJson("/api/v1/campaigns/{$newsletter}/preflight")
            ->assertForbidden();
    }

    public function test_approval_recalculates_preflight_and_rejects_a_draft_without_audience(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['sinconsentimiento@example.test'], 'pending');

        $this->post("/newsletters/{$newsletter}/approve")
            ->assertSessionHasErrors('campaign');
        $this->assertDatabaseCount('newsletter_runs', 0);
    }

    public function test_approval_rechecks_transport_and_refuses_non_capture_mailer(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $newsletter = $this->makeNewsletter(['subscriber@example.test']);
        config(['mail.default' => 'log']);

        $this->post("/newsletters/{$newsletter}/approve")
            ->assertSessionHasErrors('campaign');
        $this->assertDatabaseCount('newsletter_runs', 0);
    }

    /** @param list<string> $emails */
    private function makeNewsletter(array $emails, string $subscriptionStatus = 'subscribed'): int
    {
        $list = DB::table('lists')->insertGetId(['name' => 'Preflight List']);
        $segment = DB::table('segments')->insertGetId(['name' => 'Preflight Segment']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        foreach ($emails as $email) {
            $contact = Contact::create(['email' => $email, 'email_key' => $email]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => $subscriptionStatus, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return DB::table('newsletters')->insertGetId([
            'name' => 'Preflight', 'subject' => 'Novedades', 'heading' => 'Hola', 'body' => 'Texto',
            'segment_version_id' => $version, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
