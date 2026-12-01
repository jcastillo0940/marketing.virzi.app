<?php

namespace App\Domain\Campaigns;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-type AbRun object{id: int, status: string, experiment_status: string|null, ab_test_ends_at: string|null, ab_metric: string|null} */
class ResolveAbTests
{
    public function __construct(private readonly NewsletterOutbox $outbox) {}

    public function resolveDue(int $limit = 100): int
    {
        if (! app()->environment('local', 'testing')) {
            return 0;
        }

        $ids = DB::table('newsletter_runs')->where('status', 'queued')
            ->whereIn('experiment_status', ['testing', 'awaiting_winner'])
            ->whereNotNull('ab_test_ends_at')->where('ab_test_ends_at', '<=', now('UTC'))
            ->orderBy('id')->limit(min(max($limit, 1), 500))->pluck('id');
        $resolved = 0;
        foreach ($ids as $id) {
            if ($this->resolve((int) $id)) {
                $resolved++;
            }
        }

        return $resolved;
    }

    public function chooseManual(int $runId, string $winner, ?int $actorId): void
    {
        $this->finish($runId, $winner, $actorId, manual: true);
    }

    private function resolve(int $runId): bool
    {
        return DB::transaction(function () use ($runId): bool {
            $run = $this->lockedRun($runId);
            if ($run === null || ! $this->canResolve($run)) {
                return false;
            }

            if ($run->experiment_status === 'testing') {
                $this->markAwaitingIfSampleFinished($runId);
                $run = $this->lockedRun($runId);
            }
            if ($run->experiment_status !== 'awaiting_winner') {
                return false;
            }
            if ($run->ab_metric === 'manual') {
                return false;
            }

            $rates = $this->clickRates($runId);
            if ($rates['A'][1] === 0 || $rates['B'][1] === 0) {
                DB::table('newsletter_runs')->where('id', $runId)->update(['experiment_status' => 'tie', 'updated_at' => now()]);

                return true;
            }
            $a = $rates['A'];
            $b = $rates['B'];
            $comparison = ($a[0] * $b[1]) <=> ($b[0] * $a[1]);
            if ($comparison === 0) {
                DB::table('newsletter_runs')->where('id', $runId)->update(['experiment_status' => 'tie', 'updated_at' => now()]);

                return true;
            }

            $this->releaseWinner($run, $comparison > 0 ? 'A' : 'B', null);

            return true;
        });
    }

    private function finish(int $runId, string $winner, ?int $actorId, bool $manual): void
    {
        DB::transaction(function () use ($runId, $winner, $actorId, $manual): void {
            $run = $this->lockedRun($runId);
            if ($run === null || ! $this->canResolve($run) || ! in_array($run->experiment_status, ['awaiting_winner', 'tie'], true)) {
                throw ValidationException::withMessages(['winner' => 'La ventana debe vencer y la muestra terminar antes de elegir.']);
            }
            if ($manual && $run->ab_metric !== 'manual' && $run->experiment_status !== 'tie') {
                throw ValidationException::withMessages(['winner' => 'La selección manual solo está disponible para elección manual o empate.']);
            }
            $this->releaseWinner($run, $winner, $actorId);
        });
    }

    /** @return AbRun|null */
    private function lockedRun(int $runId): ?object
    {
        $run = DB::table('newsletter_runs')->where('id', $runId)->lockForUpdate()->first([
            'id', 'status', 'experiment_status', 'ab_test_ends_at', 'ab_metric',
        ]);
        if ($run === null) {
            return null;
        }

        return (object) [
            'id' => (int) $run->id,
            'status' => (string) $run->status,
            'experiment_status' => $run->experiment_status,
            'ab_test_ends_at' => $run->ab_test_ends_at,
            'ab_metric' => $run->ab_metric,
        ];
    }

    /** @param AbRun|null $run */
    private function canResolve(?object $run): bool
    {
        return $run !== null && $run->status === 'queued'
            && $run->ab_test_ends_at !== null && $run->ab_test_ends_at <= now('UTC')->toDateTimeString();
    }

    private function markAwaitingIfSampleFinished(int $runId): void
    {
        $unfinished = DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
            ->whereIn('variant_key', ['A', 'B'])->whereIn('status', ['pending', 'submitting'])->exists();
        if (! $unfinished) {
            DB::table('newsletter_runs')->where('id', $runId)->where('experiment_status', 'testing')
                ->update(['experiment_status' => 'awaiting_winner', 'updated_at' => now()]);
        }
    }

    /** @return array<string, array{0: int, 1: int}> */
    private function clickRates(int $runId): array
    {
        $counts = DB::table('newsletter_deliveries')->where('newsletter_run_id', $runId)
            ->whereIn('variant_key', ['A', 'B'])->where('status', 'accepted')
            ->selectRaw('variant_key, count(*) as accepted')
            ->groupBy('variant_key')->pluck('accepted', 'variant_key');
        $clicks = DB::table('newsletter_tracking_events')
            ->join('newsletter_deliveries', 'newsletter_deliveries.id', '=', 'newsletter_tracking_events.delivery_id')
            ->where('newsletter_deliveries.newsletter_run_id', $runId)->where('newsletter_tracking_events.type', 'click')
            ->where('newsletter_deliveries.status', 'accepted')
            ->selectRaw('newsletter_deliveries.variant_key, count(distinct newsletter_deliveries.id) as clicks')
            ->groupBy('newsletter_deliveries.variant_key')->pluck('clicks', 'variant_key');

        return ['A' => [(int) ($clicks['A'] ?? 0), (int) ($counts['A'] ?? 0)],
            'B' => [(int) ($clicks['B'] ?? 0), (int) ($counts['B'] ?? 0)]];
    }

    /** @param AbRun $run */
    private function releaseWinner(object $run, string $winner, ?int $actorId): void
    {
        if (! in_array($winner, ['A', 'B'], true)) {
            throw ValidationException::withMessages(['winner' => 'Elige la variante A o B.']);
        }
        $held = array_values(DB::table('newsletter_deliveries')->where('newsletter_run_id', $run->id)
            ->where('status', 'held')->lockForUpdate()->pluck('id')->map(fn ($id): int => (int) $id)->all());
        DB::table('newsletter_runs')->where('id', $run->id)->update([
            'ab_winner_variant' => $winner, 'experiment_status' => 'winner_selected', 'updated_at' => now(),
        ]);
        if ($held !== []) {
            DB::table('newsletter_deliveries')->whereIn('id', $held)->update([
                'status' => 'pending', 'variant_key' => $winner, 'updated_at' => now(),
            ]);
            $this->outbox->enqueueDeliveries($held);
        }
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId, 'newsletter_run_id' => $run->id,
            'action' => 'campaign.ab_winner_selected', 'created_at' => now(),
        ]);
    }
}
