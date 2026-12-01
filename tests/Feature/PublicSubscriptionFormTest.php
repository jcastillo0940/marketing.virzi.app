<?php

namespace Tests\Feature;

use App\Domain\Audience\ContactPreferenceToken;
use App\Mail\SubscriptionConfirmationMail;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicSubscriptionFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.random_int(1, 254)]);
    }

    public function test_marketing_can_create_a_public_form_with_double_opt_in_enabled_by_default(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Boletín semanal']);
        $this->get('/forms')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Forms'));

        $this->post('/forms', [
            'name' => 'Suscripción web', 'list_ids' => [(string) $list],
            'privacy_notice' => 'Acepto recibir el boletín solicitado.', 'notice_version' => '2026-11',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $form = DB::table('subscription_forms')->first();
        $this->assertSame(1, (int) $form->double_opt_in);
        $this->assertSame(1, (int) $form->active);
        $this->assertSame([$list], json_decode($form->list_ids, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(32, strlen($form->slug));
    }

    public function test_public_signup_stays_pending_until_a_post_confirmation(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        Mail::fake();
        $form = $this->makeForm();

        $this->get("/subscribe/{$form->slug}")->assertOk()->assertSee('Acepto recibir el boletín solicitado.');
        $this->post("/subscribe/{$form->slug}", [
            'email' => 'new@example.test', 'consent' => '1', 'website' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $contact = Contact::query()->where('email_key', 'new@example.test')->firstOrFail();
        $this->assertDatabaseHas('subscriptions', [
            'contact_id' => $contact->id, 'list_id' => $form->list_id, 'status' => 'pending',
        ]);
        $this->assertDatabaseHas('contact_consents', [
            'contact_id' => $contact->id, 'list_id' => $form->list_id, 'status' => 'pending',
            'source' => 'public_form:'.$form->id, 'notice_version' => '2026-11',
        ]);

        $token = null;
        Mail::assertQueued(SubscriptionConfirmationMail::class, function (SubscriptionConfirmationMail $mail) use (&$token): bool {
            $token = $mail->token;

            return $mail->hasTo('new@example.test');
        });
        $this->assertIsString($token);
        $this->get("/subscribe/confirm/{$token}")->assertOk();
        $this->assertDatabaseHas('subscriptions', ['contact_id' => $contact->id, 'status' => 'pending']);
        $this->post("/subscribe/confirm/{$token}")->assertRedirect();
        $this->assertDatabaseHas('subscriptions', ['contact_id' => $contact->id, 'status' => 'subscribed']);
        $this->assertDatabaseHas('contact_consents', [
            'contact_id' => $contact->id, 'list_id' => $form->list_id, 'status' => 'subscribed',
            'source' => 'double_opt_in', 'notice_version' => '2026-11',
        ]);
        $this->assertSame(1, DB::table('subscription_confirmations')->whereNotNull('confirmed_at')->count());
    }

    public function test_single_opt_in_still_requires_explicit_consent_and_suppression_blocks_signup(): void
    {
        Mail::fake();
        $form = $this->makeForm(['double_opt_in' => false]);
        $this->from("/subscribe/{$form->slug}")->post("/subscribe/{$form->slug}", [
            'email' => 'single@example.test', 'consent' => '', 'website' => '',
        ])->assertRedirect("/subscribe/{$form->slug}")->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('contacts', 0);

        DB::table('suppression_entries')->insert([
            'email_key' => 'blocked@example.test', 'reason' => 'unsubscribe', 'created_at' => now(),
        ]);
        $this->post("/subscribe/{$form->slug}", [
            'email' => 'blocked@example.test', 'consent' => '1', 'website' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contacts', 0);

        $this->post("/subscribe/{$form->slug}", [
            'email' => 'bot@example.test', 'consent' => '1', 'website' => 'https://spam.example',
        ])->assertRedirect();
        $this->assertDatabaseCount('contacts', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_confirmation_token_expires_and_cannot_reactivate_a_global_suppression(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        Mail::fake();
        $form = $this->makeForm();
        $this->post("/subscribe/{$form->slug}", [
            'email' => 'expired@example.test', 'consent' => '1', 'website' => '',
        ])->assertRedirect();
        $token = null;
        Mail::assertQueued(SubscriptionConfirmationMail::class, function (SubscriptionConfirmationMail $mail) use (&$token): bool {
            $token = $mail->token;

            return true;
        });
        Carbon::setTestNow('2026-11-29 12:00:01');
        $this->post("/subscribe/confirm/{$token}")->assertRedirect('/subscribe/confirmed');
        $this->assertDatabaseHas('subscriptions', ['email_key' => 'expired@example.test', 'status' => 'pending']);

        Carbon::setTestNow('2026-11-27 12:00:00');
        $this->post("/subscribe/{$form->slug}", [
            'email' => 'suppressed@example.test', 'consent' => '1', 'website' => '',
        ])->assertRedirect();
        $token = null;
        Mail::assertQueued(SubscriptionConfirmationMail::class, function (SubscriptionConfirmationMail $mail) use (&$token): bool {
            if ($mail->hasTo('suppressed@example.test')) {
                $token = $mail->token;
            }

            return true;
        });
        DB::table('suppression_entries')->insert([
            'email_key' => 'suppressed@example.test', 'reason' => 'complaint', 'created_at' => now(),
        ]);
        $this->post("/subscribe/confirm/{$token}")->assertRedirect('/subscribe/confirmed');
        $this->assertDatabaseHas('subscriptions', ['email_key' => 'suppressed@example.test', 'status' => 'pending']);
    }

    public function test_preferences_center_removes_topics_and_records_global_suppression_on_request(): void
    {
        $firstList = DB::table('lists')->insertGetId(['name' => 'Noticias']);
        $secondList = DB::table('lists')->insertGetId(['name' => 'Ofertas']);
        $email = 'preferences@example.test';
        $contact = Contact::create(['email' => $email, 'email_key' => $email]);
        foreach ([$firstList, $secondList] as $listId) {
            DB::table('subscriptions')->insert([
                'list_id' => $listId, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $token = app(ContactPreferenceToken::class)->forContact((int) $contact->id);

        $this->get("/preferences/{$token}")->assertOk()->assertSee('Noticias')->assertSee('Ofertas');
        $this->post("/preferences/{$token}", ['list_ids' => [(string) $firstList]])->assertRedirect();
        $this->assertDatabaseHas('subscriptions', ['list_id' => $firstList, 'status' => 'subscribed']);
        $this->assertDatabaseHas('subscriptions', ['list_id' => $secondList, 'status' => 'unsubscribed']);
        $this->assertDatabaseCount('suppression_entries', 0);
        $this->assertDatabaseHas('contact_consents', [
            'contact_id' => $contact->id, 'list_id' => $secondList,
            'status' => 'unsubscribed', 'source' => 'preferences_center',
        ]);

        $this->post("/preferences/{$token}", ['unsubscribe_all' => '1'])->assertRedirect();
        $this->assertDatabaseHas('subscriptions', ['list_id' => $firstList, 'status' => 'unsubscribed']);
        $this->assertDatabaseHas('suppression_entries', ['email_key' => $email, 'reason' => 'unsubscribe']);
        $this->assertDatabaseHas('contact_consents', [
            'contact_id' => $contact->id, 'list_id' => $firstList,
            'status' => 'unsubscribed', 'source' => 'preferences_global_unsubscribe',
        ]);
    }

    private function makeForm(array $overrides = []): object
    {
        $list = DB::table('lists')->insertGetId(['name' => 'Form list '.uniqid()]);
        $id = DB::table('subscription_forms')->insertGetId(array_replace([
            'name' => 'Formulario de boletín', 'slug' => str_repeat('a', 32), 'list_ids' => json_encode([$list]),
            'privacy_notice' => 'Acepto recibir el boletín solicitado.', 'notice_version' => '2026-11',
            'double_opt_in' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));

        return (object) ['id' => $id, 'slug' => str_repeat('a', 32), 'list_id' => $list];
    }
}
