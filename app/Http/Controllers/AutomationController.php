<?php

namespace App\Http\Controllers;

use App\Domain\Automations\AutomationDefinitionValidator;
use App\Domain\Automations\AutomationEngine;
use App\Jobs\ProcessAutomationExecution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AutomationController extends Controller
{
    public function index(Request $request): Response
    {
        $automations = DB::table('automations')->orderByDesc('updated_at')->get()->map(function (object $automation): object {
            $automation->trigger_config = json_decode($automation->trigger_config ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $automation->definition = json_decode($automation->definition, true, flags: JSON_THROW_ON_ERROR);
            $automation->version_count = DB::table('automation_versions')->where('automation_id', $automation->id)->count();
            $automation->versions = DB::table('automation_versions')->where('automation_id', $automation->id)
                ->orderByDesc('version')->get(['version', 'trigger_type', 'definition', 'published_at'])
                ->map(function (object $version): object {
                    $version->definition = json_decode($version->definition, true, flags: JSON_THROW_ON_ERROR);

                    return $version;
                });

            return $automation;
        });

        return Inertia::render('Automations', [
            'automations' => $automations,
            'canManageDrafts' => $request->user()?->allows('newsletter.edit') ?? false,
            'canPublish' => $request->user()?->allows('campaign.send') ?? false,
            'tags' => DB::table('tags')->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'testContacts' => DB::table('contacts')->join('subscriptions', 'subscriptions.contact_id', '=', 'contacts.id')
                ->where('contacts.archived', false)->where('contacts.email_key', 'like', '%.test')
                ->where('subscriptions.status', 'subscribed')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('suppression_entries')
                    ->whereColumn('suppression_entries.email_key', 'contacts.email_key'))
                ->distinct()->orderBy('contacts.email_key')->get(['contacts.id', 'contacts.email_key as email']),
            'executions' => DB::table('automation_executions')->join('automations', 'automations.id', '=', 'automation_executions.automation_id')
                ->orderByDesc('automation_executions.id')->limit(50)
                ->get(['automation_executions.id', 'automation_executions.automation_id', 'automations.name',
                    'automation_executions.status', 'automation_executions.current_step',
                    'automation_executions.next_run_at', 'automation_executions.created_at', 'automation_executions.last_error_code'])
                ->map(function (object $execution): object {
                    $execution->steps = DB::table('automation_step_executions')
                        ->where('automation_execution_id', $execution->id)->orderBy('step_index')
                        ->get(['step_index', 'step_type', 'status', 'scheduled_at', 'completed_at', 'result'])
                        ->map(function (object $step): object {
                            $step->result = $step->result === null ? null : json_decode($step->result, true, flags: JSON_THROW_ON_ERROR);

                            return $step;
                        });

                    return $execution;
                }),
        ]);
    }

    public function store(Request $request, AutomationDefinitionValidator $definitions): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $flow = $definitions->validate($request->all());
        $id = DB::table('automations')->insertGetId([
            'created_by' => $request->user()?->getAuthIdentifier(),
            'name' => $input['name'], 'trigger_type' => $flow['trigger_type'],
            'trigger_config' => json_encode($flow['trigger_config'], JSON_THROW_ON_ERROR),
            'definition' => json_encode($flow['definition'], JSON_THROW_ON_ERROR),
            'status' => 'draft', 'draft_dirty' => true, 'published_version' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($request, $id, 'automation.created');

        return to_route('automations.index');
    }

    public function update(Request $request, int $automation, AutomationDefinitionValidator $definitions): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $flow = $definitions->validate($request->all());
        $changed = DB::table('automations')->where('id', $automation)->whereNotIn('status', ['archived'])
            ->update([
                'name' => $input['name'], 'trigger_type' => $flow['trigger_type'],
                'trigger_config' => json_encode($flow['trigger_config'], JSON_THROW_ON_ERROR),
                'definition' => json_encode($flow['definition'], JSON_THROW_ON_ERROR),
                'draft_dirty' => true, 'updated_at' => now(),
            ]);
        abort_if($changed === 0 && ! DB::table('automations')->where('id', $automation)->exists(), 404);
        abort_if(DB::table('automations')->where('id', $automation)->value('status') === 'archived', 409);
        $this->audit($request, $automation, 'automation.draft_updated');

        return to_route('automations.index');
    }

    public function publish(Request $request, int $automation): RedirectResponse
    {
        DB::transaction(function () use ($request, $automation): void {
            $row = DB::table('automations')->where('id', $automation)->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_if($row->status === 'archived', 409);
            $version = (int) DB::table('automation_versions')->where('automation_id', $automation)->max('version') + 1;
            $versionId = DB::table('automation_versions')->insertGetId([
                'automation_id' => $automation, 'version' => $version,
                'trigger_type' => $row->trigger_type, 'trigger_config' => $row->trigger_config,
                'definition' => $row->definition, 'published_by' => $request->user()?->getAuthIdentifier(),
                'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('automations')->where('id', $automation)->update([
                'status' => 'published', 'published_version' => $version, 'draft_dirty' => false, 'updated_at' => now(),
            ]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(), 'action' => 'automation.published',
                'subject_type' => 'automation_version', 'subject_id' => $versionId, 'created_at' => now(),
            ]);
        });

        return to_route('automations.index');
    }

    public function pause(Request $request, int $automation): RedirectResponse
    {
        $this->setStatus($request, $automation, 'published', 'paused', 'automation.paused');
        DB::table('automation_executions')->where('automation_id', $automation)
            ->whereIn('status', ['queued', 'processing', 'waiting'])
            ->update(['status' => 'paused', 'updated_at' => now()]);

        return to_route('automations.index');
    }

    public function resume(Request $request, int $automation): RedirectResponse
    {
        abort_unless(DB::table('automations')->where('id', $automation)->whereNotNull('published_version')->exists(), 409);
        $this->setStatus($request, $automation, 'paused', 'published', 'automation.resumed');
        DB::table('automation_executions')->where('automation_id', $automation)->where('status', 'paused')
            ->where(fn ($query) => $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))
            ->update(['status' => 'queued', 'next_run_at' => DB::raw('COALESCE(next_run_at, CURRENT_TIMESTAMP)'), 'updated_at' => now()]);
        DB::table('automation_executions')->where('automation_id', $automation)->where('status', 'paused')
            ->where('next_run_at', '>', now())->update(['status' => 'waiting', 'updated_at' => now()]);

        return to_route('automations.index');
    }

    public function archive(Request $request, int $automation): RedirectResponse
    {
        $changed = DB::table('automations')->where('id', $automation)->update([
            'status' => 'archived', 'updated_at' => now(),
        ]);
        abort_if($changed === 0 && ! DB::table('automations')->where('id', $automation)->exists(), 404);
        DB::table('automation_executions')->where('automation_id', $automation)
            ->whereIn('status', ['queued', 'processing', 'waiting', 'paused'])
            ->update(['status' => 'cancelled', 'next_run_at' => null, 'completed_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $automation, 'automation.archived');

        return to_route('automations.index');
    }

    public function test(Request $request, int $automation, AutomationEngine $engine): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $contactId = (int) $request->validate(['contact_id' => ['required', 'integer', 'exists:contacts,id']])['contact_id'];
        $row = DB::table('automations')->where('id', $automation)->first(['status', 'trigger_type']);
        abort_if($row === null, 404);
        abort_unless($row->status === 'published' && $row->trigger_type === 'manual_test', 409);

        $executionIds = $engine->trigger('manual_test', $contactId, 'manual-test:'.Str::uuid());
        if ($executionIds === []) {
            throw ValidationException::withMessages(['contact_id' => 'El contacto de prueba requiere consentimiento vigente y dirección .test.']);
        }
        foreach ($executionIds as $executionId) {
            ProcessAutomationExecution::dispatch($executionId);
        }
        $this->audit($request, $automation, 'automation.test_started');

        return to_route('automations.index');
    }

    private function setStatus(Request $request, int $id, string $from, string $to, string $action): void
    {
        $changed = DB::table('automations')->where('id', $id)->where('status', $from)
            ->update(['status' => $to, 'updated_at' => now()]);
        abort_if($changed !== 1, 409);
        $this->audit($request, $id, $action);
    }

    private function audit(Request $request, int $id, string $action): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'subject_type' => 'automation', 'subject_id' => $id, 'action' => $action, 'created_at' => now(),
        ]);
    }
}
