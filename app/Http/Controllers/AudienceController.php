<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AudienceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Audience', [
            'lists' => DB::table('lists')->orderBy('name')->get(['id', 'name']),
            'suppressions' => DB::table('suppression_entries')->orderByDesc('created_at')
                ->orderBy('email_key')->paginate(20, ['email_key', 'reason', 'created_at']),
        ]);
    }

    public function storeList(Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:lists,name']]);
        DB::table('lists')->insert([...$input, 'created_at' => now(), 'updated_at' => now()]);

        return to_route('audience.index');
    }

    public function storeConsent(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'list_id' => ['required', 'integer', 'exists:lists,id'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'status' => ['required', Rule::in(['pending', 'subscribed', 'unsubscribed'])],
            'source' => ['required', 'string', 'max:120'],
            'evidence' => ['required', 'string', 'max:2000'],
            'notice_version' => ['required', 'string', 'max:40'],
        ]);

        DB::transaction(function () use ($input, $request): void {
            $key = Str::lower($input['email']);
            $contact = Contact::query()->where('email_key', $key)->lockForUpdate()->first();
            if ($contact === null) {
                throw ValidationException::withMessages(['email' => 'Primero registra este contacto.']);
            }

            $identity = ['list_id' => $input['list_id'], 'contact_id' => $contact->id];
            $subscription = DB::table('subscriptions')->where($identity)->first();
            if ($input['status'] !== 'unsubscribed' && (
                $subscription?->status === 'unsubscribed'
                || DB::table('suppression_entries')->where('email_key', $key)->exists()
            )) {
                throw ValidationException::withMessages(['email' => 'Esta dirección tiene una baja o supresión previa.']);
            }

            $state = ['email_key' => $key, 'status' => $input['status']];
            $time = now();
            DB::table('subscriptions')->upsert([
                [...$identity, ...$state, 'created_at' => $time, 'updated_at' => $time],
            ], ['list_id', 'contact_id'], ['email_key', 'status', 'updated_at']);

            DB::table('contact_consents')->insert([
                ...$identity,
                ...$state,
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'source' => $input['source'],
                'evidence' => $input['evidence'],
                'notice_version' => $input['notice_version'],
                'created_at' => $time,
            ]);
        });

        return to_route('audience.index');
    }

    public function storeSuppression(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'reason' => ['required', Rule::in(['unsubscribe', 'complaint', 'bounce', 'manual'])],
        ]);

        DB::transaction(function () use ($input, $request): void {
            $key = Str::lower($input['email']);
            Contact::query()->where('email_key', $key)->lockForUpdate()->first();
            DB::table('suppression_entries')->insertOrIgnore([
                'email_key' => $key,
                'reason' => $input['reason'],
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'created_at' => now(),
            ]);
            DB::table('subscriptions')->where('email_key', $key)
                ->update(['status' => 'unsubscribed', 'updated_at' => now()]);
        });

        return to_route('audience.index');
    }
}
