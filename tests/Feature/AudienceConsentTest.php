<?php

namespace Tests\Feature;

use App\Domain\Audience\EligibleRecipients;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AudienceConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_consent_can_be_recorded_and_suppression_prevents_future_opt_in(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $contact = Contact::create(['email' => 'qa@example.test', 'email_key' => 'qa@example.test']);
        $this->post('/audience/lists', ['name' => 'Promociones'])->assertRedirect('/audience');
        $list = DB::table('lists')->value('id');
        $consent = [
            'list_id' => $list,
            'email' => $contact->email,
            'status' => 'subscribed',
            'source' => 'Formulario de prueba',
            'evidence' => 'Registro sintético',
            'notice_version' => 'v1',
        ];

        $this->post('/audience/consents', array_diff_key($consent, ['evidence' => true]))
            ->assertSessionHasErrors('evidence');
        $this->post('/audience/consents', $consent)->assertRedirect('/audience');
        $this->assertDatabaseHas('subscriptions', ['contact_id' => $contact->id, 'status' => 'subscribed']);
        $this->assertTrue(app(EligibleRecipients::class)->forList((int) $list)->exists());
        $this->assertDatabaseHas('contact_consents', ['contact_id' => $contact->id, 'notice_version' => 'v1']);

        $this->post('/audience/suppressions', ['email' => 'QA@example.test', 'reason' => 'unsubscribe'])
            ->assertRedirect('/audience');
        $this->post('/audience/consents', $consent)->assertSessionHasErrors('email');
        $this->assertDatabaseHas('subscriptions', ['contact_id' => $contact->id, 'status' => 'unsubscribed']);
        $this->assertFalse(app(EligibleRecipients::class)->forList((int) $list)->exists());
        $this->assertDatabaseHas('suppression_entries', ['email_key' => 'qa@example.test']);
    }

    public function test_branch_role_cannot_manage_consent(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->post('/audience/suppressions', ['email' => 'qa@example.test', 'reason' => 'unsubscribe'])
            ->assertForbidden();
    }
}
