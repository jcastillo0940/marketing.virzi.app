<?php

namespace App\Http\Controllers;

use App\Domain\Audience\SegmentRecipients;
use App\Domain\Campaigns\AbTestAssignment;
use App\Domain\Campaigns\NewsletterOutbox;
use App\Domain\Campaigns\NewsletterPreflight;
use App\Domain\Campaigns\NewsletterRecurrenceScheduler;
use App\Domain\Campaigns\PublishNewsletterOutbox;
use App\Domain\Campaigns\ResolveAbTests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NewsletterRunController extends Controller
{
    public function approve(
        Request $request,
        int $newsletter,
        SegmentRecipients $recipients,
        AbTestAssignment $abAssignment,
        NewsletterPreflight $preflight,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $newsletter, $recipients, $abAssignment, $preflight): void {
            $draft = DB::table('newsletters')->where('id', $newsletter)->lockForUpdate()->first();
            abort_if($draft === null, 404);

            $preflightResult = $preflight->evaluate($draft);
            $isLocal = app()->environment('local', 'testing');
            if (! ($isLocal ? $preflightResult['can_approve_simulation'] : $preflightResult['can_send_real'])) {
                throw ValidationException::withMessages(['campaign' => 'El preflight tiene bloqueos. Corrige los puntos indicados antes de aprobar.']);
            }

            if (DB::table('newsletter_runs')->where('newsletter_id', $newsletter)
                ->whereIn('status', ['approved', 'queued', 'paused', 'scheduled'])->exists()) {
                throw ValidationException::withMessages(['campaign' => 'El newsletter ya tiene una ejecución activa.']);
            }

            $version = DB::table('segment_versions')->where('id', $draft->segment_version_id)->first();
            if ($version === null) {
                throw ValidationException::withMessages(['campaign' => 'Guarda primero un segmento de destinatarios.']);
            }

            $audienceQuery = $recipients->forRules(
                (int) $version->list_id, $version->operator, json_decode($version->rules, true, flags: JSON_THROW_ON_ERROR)
            );
            $audienceQuery->where('contacts.email_key', $isLocal ? 'like' : 'not like', '%.test')->orderBy('contacts.id');
            if ($isLocal) {
                $audienceQuery->limit(101);
            }
            $audience = $audienceQuery->get(['contacts.id', 'contacts.email_key', 'contacts.gender']);

            if ($audience->isEmpty() || ($isLocal && $audience->count() > 100)) {
                throw ValidationException::withMessages(['campaign' => $isLocal
                    ? 'La simulación requiere entre 1 y 100 direcciones elegibles terminadas en .test.'
                    : 'No hay contactos elegibles para este envío.']);
            }

            $time = now();
            $abEnabled = (bool) $draft->ab_enabled;
            $variantA = [
                'subject' => $draft->subject,
                'preheader' => $draft->preheader,
                'heading' => $draft->heading,
                'body' => $draft->body,
                'content_blocks' => $draft->content_blocks === null ? null
                    : json_decode($draft->content_blocks, true, flags: JSON_THROW_ON_ERROR),
                'mjml_source' => $draft->mjml_source,
                'compiled_html' => $draft->compiled_html,
                'plain_text' => $draft->plain_text,
                'link' => $draft->link_url ? ['url' => $draft->link_url, 'label' => $draft->link_label] : null,
            ];
            $content = [
                ...$variantA,
                'track_opens' => (bool) $draft->track_opens,
                'track_clicks' => (bool) $draft->track_clicks,
            ];
            if ($abEnabled) {
                $variantB = json_decode($draft->ab_variant_b, true, flags: JSON_THROW_ON_ERROR);
                $content['variants'] = [
                    'A' => $variantA,
                    'B' => [
                        'subject' => $variantB['subject'],
                        'preheader' => $variantB['preheader'] ?? null,
                        'heading' => $variantB['heading'],
                        'body' => $variantB['body'],
                        'content_blocks' => null,
                        'link' => filled($variantB['link_url'] ?? null)
                            ? ['url' => $variantB['link_url'], 'label' => $variantB['link_label']]
                            : null,
                    ],
                ];
                $content['ab_test'] = [
                    'metric' => $draft->ab_metric,
                    'test_percent' => (int) $draft->ab_test_percent,
                    'duration_minutes' => (int) $draft->ab_duration_minutes,
                ];
            }
            $run = DB::table('newsletter_runs')->insertGetId([
                'newsletter_id' => $newsletter,
                'segment_version_id' => $version->id,
                'approved_by' => $request->user()?->getAuthIdentifier(),
                'status' => 'approved',
                'content' => json_encode($content, JSON_THROW_ON_ERROR),
                'experiment_status' => null,
                'ab_metric' => $abEnabled ? $draft->ab_metric : null,
                'created_at' => $time,
                'updated_at' => $time,
            ]);

            $assignments = $abEnabled
                ? $abAssignment->assign((int) $run, array_values($audience->map(fn ($contact): int => (int) $contact->id)->all()), (int) $draft->ab_test_percent)
                : [];

            $trackingEnabled = (bool) $draft->track_opens || (bool) $draft->track_clicks;
            $branches = DB::table('contact_branches')
                ->join('branches', 'branches.id', '=', 'contact_branches.branch_id')
                ->whereIn('contact_branches.contact_id', $audience->pluck('id'))
                ->orderBy('branches.id')
                ->get([
                    'contact_branches.contact_id', 'branches.id as branch_id',
                    'branches.code as branch_code', 'branches.name as branch_name',
                ])->groupBy('contact_id');

            foreach ($audience as $contact) {
                $token = Str::random(64);
                $trackingToken = $trackingEnabled ? Str::random(64) : null;

                $delivery = [
                    'newsletter_run_id' => $run,
                    'contact_id' => $contact->id,
                    'email_key' => $contact->getAttribute('email_key'),
                    'gender_snapshot' => $contact->gender,
                    'status' => $abEnabled && $assignments[$contact->id] === null ? 'held' : 'pending',
                    'variant_key' => $abEnabled ? $assignments[$contact->id] : null,
                    'unsubscribe_token_hash' => hash('sha256', $token),
                    'unsubscribe_token_encrypted' => Crypt::encryptString($token),
                    'tracking_token_hash' => $trackingToken === null ? null : hash('sha256', $trackingToken),
                    'tracking_token_encrypted' => $trackingToken === null ? null : Crypt::encryptString($trackingToken),
                    'created_at' => $time,
                    'updated_at' => $time,
                ];
                $deliveryId = DB::table('newsletter_deliveries')->insertGetId($delivery);

                $branchRows = $branches->get($contact->id, collect());
                if ($branchRows->isEmpty()) {
                    DB::table('newsletter_delivery_branches')->insert([
                        'delivery_id' => $deliveryId,
                        'branch_id' => null,
                        'branch_code' => null,
                        'branch_name' => 'Sin sucursal',
                    ]);

                    continue;
                }

                $snapshotRows = [];
                foreach ($branchRows as $branch) {
                    $snapshotRows[] = [
                        'delivery_id' => $deliveryId,
                        'branch_id' => $branch->branch_id,
                        'branch_code' => $branch->branch_code,
                        'branch_name' => $branch->branch_name,
                    ];
                }
                DB::table('newsletter_delivery_branches')->insert($snapshotRows);
            }
        });

        return to_route('newsletters.show', $newsletter);
    }

    public function send(
        Request $request,
        int $run,
        NewsletterOutbox $outbox,
        PublishNewsletterOutbox $publisher,
        NewsletterPreflight $preflight,
    ): RedirectResponse
    {
        $runRow = DB::table('newsletter_runs')->where('id', $run)->first(['newsletter_id']);
        abort_if($runRow === null, 404);
        if (! app()->environment('local', 'testing')) {
            $draft = DB::table('newsletters')->where('id', $runRow->newsletter_id)->first();
            abort_if($draft === null, 404);
            if (! $preflight->evaluate($draft)['can_send_real']) {
                throw ValidationException::withMessages(['campaign' => 'Activa un proveedor SMTP válido y resuelve los bloqueos del preflight antes de enviar.']);
            }
        }

        $newsletterId = DB::transaction(function () use ($request, $run, $outbox): int {
            $campaign = DB::table('newsletter_runs')->where('id', $run)->lockForUpdate()->first();
            abort_if($campaign === null, 404);
            if ($campaign->status === 'approved') {
                $content = json_decode($campaign->content, true, flags: JSON_THROW_ON_ERROR);
                $hasExperiment = isset($content['ab_test']);
                $update = ['status' => 'queued', 'queued_by' => $request->user()?->getAuthIdentifier(), 'updated_at' => now()];
                if ($hasExperiment && $campaign->ab_test_started_at === null) {
                    $update += [
                        'experiment_status' => 'testing', 'ab_test_started_at' => now('UTC'),
                        'ab_test_ends_at' => now('UTC')->addMinutes((int) $content['ab_test']['duration_minutes']),
                    ];
                }
                DB::table('newsletter_runs')->where('id', $run)->update($update);
                $outbox->enqueueRun($run);
            } elseif ($campaign->status !== 'queued') {
                throw ValidationException::withMessages(['campaign' => 'Solo una ejecución aprobada o en cola se puede enviar.']);
            } else {
                $outbox->enqueueRun($run);
            }

            return (int) $campaign->newsletter_id;
        });

        $publisher->publishRun($run);

        return to_route('newsletters.show', $newsletterId);
    }

    public function chooseWinner(Request $request, int $run, ResolveAbTests $resolver, PublishNewsletterOutbox $publisher): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $input = $request->validate(['winner' => ['required', 'in:A,B']]);
        $newsletterId = (int) DB::table('newsletter_runs')->where('id', $run)->value('newsletter_id');
        abort_if($newsletterId === 0, 404);
        $resolver->chooseManual($run, $input['winner'], $request->user()?->getAuthIdentifier());
        $publisher->dispatchDue();

        return to_route('newsletters.show', $newsletterId);
    }

    public function recur(Request $request, int $run, NewsletterRecurrenceScheduler $recurrences): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $input = $request->validate([
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'timezone' => ['required', 'timezone'],
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $runRow = DB::table('newsletter_runs')->where('id', $run)->first(['newsletter_id']);
        abort_if($runRow === null, 404);
        $recurrences->create($run, (int) $request->user()->getAuthIdentifier(), $input);
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(), 'newsletter_run_id' => $run,
            'action' => 'campaign.recurrence_created', 'created_at' => now(),
        ]);

        return to_route('newsletters.show', (int) $runRow->newsletter_id);
    }

    public function pauseRecurrence(Request $request, int $recurrence, NewsletterRecurrenceScheduler $recurrences): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $row = DB::table('newsletter_recurrences')->where('id', $recurrence)->first();
        abort_if($row === null, 404);
        $recurrences->pause($recurrence);
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(), 'newsletter_run_id' => $row->source_run_id,
            'action' => 'campaign.recurrence_paused', 'created_at' => now(),
        ]);
        $newsletterId = (int) DB::table('newsletter_runs')->where('id', $row->source_run_id)->value('newsletter_id');

        return to_route('newsletters.show', $newsletterId);
    }

    public function resumeRecurrence(Request $request, int $recurrence, NewsletterRecurrenceScheduler $recurrences): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $row = DB::table('newsletter_recurrences')->where('id', $recurrence)->first();
        abort_if($row === null, 404);
        $recurrences->resume($recurrence);
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(), 'newsletter_run_id' => $row->source_run_id,
            'action' => 'campaign.recurrence_resumed', 'created_at' => now(),
        ]);
        $newsletterId = (int) DB::table('newsletter_runs')->where('id', $row->source_run_id)->value('newsletter_id');

        return to_route('newsletters.show', $newsletterId);
    }

    public function schedule(Request $request, int $newsletter, NewsletterPreflight $preflight): RedirectResponse|JsonResponse
    {
        if (! app()->environment('local', 'testing')) {
            $draft = DB::table('newsletters')->where('id', $newsletter)->first();
            abort_if($draft === null, 404);
            if (! $preflight->evaluate($draft)['can_send_real']) {
                throw ValidationException::withMessages(['campaign' => 'Activa un proveedor SMTP válido y resuelve los bloqueos del preflight antes de programar.']);
            }
        }

        $input = $request->validate([
            'scheduled_for' => ['required', 'date_format:Y-m-d\\TH:i'],
        ]);
        $timezone = (string) config('app.business_timezone', 'America/Panama');
        $scheduledAtUtc = Carbon::parse($input['scheduled_for'], $timezone)->utc();
        if (! $scheduledAtUtc->isAfter(now('UTC'))) {
            throw ValidationException::withMessages(['scheduled_for' => 'Elige una hora futura en America/Panama.']);
        }

        $runId = DB::transaction(function () use ($request, $newsletter, $scheduledAtUtc, $timezone): int {
            $run = DB::table('newsletter_runs')->where('newsletter_id', $newsletter)
                ->where('status', 'approved')->orderByDesc('id')->lockForUpdate()->first();
            if ($run === null) {
                throw ValidationException::withMessages(['campaign' => 'Aprueba una ejecución antes de programarla.']);
            }

            DB::table('newsletter_runs')->where('id', $run->id)->update([
                'status' => 'scheduled',
                'scheduled_at_utc' => $scheduledAtUtc,
                'scheduled_timezone' => $timezone,
                'updated_at' => now(),
            ]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'newsletter_run_id' => $run->id,
                'action' => 'campaign.scheduled',
                'created_at' => now(),
            ]);

            return (int) $run->id;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $runId,
                'status' => 'scheduled',
                'scheduled_at_utc' => $scheduledAtUtc->toIso8601String(),
                'scheduled_timezone' => $timezone,
            ], 202);
        }

        return to_route('newsletters.show', $newsletter);
    }

    public function pause(Request $request, int $run): RedirectResponse
    {
        $newsletterId = DB::transaction(function () use ($request, $run): int {
            $campaign = DB::table('newsletter_runs')->where('id', $run)->lockForUpdate()->first();
            abort_if($campaign === null, 404);
            if (! in_array($campaign->status, ['queued', 'scheduled'], true)) {
                throw ValidationException::withMessages(['campaign' => 'Solo se puede pausar una ejecución programada o en cola.']);
            }
            DB::table('newsletter_runs')->where('id', $run)->update(['status' => 'paused', 'updated_at' => now()]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'newsletter_run_id' => $run,
                'action' => 'campaign.paused',
                'created_at' => now(),
            ]);

            return (int) $campaign->newsletter_id;
        });

        return to_route('newsletters.show', $newsletterId);
    }

    public function resume(Request $request, int $run, NewsletterOutbox $outbox, PublishNewsletterOutbox $publisher): RedirectResponse
    {
        $resumeAsQueued = false;
        $newsletterId = DB::transaction(function () use ($request, $run, &$resumeAsQueued, $outbox): int {
            $campaign = DB::table('newsletter_runs')->where('id', $run)->lockForUpdate()->first();
            abort_if($campaign === null, 404);
            if ($campaign->status !== 'paused') {
                throw ValidationException::withMessages(['campaign' => 'Solo se puede reanudar una ejecución pausada.']);
            }
            $scheduledInFuture = $campaign->scheduled_at_utc !== null
                && Carbon::parse($campaign->scheduled_at_utc, 'UTC')->isAfter(now('UTC'));
            $status = $scheduledInFuture ? 'scheduled' : 'queued';
            $resumeAsQueued = $status === 'queued';
            DB::table('newsletter_runs')->where('id', $run)->update(['status' => $status, 'updated_at' => now()]);
            if ($resumeAsQueued) {
                $outbox->rearmRun($run);
            }
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'newsletter_run_id' => $run,
                'action' => 'campaign.resumed',
                'created_at' => now(),
            ]);

            return (int) $campaign->newsletter_id;
        });
        if ($resumeAsQueued) {
            $publisher->publishRun($run);
        }

        return to_route('newsletters.show', $newsletterId);
    }

    public function cancel(Request $request, int $run): RedirectResponse
    {
        $newsletterId = DB::transaction(function () use ($request, $run): int {
            $campaign = DB::table('newsletter_runs')->where('id', $run)->lockForUpdate()->first();
            abort_if($campaign === null, 404);
            if (! in_array($campaign->status, ['approved', 'queued', 'paused', 'scheduled'], true)) {
                throw ValidationException::withMessages(['campaign' => 'Esta ejecución ya no se puede cancelar.']);
            }

            DB::table('newsletter_runs')->where('id', $run)
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('newsletter_deliveries')->where('newsletter_run_id', $run)->whereIn('status', ['pending', 'held'])
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('newsletter_outbox')->where('event_key', NewsletterOutbox::eventKey($run))
                ->whereIn('status', ['pending', 'publishing'])->update([
                    'status' => 'cancelled', 'locked_at' => null, 'updated_at' => now(),
                ]);
            DB::table('newsletter_outbox')->where('event_type', 'newsletter.delivery.dispatch')
                ->whereIn('aggregate_id', DB::table('newsletter_deliveries')->select('id')
                    ->where('newsletter_run_id', $run)->where('status', 'cancelled'))
                ->whereIn('status', ['pending', 'publishing'])->update([
                    'status' => 'cancelled', 'locked_at' => null, 'updated_at' => now(),
                ]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'newsletter_run_id' => $run,
                'action' => 'campaign.cancelled',
                'created_at' => now(),
            ]);

            return (int) $campaign->newsletter_id;
        });

        return to_route('newsletters.show', $newsletterId);
    }
}
