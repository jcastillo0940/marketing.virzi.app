<?php

namespace App\Domain\Automations;

use Illuminate\Support\Facades\DB;

class AutomationEngine
{
    /**
     * @param  array<string, mixed>  $context
     * @return list<int>
     */
    public function trigger(string $event, int $contactId, string $sourceKey, array $context = []): array
    {
        if (mb_strlen($sourceKey) > 180 || ! preg_match('/\A[a-zA-Z0-9:_-]+\z/', $sourceKey)) {
            return [];
        }

        $contact = DB::table('contacts')->where('id', $contactId)->where('archived', false)->first(['email_key']);
        if ($contact === null || (app()->environment('local', 'testing') && ! str_ends_with($contact->email_key, '.test'))
            || DB::table('suppression_entries')->where('email_key', $contact->email_key)->exists()
            || ! DB::table('subscriptions')->where('contact_id', $contactId)->where('status', 'subscribed')->exists()) {
            return [];
        }

        $created = [];
        foreach (DB::table('automations')->where('status', 'published')->where('trigger_type', $event)
            ->orderBy('id')->get() as $automation) {
            $config = json_decode($automation->trigger_config ?: '{}', true, flags: JSON_THROW_ON_ERROR);
            if ($event === 'tag_added' && (int) ($config['tag_id'] ?? 0) !== (int) ($context['tag_id'] ?? 0)) {
                continue;
            }

            $version = DB::table('automation_versions')->where('automation_id', $automation->id)
                ->where('version', $automation->published_version)->first();
            if ($version === null) {
                continue;
            }

            $inserted = DB::table('automation_executions')->insertOrIgnore([
                'automation_id' => $automation->id, 'automation_version_id' => $version->id,
                'contact_id' => $contactId, 'source_key' => $sourceKey, 'status' => 'queued',
                'current_step' => 0, 'next_run_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted === 1) {
                $created[] = (int) DB::table('automation_executions')->where([
                    'automation_id' => $automation->id,
                    'automation_version_id' => $version->id,
                    'source_key' => $sourceKey,
                ])->value('id');
            }
        }

        return $created;
    }

    public function process(int $executionId): void
    {
        DB::transaction(function () use ($executionId): void {
            $execution = DB::table('automation_executions')->where('id', $executionId)->lockForUpdate()->first();
            if ($execution === null || ! in_array($execution->status, ['queued', 'processing', 'waiting'], true)) {
                return;
            }
            if ($execution->status === 'waiting' && $execution->next_run_at !== null
                && now()->lt($execution->next_run_at)) {
                return;
            }

            $automation = DB::table('automations')->where('id', $execution->automation_id)->lockForUpdate()->first();
            if ($automation === null || $automation->status === 'archived') {
                $this->finish((int) $execution->id, $execution->started_at, 'skipped', 'automation_archived');

                return;
            }
            if ($automation->status === 'paused') {
                DB::table('automation_executions')->where('id', $executionId)
                    ->update(['status' => 'paused', 'updated_at' => now()]);

                return;
            }

            $contact = DB::table('contacts')->where('id', $execution->contact_id)->lockForUpdate()->first();
            if ($contact === null || $contact->archived || DB::table('suppression_entries')->where('email_key', $contact->email_key)->exists()
                || ! DB::table('subscriptions')->where('contact_id', $execution->contact_id)->where('status', 'subscribed')->exists()) {
                $this->finish((int) $execution->id, $execution->started_at, 'skipped', 'contact_not_eligible');

                return;
            }

            $version = DB::table('automation_versions')->where('id', $execution->automation_version_id)->first();
            if ($version === null) {
                $this->finish((int) $execution->id, $execution->started_at, 'failed', 'version_missing');

                return;
            }
            $steps = json_decode($version->definition, true, flags: JSON_THROW_ON_ERROR);
            $index = (int) $execution->current_step;
            $step = $steps[$index] ?? null;

            if (isset($step['type']) && $step['type'] === 'wait') {
                $prior = DB::table('automation_step_executions')->where([
                    'automation_execution_id' => $executionId, 'step_index' => $index,
                ])->lockForUpdate()->first();
                if ($prior === null) {
                    $due = now()->addMinutes((int) $step['minutes']);
                    DB::table('automation_step_executions')->insert([
                        'automation_execution_id' => $executionId, 'step_index' => $index,
                        'step_type' => 'wait', 'status' => 'waiting', 'scheduled_at' => $due,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('automation_executions')->where('id', $executionId)->update([
                        'status' => 'waiting', 'next_run_at' => $due, 'updated_at' => now(),
                    ]);

                    return;
                }
                if ($prior->status === 'waiting' && $prior->scheduled_at !== null
                    && now()->lt($prior->scheduled_at)) {
                    DB::table('automation_executions')->where('id', $executionId)->update([
                        'status' => 'waiting', 'next_run_at' => $prior->scheduled_at, 'updated_at' => now(),
                    ]);

                    return;
                }
                if ($prior->status === 'waiting') {
                    DB::table('automation_step_executions')->where('id', $prior->id)
                        ->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
                    $this->advanceTo($executionId, $index + 1);

                    return;
                }
            }

            if (! is_array($step)) {
                $this->finish((int) $execution->id, $execution->started_at, 'completed');

                return;
            }

            if ($step['type'] === 'end') {
                $this->recordStep($executionId, $index, 'end', ['status' => 'completed']);
                $this->finish((int) $execution->id, $execution->started_at, 'completed');

                return;
            }

            if ($step['type'] === 'condition') {
                $actual = $contact->{$step['field']} ?? null;
                $matches = $actual !== null && (string) $actual === (string) $step['value'];
                if ($step['operator'] === 'not_equals') {
                    $matches = ! $matches;
                }
                $branch = $matches ? 'yes' : 'no';
                $this->recordStep($executionId, $index, 'condition', ['branch' => $branch]);
                $this->advanceTo($executionId, (int) $step[$branch]);

                return;
            }

            if ($step['type'] === 'add_tag') {
                $tag = DB::table('tags')->where('id', (int) $step['tag_id'])->whereNull('archived_at')->first(['id']);
                if ($tag === null) {
                    $this->recordStep($executionId, $index, 'add_tag', ['status' => 'skipped', 'reason' => 'tag_archived']);
                    $this->advanceTo($executionId, $index + 1);

                    return;
                }
                $added = DB::table('contact_tags')->insertOrIgnore([
                    'contact_id' => $contact->id, 'tag_id' => $tag->id,
                ]);
                $this->recordStep($executionId, $index, 'add_tag', ['status' => $added === 1 ? 'completed' : 'already_present']);
                $this->advanceTo($executionId, $index + 1);
                if ($added === 1) {
                    $this->trigger('tag_added', (int) $contact->id, 'automation-step:'.$executionId.':'.$index.':'.$tag->id, ['tag_id' => (int) $tag->id]);
                }
            }
        });
    }

    private function advanceTo(int $executionId, int $step): void
    {
        DB::table('automation_executions')->where('id', $executionId)->update([
            'current_step' => $step, 'status' => 'queued', 'next_run_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $result */
    private function recordStep(int $executionId, int $index, string $type, array $result): void
    {
        DB::table('automation_step_executions')->insertOrIgnore([
            'automation_execution_id' => $executionId, 'step_index' => $index,
            'step_type' => $type, 'status' => 'completed', 'completed_at' => now(),
            'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function finish(int $executionId, mixed $startedAt, string $status, ?string $error = null): void
    {
        DB::table('automation_executions')->where('id', $executionId)->update([
            'status' => $status, 'last_error_code' => $error, 'next_run_at' => null,
            'started_at' => $startedAt ?? now(),
            'completed_at' => in_array($status, ['completed', 'skipped', 'failed'], true) ? now() : null,
            'updated_at' => now(),
        ]);
    }
}
