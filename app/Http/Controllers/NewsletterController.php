<?php

namespace App\Http\Controllers;

use App\Domain\Audience\SegmentRecipients;
use App\Domain\Campaigns\MjmlCompiler;
use App\Domain\Campaigns\NewsletterPreflight;
use App\Mail\NewsletterPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class NewsletterController extends Controller
{
    public function index(): Response
    {
        $timezone = (string) config('app.business_timezone', 'America/Panama');

        return Inertia::render('Newsletters', [
            'drafts' => DB::table('newsletters')->orderByDesc('id')->paginate(20, ['id', 'name', 'subject']),
            'templates' => $this->templates(),
            'media' => $this->media(),
            'draft' => null,
            'segments' => $this->segments(),
            'eligible' => null,
            'canTest' => false,
            'canEdit' => Gate::allows('newsletter.edit'),
            'canApprove' => false,
            'canSend' => false,
            'canUseRecurrence' => false,
            'run' => null,
            'preflight' => null,
            'businessTimezone' => $timezone,
            'scheduleMinLocal' => Carbon::now($timezone)->format('Y-m-d\\TH:i'),
            'scheduleDefaultLocal' => Carbon::now($timezone)->addHour()->format('Y-m-d\\TH:i'),
        ]);
    }

    public function show(int $newsletter, SegmentRecipients $recipients, NewsletterPreflight $preflightService): Response
    {
        $draft = $this->find($newsletter);
        if (is_string($draft->content_blocks)) {
            $draft->content_blocks = json_decode($draft->content_blocks, true, flags: JSON_THROW_ON_ERROR);
        }
        if (is_string($draft->ab_variant_b)) {
            $draft->ab_variant_b = json_decode($draft->ab_variant_b, true, flags: JSON_THROW_ON_ERROR);
        }
        $draft->ab_enabled = (bool) $draft->ab_enabled;
        $timezone = (string) config('app.business_timezone', 'America/Panama');
        $preflight = $preflightService->evaluate($draft);
        $canApproveCampaign = ($preflight['can_approve_simulation'] || $preflight['can_send_real'])
            && Gate::allows('campaign.approve');
        $canSendCampaign = (app()->environment('local', 'testing') || $preflight['can_send_real'])
            && Gate::allows('campaign.send');
        $version = $draft->segment_version_id === null ? null
            : DB::table('segment_versions')->where('id', $draft->segment_version_id)->first();

        $run = DB::table('newsletter_runs')->where('newsletter_id', $newsletter)
            ->orderByDesc('id')->first(['id', 'status', 'scheduled_at_utc', 'scheduled_timezone', 'experiment_status', 'ab_metric', 'ab_test_started_at', 'ab_test_ends_at', 'ab_winner_variant', 'recurrence_id', 'recurrence_error']);
        if ($run !== null) {
            $run->scheduled_at_local = $run->scheduled_at_utc === null ? null
                : Carbon::parse($run->scheduled_at_utc, 'UTC')->setTimezone($run->scheduled_timezone ?? $timezone)->format('Y-m-d H:i');
            $run->totals = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $run->deferred = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
                ->where('status', 'pending')->where('deferred_until', '>', now())->count();
            $run->deferred_reasons = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
                ->where('status', 'pending')->where('deferred_until', '>', now())
                ->selectRaw('deferred_reason, count(*) as total')->groupBy('deferred_reason')
                ->pluck('total', 'deferred_reason');
            $nextDeferredAt = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
                ->where('status', 'pending')->where('deferred_until', '>', now())->min('deferred_until');
            $run->next_deferred_at_local = $nextDeferredAt === null ? null
                : Carbon::parse($nextDeferredAt, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i');
            $run->tracking = DB::table('newsletter_tracking_events')
                ->join('newsletter_deliveries', 'newsletter_deliveries.id', '=', 'newsletter_tracking_events.delivery_id')
                ->where('newsletter_deliveries.newsletter_run_id', $run->id)
                ->selectRaw('type, count(*) as total')
                ->groupBy('type')->pluck('total', 'type');
            $run->ab_test_ends_at_local = $run->ab_test_ends_at === null ? null
                : Carbon::parse($run->ab_test_ends_at, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i');
            $run->ab_variants = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
                ->whereIn('variant_key', ['A', 'B'])->selectRaw('variant_key, count(*) as assigned')
                ->selectRaw("sum(case when status in ('accepted','unknown') then 1 else 0 end) as accepted")
                ->selectRaw("sum(case when exists (select 1 from newsletter_tracking_events where newsletter_tracking_events.delivery_id = newsletter_deliveries.id and type = 'click') then 1 else 0 end) as clicks")
                ->groupBy('variant_key')->get()->keyBy('variant_key')->map(fn ($row): array => [
                    'assigned' => (int) $row->assigned, 'accepted' => (int) $row->accepted,
                    'clicks' => (int) $row->clicks,
                    'rate' => (int) $row->accepted > 0 ? round((int) $row->clicks / (int) $row->accepted * 100, 1) : null,
                ]);
            $run->ab_held = DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)->where('status', 'held')->count();
            $recurrenceId = $run->recurrence_id ?? null;
            $run->recurrence = DB::table('newsletter_recurrences')
                ->when($recurrenceId !== null, fn ($query) => $query->where('id', $recurrenceId),
                    fn ($query) => $query->where('source_run_id', $run->id))
                ->orderByDesc('id')->first(['id', 'frequency', 'timezone', 'local_time', 'next_run_at_utc', 'ends_at_utc', 'paused_at', 'finished_at']);
            if ($run->recurrence !== null) {
                $run->recurrence->next_run_at_local = Carbon::parse($run->recurrence->next_run_at_utc, 'UTC')
                    ->setTimezone($run->recurrence->timezone)->format('Y-m-d H:i');
                $run->recurrence->ends_at_local = $run->recurrence->ends_at_utc === null ? null
                    : Carbon::parse($run->recurrence->ends_at_utc, 'UTC')->setTimezone($run->recurrence->timezone)->format('Y-m-d');
            }
        }

        return Inertia::render('Newsletters', [
            'drafts' => null,
            'draft' => $draft,
            'templates' => $this->templates(),
            'media' => $this->media(),
            'segments' => $this->segments(),
            'eligible' => $version === null ? null : $recipients->forRules(
                (int) $version->list_id, $version->operator, json_decode($version->rules, true, flags: JSON_THROW_ON_ERROR)
            )->count(),
            'canTest' => app()->environment('local', 'testing') && Gate::allows('newsletter.edit'),
            'canEdit' => Gate::allows('newsletter.edit'),
            'canApprove' => $canApproveCampaign,
            'canSend' => $canSendCampaign,
            'canUseRecurrence' => app()->environment('local', 'testing') && Gate::allows('campaign.approve'),
            'run' => $run,
            'preflight' => $preflight,
            'businessTimezone' => $timezone,
            'scheduleMinLocal' => Carbon::now($timezone)->format('Y-m-d\\TH:i'),
            'scheduleDefaultLocal' => Carbon::now($timezone)->addHour()->format('Y-m-d\\TH:i'),
        ]);
    }

    public function preflight(int $newsletter, NewsletterPreflight $preflight): JsonResponse
    {
        return response()->json($preflight->evaluate($this->find($newsletter)));
    }

    public function store(Request $request, MjmlCompiler $mjml): RedirectResponse
    {
        $id = DB::table('newsletters')->insertGetId([
            ...$this->fields($request, $mjml),
            'author_id' => $request->user()?->getAuthIdentifier(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return to_route('newsletters.show', $id);
    }

    public function update(Request $request, int $newsletter, MjmlCompiler $mjml): RedirectResponse
    {
        $this->find($newsletter);
        DB::table('newsletters')->where('id', $newsletter)
            ->update([...$this->fields($request, $mjml), 'updated_at' => now()]);

        return to_route('newsletters.show', $newsletter);
    }

    public function test(Request $request, int $newsletter): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $draft = $this->find($newsletter);
        $input = $request->validate(['email' => ['required', 'string', 'email', 'max:254', 'regex:/\.test\z/i']]);
        $contentBlocks = is_string($draft->content_blocks)
            ? json_decode($draft->content_blocks, true, flags: JSON_THROW_ON_ERROR)
            : null;

        Mail::to($input['email'])->queue(new NewsletterPreview(
            $draft->subject,
            $draft->heading,
            $draft->body,
            $draft->link_url ? ['url' => $draft->link_url, 'label' => $draft->link_label] : null,
            preheader: $draft->preheader,
            contentBlocks: $contentBlocks,
            compiledHtml: $draft->compiled_html ?? null,
            plainText: $draft->plain_text ?? null,
            test: true,
        ));

        return to_route('newsletters.show', $newsletter);
    }

    /** @return array<string, mixed> */
    private function fields(Request $request, MjmlCompiler $mjml): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'preheader' => ['nullable', 'string', 'max:180', 'not_regex:/[\x00-\x1f\x7f]/'],
            'heading' => ['required_without:mjml_source', 'nullable', 'string', 'max:160'],
            'body' => ['required_without:mjml_source', 'nullable', 'string', 'max:12000'],
            'mjml_source' => ['nullable', 'string', 'max:150000'],
            'link_url' => ['nullable', 'required_with:link_label', 'string', 'url:https', 'max:2048'],
            'link_label' => ['nullable', 'required_with:link_url', 'string', 'max:80'],
            'segment_version_id' => ['nullable', 'integer', 'exists:segment_versions,id'],
            'track_opens' => ['sometimes', 'boolean'],
            'track_clicks' => ['sometimes', 'boolean'],
            'content_blocks' => ['nullable', 'array', 'max:30'],
            'content_blocks.*' => ['required', 'array:type,text,src,alt,height'],
            'content_blocks.*.type' => ['required', 'string', Rule::in(['heading', 'paragraph', 'image', 'divider', 'spacer'])],
            'content_blocks.*.text' => ['required_if:content_blocks.*.type,heading,paragraph', 'nullable', 'string', 'max:3000'],
            'content_blocks.*.src' => ['required_if:content_blocks.*.type,image', 'nullable', 'url:https', 'max:2048'],
            'content_blocks.*.alt' => ['required_if:content_blocks.*.type,image', 'nullable', 'string', 'max:250'],
            'content_blocks.*.height' => ['required_if:content_blocks.*.type,spacer', 'nullable', 'integer', 'min:8', 'max:64'],
            'ab_enabled' => ['sometimes', 'boolean'],
            'ab_test_percent' => ['exclude_unless:ab_enabled,true', 'required', 'integer', 'between:10,50'],
            'ab_duration_minutes' => ['exclude_unless:ab_enabled,true', 'required', 'integer', 'between:15,1440'],
            'ab_metric' => ['exclude_unless:ab_enabled,true', 'required', Rule::in(['manual', 'click_rate'])],
            'ab_variant_b' => ['required_if:ab_enabled,true', 'array:subject,preheader,heading,body,link_url,link_label'],
            'ab_variant_b.subject' => ['required_if:ab_enabled,true', 'nullable', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'ab_variant_b.preheader' => ['nullable', 'string', 'max:180', 'not_regex:/[\x00-\x1f\x7f]/'],
            'ab_variant_b.heading' => ['required_if:ab_enabled,true', 'nullable', 'string', 'max:160'],
            'ab_variant_b.body' => ['required_if:ab_enabled,true', 'nullable', 'string', 'max:12000'],
            'ab_variant_b.link_url' => ['nullable', 'required_with:ab_variant_b.link_label', 'string', 'url:https', 'max:2048'],
            'ab_variant_b.link_label' => ['nullable', 'required_with:ab_variant_b.link_url', 'string', 'max:80'],
        ]);

        if (($values['ab_enabled'] ?? false) && ($values['ab_metric'] ?? null) === 'click_rate'
            && ! ($values['track_clicks'] ?? false)) {
            throw ValidationException::withMessages([
                'ab_metric' => 'Activa la medición de clics para elegir automáticamente por tasa de clics únicos.',
            ]);
        }

        if (filled($values['mjml_source'] ?? null)) {
            if ($values['ab_enabled'] ?? false) {
                throw ValidationException::withMessages([
                    'ab_enabled' => 'Desactiva la prueba A/B o usa el editor de bloques antes de guardar el diseño MJML.',
                ]);
            }

            $compiled = $mjml->compile($values['mjml_source']);
            $values['compiled_html'] = $compiled['html'];
            $values['plain_text'] = $compiled['text'];
            $values['content_blocks'] = null;
            $values['heading'] = '';
            $values['body'] = '';
        } else {
            if (array_key_exists('mjml_source', $values)) {
                $values['mjml_source'] = null;
                $values['compiled_html'] = null;
                $values['plain_text'] = null;
            }

            $values['heading'] ??= '';
            $values['body'] ??= '';
        }

        if (array_key_exists('content_blocks', $values)) {
            $values['content_blocks'] = $values['content_blocks'] === null ? null
                : json_encode($values['content_blocks'], JSON_THROW_ON_ERROR);
        }
        if (array_key_exists('ab_variant_b', $values)) {
            $values['ab_variant_b'] = json_encode($values['ab_variant_b'], JSON_THROW_ON_ERROR);
        }

        return $values;
    }

    /** @return Collection<int, stdClass> */
    private function segments()
    {
        return DB::table('segment_versions')->join('segments', 'segments.id', '=', 'segment_versions.segment_id')
            ->orderBy('segments.name')->orderByDesc('segment_versions.version')
            ->get(['segment_versions.id', 'segments.name', 'segment_versions.version']);
    }

    /** @return Collection<int, stdClass> */
    private function templates(): Collection
    {
        return DB::table('newsletter_templates')->orderBy('name')
            ->get(['id', 'name', 'subject', 'preheader', 'heading', 'body', 'link_url', 'link_label', 'content_blocks', 'mjml_source', 'compiled_html', 'plain_text'])
            ->map(function (stdClass $template): stdClass {
                if (is_string($template->content_blocks)) {
                    $template->content_blocks = json_decode($template->content_blocks, true, flags: JSON_THROW_ON_ERROR);
                }

                return $template;
            });
    }

    /** @return Collection<int, array{id: string, mime_type: string, byte_size: int, url: string}> */
    private function media(): Collection
    {
        return DB::table('newsletter_media')->orderByDesc('created_at')->limit(100)
            ->get(['id', 'mime_type', 'byte_size'])
            ->map(fn (stdClass $asset): array => [
                'id' => (string) $asset->id,
                'mime_type' => (string) $asset->mime_type,
                'byte_size' => (int) $asset->byte_size,
                'url' => route('newsletter-media.show', (string) $asset->id),
            ]);
    }

    private function find(int $id): stdClass
    {
        $draft = DB::table('newsletters')->where('id', $id)->first();
        abort_if($draft === null, 404);

        return $draft;
    }
}
