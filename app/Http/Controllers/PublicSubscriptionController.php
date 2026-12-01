<?php

namespace App\Http\Controllers;

use App\Domain\Audience\ContactPreferenceToken;
use App\Domain\Automations\AutomationEngine;
use App\Mail\SubscriptionConfirmationMail;
use App\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @phpstan-type SubscriptionFormRow object{id:int, name:string, slug:string, list_ids:string, privacy_notice:string, notice_version:string, double_opt_in:int, active:int}
 * @phpstan-type ConfirmationRow object{id:int, form_id:int, contact_id:int, email_key:string, list_ids:string, notice_version:string, token_hash:string, expires_at:string, confirmed_at:string|null, created_at:string, updated_at:string}
 */
class PublicSubscriptionController extends Controller
{
    public function show(string $slug): View
    {
        $form = $this->activeForm($slug);
        $listNames = DB::table('lists')->whereIn('id', json_decode($form->list_ids, true, flags: JSON_THROW_ON_ERROR))
            ->orderBy('name')->pluck('name');

        return view('subscribe.form', ['form' => $form, 'listNames' => $listNames]);
    }

    public function submit(Request $request, string $slug, ContactPreferenceToken $preferences, AutomationEngine $automations): RedirectResponse
    {
        $form = $this->activeForm($slug);
        $input = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'consent' => ['accepted'],
            'website' => ['nullable', 'string', 'max:200'],
        ]);
        if (filled($input['website'] ?? null)) {
            return to_route('subscribe.received');
        }
        $email = Str::lower(trim($input['email']));
        $syntheticEmail = Str::endsWith($email, '.test');
        if ((app()->environment('local', 'testing') && ! $syntheticEmail)
            || (app()->environment('production') && $syntheticEmail)) {
            return to_route('subscribe.received');
        }
        $token = null;
        $pendingIds = [];
        $contactId = null;
        $consentEventId = null;
        $name = (string) $form->name;
        DB::transaction(function () use ($form, $email, &$token, &$pendingIds, &$contactId, &$consentEventId): void {
            if (DB::table('suppression_entries')->where('email_key', $email)->exists()) {
                return;
            }
            $contact = Contact::query()->where('email_key', $email)->lockForUpdate()->first();
            if ($contact?->archived) {
                return;
            }
            if ($contact === null) {
                $contact = Contact::create(['email' => $email, 'email_key' => $email]);
            }
            $contactId = (int) $contact->id;

            $listIds = array_map('intval', json_decode($form->list_ids, true, flags: JSON_THROW_ON_ERROR));
            $time = now();
            foreach ($listIds as $listId) {
                $subscription = DB::table('subscriptions')->where(['list_id' => $listId, 'contact_id' => $contact->id])->first();
                if ($subscription?->status === 'subscribed') {
                    continue;
                }
                $status = (bool) $form->double_opt_in ? 'pending' : 'subscribed';
                DB::table('subscriptions')->upsert([[
                    'list_id' => $listId, 'contact_id' => $contact->id, 'email_key' => $email,
                    'status' => $status, 'created_at' => $time, 'updated_at' => $time,
                ]], ['list_id', 'contact_id'], ['email_key', 'status', 'updated_at']);
                $consentId = DB::table('contact_consents')->insertGetId([
                    'list_id' => $listId, 'contact_id' => $contact->id, 'actor_id' => null,
                    'email_key' => $email, 'status' => (bool) $form->double_opt_in ? 'pending' : 'subscribed',
                    'source' => 'public_form:'.$form->id,
                    'evidence' => 'Consentimiento explícito registrado en formulario '.$form->id,
                    'notice_version' => $form->notice_version, 'created_at' => $time,
                ]);
                if ((bool) $form->double_opt_in) {
                    $pendingIds[] = $listId;
                } else {
                    $consentEventId ??= $consentId;
                }
            }

            if ($pendingIds === []) {
                return;
            }
            DB::table('subscription_confirmations')->where('contact_id', $contact->id)
                ->where('form_id', $form->id)->whereNull('confirmed_at')
                ->update(['expires_at' => $time, 'updated_at' => $time]);
            $token = Str::random(64);
            DB::table('subscription_confirmations')->insert([
                'form_id' => $form->id, 'contact_id' => $contact->id, 'email_key' => $email,
                'list_ids' => json_encode($pendingIds, JSON_THROW_ON_ERROR),
                'notice_version' => $form->notice_version, 'token_hash' => hash('sha256', $token),
                'expires_at' => $time->copy()->addHours(24), 'confirmed_at' => null,
                'created_at' => $time, 'updated_at' => $time,
            ]);
        });

        if ($token !== null) {
            $preferencesUrl = $contactId === null ? null
                : route('preferences.show', $preferences->forContact($contactId));
            Mail::mailer(app()->environment('testing') ? 'array' : (app()->environment('local') ? 'mailpit' : 'smtp'))
                ->to($email)->queue(new SubscriptionConfirmationMail($token, $name, $preferencesUrl));
        }
        if ($consentEventId !== null && $contactId !== null) {
            $automations->trigger('consent_confirmed', $contactId, 'consent:'.$consentEventId);
        }

        return to_route('subscribe.received');
    }

    public function confirmation(string $token): View|RedirectResponse
    {
        $confirmation = $this->findConfirmation($token);
        if ($confirmation === null || $confirmation->confirmed_at !== null
            || ! now()->lessThan($confirmation->expires_at)) {
            return to_route('subscribe.confirmed');
        }

        return view('subscribe.confirm', ['token' => $token]);
    }

    public function confirm(Request $request, string $token, AutomationEngine $automations): RedirectResponse
    {
        $confirmedContact = null;
        $sourceKey = null;
        DB::transaction(function () use ($token, &$confirmedContact, &$sourceKey): void {
            $confirmation = DB::table('subscription_confirmations')->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()->first();
            if ($confirmation === null || $confirmation->confirmed_at !== null
                || ! now()->lessThan($confirmation->expires_at)) {
                return;
            }
            if (DB::table('suppression_entries')->where('email_key', $confirmation->email_key)->exists()) {
                DB::table('subscription_confirmations')->where('id', $confirmation->id)
                    ->update(['expires_at' => now(), 'updated_at' => now()]);

                return;
            }
            $listIds = json_decode($confirmation->list_ids, true, flags: JSON_THROW_ON_ERROR);
            $time = now();
            $activated = DB::table('subscriptions')->where('contact_id', $confirmation->contact_id)
                ->where('email_key', $confirmation->email_key)->whereIn('list_id', $listIds)
                ->where('status', 'pending')->update(['status' => 'subscribed', 'updated_at' => $time]);
            if ($activated > 0) {
                $confirmedContact = (int) $confirmation->contact_id;
                $sourceKey = 'doi-confirmation:'.$confirmation->id;
            }
            foreach ($listIds as $listId) {
                if (! DB::table('subscriptions')->where([
                    'contact_id' => $confirmation->contact_id, 'email_key' => $confirmation->email_key,
                    'list_id' => $listId, 'status' => 'subscribed',
                ])->exists()) {
                    continue;
                }
                DB::table('contact_consents')->insert([
                    'list_id' => $listId, 'contact_id' => $confirmation->contact_id, 'actor_id' => null,
                    'email_key' => $confirmation->email_key, 'status' => 'subscribed',
                    'source' => 'double_opt_in', 'evidence' => 'Confirmación por email del formulario '.$confirmation->form_id,
                    'notice_version' => $confirmation->notice_version, 'created_at' => $time,
                ]);
            }
            DB::table('subscription_confirmations')->where('id', $confirmation->id)
                ->update(['confirmed_at' => $time, 'updated_at' => $time]);
        });

        if ($confirmedContact !== null && $sourceKey !== null) {
            $automations->trigger('consent_confirmed', $confirmedContact, $sourceKey);
        }

        return to_route('subscribe.confirmed');
    }

    public function received(): View
    {
        return view('subscribe.received');
    }

    public function confirmed(): View
    {
        return view('subscribe.confirmed');
    }

    /** @return SubscriptionFormRow */
    private function activeForm(string $slug): object
    {
        /** @var SubscriptionFormRow|null $form */
        $form = DB::table('subscription_forms')->where('slug', $slug)->where('active', true)->first();
        if ($form === null) {
            throw new NotFoundHttpException;
        }

        return $form;
    }

    /** @return ConfirmationRow|null */
    private function findConfirmation(string $token): ?object
    {
        abort_unless(preg_match('/\A[a-zA-Z0-9]{64}\z/', $token) === 1, 404);

        /** @var ConfirmationRow|null $confirmation */
        $confirmation = DB::table('subscription_confirmations')->where('token_hash', hash('sha256', $token))->first();

        return $confirmation;
    }
}
