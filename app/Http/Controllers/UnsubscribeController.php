<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class UnsubscribeController extends Controller
{
    public function show(string $token): View
    {
        $delivery = $this->delivery($token);

        return view('unsubscribe', ['token' => $token, 'alreadyUnsubscribed' => DB::table('suppression_entries')
            ->where('email_key', $delivery->email_key)->exists()]);
    }

    public function store(string $token): RedirectResponse
    {
        $delivery = $this->delivery($token);
        $time = now();

        DB::transaction(function () use ($delivery, $time): void {
            DB::table('newsletter_deliveries')->where('id', $delivery->delivery_id)
                ->whereNull('unsubscribed_at')->update(['unsubscribed_at' => $time, 'updated_at' => $time]);
            $inserted = DB::table('suppression_entries')->insertOrIgnore([
                'email_key' => $delivery->email_key,
                'reason' => 'unsubscribe',
                'actor_id' => null,
                'created_at' => $time,
            ]);
            DB::table('subscriptions')->where('email_key', $delivery->email_key)
                ->update(['status' => 'unsubscribed', 'updated_at' => $time]);
            if ($inserted === 1) {
                DB::table('contact_consents')->insert([
                    'list_id' => $delivery->list_id,
                    'contact_id' => $delivery->contact_id,
                    'actor_id' => null,
                    'email_key' => $delivery->email_key,
                    'status' => 'unsubscribed',
                    'source' => 'email_one_click',
                    'evidence' => 'Token de baja por campaña '.$delivery->newsletter_run_id,
                    'notice_version' => 'one-click-v1',
                    'created_at' => $time,
                ]);
            }
        });

        return to_route('unsubscribe.done');
    }

    public function done(): View
    {
        return view('unsubscribed');
    }

    private function delivery(string $token): \stdClass
    {
        abort_unless(preg_match('/\A[a-zA-Z0-9]{64}\z/', $token) === 1, 404);
        $delivery = DB::table('newsletter_deliveries')
            ->join('newsletter_runs', 'newsletter_runs.id', '=', 'newsletter_deliveries.newsletter_run_id')
            ->join('segment_versions', 'segment_versions.id', '=', 'newsletter_runs.segment_version_id')
            ->where('newsletter_deliveries.unsubscribe_token_hash', hash('sha256', $token))
            ->first([
                'newsletter_deliveries.contact_id', 'newsletter_deliveries.email_key',
                'newsletter_deliveries.id as delivery_id',
                'newsletter_runs.id as newsletter_run_id', 'segment_versions.list_id',
            ]);
        if ($delivery === null) {
            throw new NotFoundHttpException;
        }

        return $delivery;
    }
}
