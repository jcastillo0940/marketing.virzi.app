<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @phpstan-type PreferenceRow object{id:int, contact_id:int, token_hash:string, token_encrypted:string} */
class ContactPreferenceController extends Controller
{
    public function show(string $token): View
    {
        $preference = $this->preference($token);
        $subscriptions = DB::table('subscriptions')->join('lists', 'lists.id', '=', 'subscriptions.list_id')
            ->where('subscriptions.contact_id', $preference->contact_id)
            ->where('subscriptions.status', 'subscribed')->orderBy('lists.name')
            ->get(['subscriptions.list_id as id', 'lists.name']);

        return view('preferences.center', ['token' => $token, 'subscriptions' => $subscriptions]);
    }

    public function update(Request $request, string $token): RedirectResponse
    {
        $input = $request->validate([
            'list_ids' => ['nullable', 'array', 'max:20'],
            'list_ids.*' => ['required', 'integer', 'distinct', 'exists:lists,id'],
            'unsubscribe_all' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($input, $token): void {
            $preference = DB::table('contact_preference_tokens')->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()->first();
            if ($preference === null) {
                return;
            }
            $time = now();
            $all = (bool) ($input['unsubscribe_all'] ?? false);
            $selected = array_map('intval', $input['list_ids'] ?? []);
            $query = DB::table('subscriptions')->where('contact_id', $preference->contact_id)
                ->whereIn('status', $all ? ['subscribed', 'pending'] : ['subscribed']);
            if (! $all) {
                $query->whereNotIn('list_id', $selected);
            }
            $removed = $query->get(['list_id', 'email_key']);
            foreach ($removed as $subscription) {
                DB::table('subscriptions')->where([
                    'contact_id' => $preference->contact_id, 'list_id' => $subscription->list_id,
                    'status' => 'subscribed',
                ])->update(['status' => 'unsubscribed', 'updated_at' => $time]);
                DB::table('contact_consents')->insert([
                    'list_id' => $subscription->list_id, 'contact_id' => $preference->contact_id,
                    'actor_id' => null, 'email_key' => $subscription->email_key, 'status' => 'unsubscribed',
                    'source' => $all ? 'preferences_global_unsubscribe' : 'preferences_center',
                    'evidence' => $all ? 'Baja global solicitada desde el centro de preferencias'
                        : 'Baja de tema solicitada desde el centro de preferencias',
                    'notice_version' => 'preferences-v1', 'created_at' => $time,
                ]);
            }
            if ($all) {
                DB::table('subscriptions')->where('contact_id', $preference->contact_id)
                    ->update(['status' => 'unsubscribed', 'updated_at' => $time]);
                DB::table('suppression_entries')->insertOrIgnore([
                    'email_key' => DB::table('contacts')->where('id', $preference->contact_id)->value('email_key'),
                    'reason' => 'unsubscribe', 'actor_id' => null, 'created_at' => $time,
                ]);
            }
        });

        return to_route('preferences.show', $token);
    }

    /** @return PreferenceRow */
    private function preference(string $token): object
    {
        abort_unless(preg_match('/\A[a-zA-Z0-9]{64}\z/', $token) === 1, 404);
        /** @var PreferenceRow|null $preference */
        $preference = DB::table('contact_preference_tokens')->where('token_hash', hash('sha256', $token))->first();
        if ($preference === null) {
            throw new NotFoundHttpException;
        }

        return $preference;
    }
}
