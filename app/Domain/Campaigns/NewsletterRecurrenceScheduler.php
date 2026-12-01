<?php

namespace App\Domain\Campaigns;

use App\Domain\Audience\SegmentRecipients;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** @phpstan-type RecurrenceRow object{id: int, source_run_id: int, frequency: string, timezone: string, local_time: string, weekday: int|null, month_day: int|null, next_run_at_utc: string, ends_at_utc: string|null, paused_at: string|null, finished_at: string|null} */
class NewsletterRecurrenceScheduler
{
    public function __construct(private readonly SegmentRecipients $recipients, private readonly NewsletterOutbox $outbox) {}

    /** @param array{frequency: string, timezone: string, starts_at: string, ends_on?: string|null} $input */
    public function create(int $runId, int $actorId, array $input): int
    {
        $run = DB::table('newsletter_runs')->where('id', $runId)->where('status', 'approved')->first();
        if ($run === null) {
            throw ValidationException::withMessages(['recurrence' => 'Aprueba una ejecución antes de configurar recurrencia.']);
        }
        $content = json_decode($run->content, true, flags: JSON_THROW_ON_ERROR);
        if (isset($content['ab_test'])) {
            throw ValidationException::withMessages(['recurrence' => 'Las ejecuciones A/B no se pueden usar como origen de una recurrencia.']);
        }
        if (DB::table('newsletter_recurrences')->whereIn('source_run_id', DB::table('newsletter_runs')
            ->select('id')->where('newsletter_id', $run->newsletter_id))->whereNull('paused_at')->whereNull('finished_at')->exists()) {
            throw ValidationException::withMessages(['recurrence' => 'Esta ejecución ya tiene una recurrencia activa.']);
        }

        $localStart = Carbon::createFromFormat('Y-m-d\\TH:i', $input['starts_at'], $input['timezone']);
        if ($localStart === null || ! $localStart->copy()->utc()->isAfter(now('UTC'))) {
            throw ValidationException::withMessages(['starts_at' => 'La primera ocurrencia debe ser futura en la zona elegida.']);
        }
        $endsAtUtc = null;
        if (filled($input['ends_on'] ?? null)) {
            $endsAtUtc = Carbon::parse($input['ends_on'], $input['timezone'])->endOfDay()->utc();
            if ($endsAtUtc->lessThan($localStart->copy()->utc())) {
                throw ValidationException::withMessages(['ends_on' => 'La fecha final debe incluir la primera ocurrencia.']);
            }
        }

        return DB::table('newsletter_recurrences')->insertGetId([
            'source_run_id' => $runId,
            'created_by' => $actorId,
            'frequency' => $input['frequency'],
            'timezone' => $input['timezone'],
            'local_time' => $localStart->format('H:i'),
            'weekday' => $input['frequency'] === 'weekly' ? $localStart->isoWeekday() : null,
            'month_day' => $input['frequency'] === 'monthly' ? $localStart->day : null,
            'next_run_at_utc' => $localStart->copy()->utc(),
            'ends_at_utc' => $endsAtUtc,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function pause(int $recurrenceId): void
    {
        $changed = DB::table('newsletter_recurrences')->where('id', $recurrenceId)
            ->whereNull('paused_at')->whereNull('finished_at')
            ->update(['paused_at' => now(), 'updated_at' => now()]);
        if ($changed !== 1) {
            throw ValidationException::withMessages(['recurrence' => 'La recurrencia ya está pausada o no existe.']);
        }
    }

    public function resume(int $recurrenceId): void
    {
        DB::transaction(function () use ($recurrenceId): void {
            $recurrence = $this->findRecurrence($recurrenceId, lock: true);
            if ($recurrence === null || $recurrence->paused_at === null) {
                throw ValidationException::withMessages(['recurrence' => 'La recurrencia no está pausada o no existe.']);
            }
            $next = Carbon::parse($recurrence->next_run_at_utc, 'UTC');
            $steps = 0;
            while (! $next->isAfter(now('UTC')) && $steps < 10000) {
                $next = $this->nextOccurrence($recurrence, $next);
                $steps++;
            }
            if ($steps === 10000 || ($recurrence->ends_at_utc !== null
                && $next->greaterThan(Carbon::parse($recurrence->ends_at_utc, 'UTC')))) {
                throw ValidationException::withMessages(['recurrence' => 'La recurrencia ya alcanzó su fecha final.']);
            }
            DB::table('newsletter_recurrences')->where('id', $recurrenceId)->update([
                'next_run_at_utc' => $next, 'paused_at' => null, 'updated_at' => now(),
            ]);
        });
    }

    public function dispatchDue(int $limit = 100): int
    {
        if (! app()->environment('local', 'testing')) {
            return 0;
        }
        $ids = DB::table('newsletter_recurrences')->whereNull('paused_at')->whereNull('finished_at')
            ->where('next_run_at_utc', '<=', now('UTC'))->orderBy('id')->limit(min(max($limit, 1), 500))->pluck('id');
        $generated = 0;
        foreach ($ids as $id) {
            if ($this->generate((int) $id)) {
                $generated++;
            }
        }

        return $generated;
    }

    private function generate(int $recurrenceId): bool
    {
        return DB::transaction(function () use ($recurrenceId): bool {
            $recurrence = $this->findRecurrence($recurrenceId, lock: true);
            if ($recurrence === null || $recurrence->paused_at !== null
                || Carbon::parse($recurrence->next_run_at_utc, 'UTC')->isAfter(now('UTC'))) {
                return false;
            }
            $scheduled = Carbon::parse($recurrence->next_run_at_utc, 'UTC');
            $key = $scheduled->format('YmdHis');
            $source = DB::table('newsletter_runs')->where('id', $recurrence->source_run_id)->first();
            if ($source === null) {
                DB::table('newsletter_recurrences')->where('id', $recurrenceId)->update(['paused_at' => now(), 'updated_at' => now()]);

                return false;
            }
            $version = DB::table('segment_versions')->where('id', $source->segment_version_id)->first();
            if ($version === null) {
                DB::table('newsletter_recurrences')->where('id', $recurrenceId)->update(['paused_at' => now(), 'updated_at' => now()]);

                return false;
            }
            $audience = $this->recipients->forRules(
                (int) $version->list_id, $version->operator,
                json_decode($version->rules, true, flags: JSON_THROW_ON_ERROR),
            )->where('contacts.email_key', 'like', '%.test')->orderBy('contacts.id')->limit(101)
                ->get(['contacts.id', 'contacts.email_key', 'contacts.gender']);
            $status = $audience->count() > 100 ? 'failed' : ($audience->isEmpty() ? 'completed' : 'queued');
            $runId = DB::table('newsletter_runs')->insertGetId([
                'newsletter_id' => $source->newsletter_id,
                'segment_version_id' => $source->segment_version_id,
                'approved_by' => $source->approved_by,
                'queued_by' => null,
                'status' => $status,
                'content' => $source->content,
                'scheduled_at_utc' => $scheduled,
                'scheduled_timezone' => $recurrence->timezone,
                'recurrence_id' => $recurrenceId,
                'recurrence_key' => $key,
                'recurrence_error' => $audience->count() > 100 ? 'La audiencia supera el límite local de 100 destinatarios .test.' : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($status === 'queued') {
                $this->createDeliveries($runId, $audience);
                $this->outbox->enqueueRun($runId);
            }
            DB::table('audit_logs')->insert([
                'actor_id' => null, 'newsletter_run_id' => $runId,
                'action' => $status === 'failed' ? 'campaign.recurrence_over_limit' : 'campaign.recurrence_generated',
                'created_at' => now(),
            ]);

            $next = $this->nextOccurrence($recurrence, $scheduled);
            $ended = $recurrence->ends_at_utc !== null && $next->greaterThan(Carbon::parse($recurrence->ends_at_utc, 'UTC'));
            DB::table('newsletter_recurrences')->where('id', $recurrenceId)->update([
                'next_run_at_utc' => $next, 'finished_at' => $ended ? now() : null, 'updated_at' => now(),
            ]);

            return true;
        });
    }

    /** @param RecurrenceRow $recurrence */
    private function nextOccurrence(object $recurrence, Carbon $scheduledUtc): Carbon
    {
        $timezone = (string) $recurrence->timezone;
        $local = $scheduledUtc->copy()->setTimezone($timezone);
        if ($recurrence->frequency === 'daily') {
            $date = $local->addDay()->format('Y-m-d');

            return Carbon::parse($date.' '.$recurrence->local_time, $timezone)->utc();
        }
        if ($recurrence->frequency === 'weekly') {
            $date = $local->addWeek()->format('Y-m-d');

            return Carbon::parse($date.' '.$recurrence->local_time, $timezone)->utc();
        }
        $month = $local->addMonthNoOverflow()->startOfMonth();
        $day = min((int) $recurrence->month_day, $month->daysInMonth);
        $date = $month->day($day)->format('Y-m-d');

        return Carbon::parse($date.' '.$recurrence->local_time, $timezone)->utc();
    }

    /** @param EloquentCollection<int, Contact> $audience */
    private function createDeliveries(int $runId, EloquentCollection $audience): void
    {
        $branches = DB::table('contact_branches')->join('branches', 'branches.id', '=', 'contact_branches.branch_id')
            ->whereIn('contact_branches.contact_id', $audience->pluck('id'))->orderBy('branches.id')
            ->get(['contact_branches.contact_id', 'branches.id as branch_id', 'branches.code as branch_code', 'branches.name as branch_name'])
            ->groupBy('contact_id');
        foreach ($audience as $contact) {
            $token = Str::random(64);
            $deliveryId = DB::table('newsletter_deliveries')->insertGetId([
                'newsletter_run_id' => $runId, 'contact_id' => $contact->id, 'email_key' => $contact->email_key,
                'gender_snapshot' => $contact->gender, 'status' => 'pending',
                'unsubscribe_token_hash' => hash('sha256', $token), 'unsubscribe_token_encrypted' => Crypt::encryptString($token),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $rows = $branches->get($contact->id, collect());
            if ($rows->isEmpty()) {
                DB::table('newsletter_delivery_branches')->insert([
                    'delivery_id' => $deliveryId, 'branch_id' => null, 'branch_code' => null, 'branch_name' => 'Sin sucursal',
                ]);

                continue;
            }
            $snapshotRows = [];
            foreach ($rows as $branch) {
                $data = (array) $branch;
                $snapshotRows[] = [
                    'delivery_id' => $deliveryId, 'branch_id' => (int) $data['branch_id'],
                    'branch_code' => (string) $data['branch_code'], 'branch_name' => (string) $data['branch_name'],
                ];
            }
            DB::table('newsletter_delivery_branches')->insert($snapshotRows);
        }
    }

    /** @return RecurrenceRow|null */
    private function findRecurrence(int $id, bool $lock = false): ?object
    {
        $query = DB::table('newsletter_recurrences')->where('id', $id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $row = $query->first([
            'id', 'source_run_id', 'frequency', 'timezone', 'local_time', 'weekday', 'month_day',
            'next_run_at_utc', 'ends_at_utc', 'paused_at', 'finished_at',
        ]);
        if ($row === null) {
            return null;
        }

        return (object) [
            'id' => (int) $row->id, 'source_run_id' => (int) $row->source_run_id,
            'frequency' => (string) $row->frequency, 'timezone' => (string) $row->timezone,
            'local_time' => (string) $row->local_time,
            'weekday' => $row->weekday === null ? null : (int) $row->weekday,
            'month_day' => $row->month_day === null ? null : (int) $row->month_day,
            'next_run_at_utc' => (string) $row->next_run_at_utc,
            'ends_at_utc' => $row->ends_at_utc === null ? null : (string) $row->ends_at_utc,
            'paused_at' => $row->paused_at === null ? null : (string) $row->paused_at,
            'finished_at' => $row->finished_at === null ? null : (string) $row->finished_at,
        ];
    }
}
