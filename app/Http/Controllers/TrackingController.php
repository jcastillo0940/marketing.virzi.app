<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TrackingController extends Controller
{
    private const PIXEL = 'R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=';

    public function open(string $token): Response
    {
        $delivery = $this->delivery($token);
        DB::table('newsletter_tracking_events')->insertOrIgnore([
            'delivery_id' => $delivery->id,
            'type' => 'open',
            'first_seen_at' => now(),
        ]);

        return response(base64_decode(self::PIXEL, true), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function click(string $token): RedirectResponse
    {
        $delivery = $this->delivery($token);
        $content = json_decode($delivery->content, true, flags: JSON_THROW_ON_ERROR);
        $content = $delivery->variant_key === null
            ? $content
            : ($content['variants'][$delivery->variant_key] ?? $content);
        $destination = $content['link']['url'] ?? null;
        abort_unless(is_string($destination) && filter_var($destination, FILTER_VALIDATE_URL)
            && parse_url($destination, PHP_URL_SCHEME) === 'https', 404);

        DB::table('newsletter_tracking_events')->insertOrIgnore([
            'delivery_id' => $delivery->id,
            'type' => 'click',
            'first_seen_at' => now(),
        ]);

        return redirect()->away($destination);
    }

    private function delivery(string $token): \stdClass
    {
        abort_unless(preg_match('/\A[A-Za-z0-9]{64}\z/', $token) === 1, 404);
        $delivery = DB::table('newsletter_deliveries')
            ->join('newsletter_runs', 'newsletter_runs.id', '=', 'newsletter_deliveries.newsletter_run_id')
            ->where('newsletter_deliveries.tracking_token_hash', hash('sha256', $token))
            ->whereIn('newsletter_deliveries.status', ['accepted', 'delivered'])
            ->whereIn('newsletter_runs.status', ['queued', 'completed'])
            ->first([
                'newsletter_deliveries.id', 'newsletter_runs.content',
                'newsletter_deliveries.tracking_token_encrypted', 'newsletter_deliveries.variant_key',
            ]);
        if ($delivery === null || ! hash_equals(Crypt::decryptString($delivery->tracking_token_encrypted), $token)) {
            throw new NotFoundHttpException;
        }

        return $delivery;
    }
}
