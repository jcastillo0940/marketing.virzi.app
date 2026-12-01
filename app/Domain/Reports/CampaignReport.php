<?php

namespace App\Domain\Reports;

use App\Domain\Identity\Role;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type ReportInput array{from?: string|null, to?: string|null, run?: int|string|null, segment?: int|string|null, branch?: string|null, gender?: string|null}
 * @phpstan-type ReportFilters array{from: string, to: string, run: int|null, segment: int|null, branch: string|null, gender: string|null}
 */
class CampaignReport
{
    private const GENDERS = ['male', 'female', 'other', 'unspecified'];

    /** @param ReportInput $input
     * @return ReportFilters
     */
    public function filters(array $input, User $user): array
    {
        $timezone = (string) config('app.business_timezone', 'America/Panama');
        $today = Carbon::now($timezone)->toDateString();
        $from = (string) ($input['from'] ?? Carbon::parse($today, $timezone)->subDays(29)->toDateString());
        $to = (string) ($input['to'] ?? $today);
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'La fecha final debe ser igual o posterior a la inicial.']);
        }
        if (Carbon::parse($from, $timezone)->diffInDays(Carbon::parse($to, $timezone)) > 365) {
            throw ValidationException::withMessages(['to' => 'El rango máximo por consulta es de 366 días.']);
        }

        $branch = isset($input['branch']) && $input['branch'] !== '' ? (string) $input['branch'] : null;
        if ($branch !== null && ! $this->branchFilterAllowed($branch, $user)) {
            throw ValidationException::withMessages(['branch' => 'No tienes acceso a esa sucursal.']);
        }

        $gender = isset($input['gender']) && $input['gender'] !== '' ? (string) $input['gender'] : null;
        if ($gender !== null && ! in_array($gender, self::GENDERS, true)) {
            throw ValidationException::withMessages(['gender' => 'Selecciona un género válido.']);
        }

        return [
            'from' => $from,
            'to' => $to,
            'run' => isset($input['run']) && $input['run'] !== '' ? (int) $input['run'] : null,
            'segment' => isset($input['segment']) && $input['segment'] !== '' ? (int) $input['segment'] : null,
            'branch' => $branch,
            'gender' => $gender,
        ];
    }

    /** @param ReportFilters $filters
     * @return array<string, int|float|null>
     */
    public function summary(array $filters, User $user): array
    {
        $row = $this->runsQuery($filters, $user)->selectRaw(<<<'SQL'
            COUNT(*) as campaigns,
            COALESCE(SUM(COALESCE(delivery_stats.eligible, 0)), 0) as eligible,
            COALESCE(SUM(COALESCE(delivery_stats.accepted, 0)), 0) as accepted,
            COALESCE(SUM(COALESCE(delivery_stats.delivered_confirmed, 0)), 0) as delivered_confirmed,
            COALESCE(SUM(COALESCE(event_stats.unique_opens, 0)), 0) as unique_opens,
            COALESCE(SUM(COALESCE(event_stats.unique_clicks, 0)), 0) as unique_clicks,
            COALESCE(SUM(COALESCE(delivery_stats.unsubscribes, 0)), 0) as unsubscribes,
            COALESCE(SUM(COALESCE(delivery_stats.tracked, 0)), 0) as tracked
            SQL)->first();

        $eligible = (int) $row->eligible;
        $accepted = (int) $row->accepted;
        $delivered = (int) $row->delivered_confirmed;
        $opens = (int) $row->unique_opens;
        $clicks = (int) $row->unique_clicks;
        // Plain SMTP gives no delivery receipts; fall back to messages the server accepted.
        $base = $delivered > 0 ? $delivered : $accepted;

        return [
            'campaigns' => (int) $row->campaigns,
            'eligible' => $eligible,
            'accepted' => $accepted,
            'delivered_confirmed' => $delivered,
            'unique_opens' => $opens,
            'unique_clicks' => $clicks,
            'unsubscribes' => (int) $row->unsubscribes,
            'tracking_coverage' => $this->percentage((int) $row->tracked, $eligible),
            'delivery_rate' => $this->percentage($delivered, $accepted),
            'rate_base' => $delivered > 0 ? 'delivered' : 'accepted',
            'open_rate' => $this->percentage($opens, $base),
            'ctr' => $this->percentage($clicks, $base),
            'ctor' => $this->percentage($clicks, $opens),
            'unsubscribe_rate' => $this->percentage((int) $row->unsubscribes, $base),
            'permanent_bounces' => null,
            'temporary_bounces' => null,
            'complaints' => null,
            'cost' => null,
        ];
    }

    /** @param ReportFilters $filters
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function campaignRows(array $filters, User $user): LengthAwarePaginator
    {
        return $this->runsQuery($filters, $user)
            ->orderByDesc('runs.created_at')->orderByDesc('runs.id')
            ->paginate(25, [
                'runs.id as run_id', 'newsletters.name as campaign_name', 'newsletters.subject',
                'segments.name as segment_name', 'runs.status', 'runs.created_at',
                DB::raw('COALESCE(delivery_stats.eligible, 0) as eligible'),
                DB::raw('COALESCE(delivery_stats.accepted, 0) as accepted'),
                DB::raw('COALESCE(delivery_stats.delivered_confirmed, 0) as delivered_confirmed'),
                DB::raw('COALESCE(event_stats.unique_opens, 0) as unique_opens'),
                DB::raw('COALESCE(event_stats.unique_clicks, 0) as unique_clicks'),
                DB::raw('COALESCE(delivery_stats.unsubscribes, 0) as unsubscribes'),
                DB::raw('COALESCE(delivery_stats.tracked, 0) as tracked'),
            ]);
    }

    /** @param ReportFilters $filters
     * @return LazyCollection<int, CampaignReportRow>
     */
    public function csvRows(array $filters, User $user): LazyCollection
    {
        return $this->runsQuery($filters, $user)->orderByDesc('runs.created_at')->orderByDesc('runs.id')
            ->select([
                'runs.id as run_id', 'newsletters.name as campaign_name', 'newsletters.subject',
                'segments.name as segment_name', 'runs.status', 'runs.created_at',
                DB::raw('COALESCE(delivery_stats.eligible, 0) as eligible'),
                DB::raw('COALESCE(delivery_stats.accepted, 0) as accepted'),
                DB::raw('COALESCE(delivery_stats.delivered_confirmed, 0) as delivered_confirmed'),
                DB::raw('COALESCE(event_stats.unique_opens, 0) as unique_opens'),
                DB::raw('COALESCE(event_stats.unique_clicks, 0) as unique_clicks'),
                DB::raw('COALESCE(delivery_stats.unsubscribes, 0) as unsubscribes'),
                DB::raw('COALESCE(delivery_stats.tracked, 0) as tracked'),
            ])->cursor()->map(fn (\stdClass $row): CampaignReportRow => $this->reportRow($row));
    }

    /** @param ReportFilters $filters
     * @return array{campaigns: array<int, array{id: int, label: string}>, segments: array<int, array{id: int, label: string}>, branches: array<int, array{id: string, label: string}>, genders: array<int, array{id: string, label: string}>}
     */
    public function options(array $filters, User $user): array
    {
        $optionFilters = $filters;
        $optionFilters['run'] = null;
        $optionFilters['segment'] = null;
        $optionFilters['branch'] = null;
        $optionFilters['gender'] = null;
        $runs = $this->baseRunsQuery($optionFilters, $user);
        $campaigns = (clone $runs)->orderByDesc('runs.id')->limit(250)->get([
            'runs.id as id', 'newsletters.name as label',
        ])->map(fn (object $row): array => ['id' => (int) $row->id, 'label' => $row->label.' · #'.$row->id])->all();
        $segments = (clone $runs)->select('segments.id', 'segments.name as label')->distinct()->orderBy('segments.name')
            ->get()->map(fn (object $row): array => ['id' => (int) $row->id, 'label' => $row->label])->all();

        $branchQuery = DB::table('newsletter_delivery_branches as delivery_branches')
            ->join('newsletter_deliveries as deliveries', 'deliveries.id', '=', 'delivery_branches.delivery_id')
            ->join('newsletter_runs as runs', 'runs.id', '=', 'deliveries.newsletter_run_id')
            ->whereBetween('runs.created_at', $this->utcBounds($filters));
        if ($user->role === Role::Branch) {
            $branchQuery->whereIn('delivery_branches.branch_id', $this->allowedBranchIds($user));
        }
        $branches = (clone $branchQuery)->whereNotNull('delivery_branches.branch_id')
            ->select('delivery_branches.branch_id as id', 'delivery_branches.branch_name as label')
            ->distinct()->orderBy('delivery_branches.branch_name')->get()
            ->map(fn (object $row): array => ['id' => (string) $row->id, 'label' => $row->label])->all();
        if ($user->role !== Role::Branch && (clone $branchQuery)->whereNull('delivery_branches.branch_id')->exists()) {
            array_unshift($branches, ['id' => 'none', 'label' => 'Sin sucursal']);
        }

        return [
            'campaigns' => $campaigns,
            'segments' => $segments,
            'branches' => $branches,
            'genders' => [
                ['id' => 'male', 'label' => 'Masculino'],
                ['id' => 'female', 'label' => 'Femenino'],
                ['id' => 'other', 'label' => 'Otro'],
                ['id' => 'unspecified', 'label' => 'Sin especificar'],
            ],
        ];
    }

    /** @param ReportFilters $filters
     * @return array{
     *     daily: list<array{date: string, opens: int, clicks: int}>,
     *     hours: list<array{hour: int, opens: int, clicks: int}>,
     *     weekdays: list<array{day: int, opens: int, clicks: int}>,
     *     links: list<array{url: string, label: string, clicks: int}>,
     *     branches: list<array{name: string, recipients: int, opens: int, clicks: int}>
     * }
     */
    public function insights(array $filters, User $user): array
    {
        $timezone = (string) config('app.business_timezone', 'America/Panama');
        $deliveries = $this->filteredDeliveries($filters, $user);

        [$fromUtc, $toUtc] = $this->utcBounds($filters);
        $from = $fromUtc->copy()->setTimezone($timezone)->startOfDay();
        $to = $toUtc->copy()->setTimezone($timezone)->startOfDay();
        $daily = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $daily[$day->toDateString()] = ['date' => $day->toDateString(), 'opens' => 0, 'clicks' => 0];
        }
        $hours = array_map(fn (int $hour): array => ['hour' => $hour, 'opens' => 0, 'clicks' => 0], range(0, 23));
        $weekdays = array_map(fn (int $day): array => ['day' => $day, 'opens' => 0, 'clicks' => 0], range(1, 7));

        DB::table('newsletter_tracking_events as events')
            ->whereIn('events.delivery_id', (clone $deliveries)->select('deliveries.id'))
            ->orderBy('events.id')
            ->select(['events.id', 'events.type', 'events.first_seen_at'])
            ->lazyById(2000, 'events.id', 'id')
            ->each(function (object $event) use (&$daily, &$hours, &$weekdays, $timezone): void {
                $key = $event->type === 'click' ? 'clicks' : 'opens';
                $local = Carbon::parse((string) $event->first_seen_at, 'UTC')->setTimezone($timezone);
                $date = $local->toDateString();
                if (isset($daily[$date])) {
                    $daily[$date][$key]++;
                }
                $hours[$local->hour][$key]++;
                $weekdays[$local->isoWeekday() - 1][$key]++;
            });

        $links = DB::table('newsletter_link_clicks as link_clicks')
            ->whereIn('link_clicks.delivery_id', (clone $deliveries)->select('deliveries.id'))
            ->select('link_clicks.url')->selectRaw('COUNT(*) as clicks')
            ->groupBy('link_clicks.url')->orderByDesc('clicks')->limit(10)->get()
            ->map(fn (object $row): array => [
                'url' => (string) $row->url,
                'label' => $this->linkLabel((string) $row->url),
                'clicks' => (int) $row->clicks,
            ])->all();

        $branchEvents = DB::table('newsletter_tracking_events')
            ->select('delivery_id')
            ->selectRaw("MAX(CASE WHEN type = 'open' THEN 1 ELSE 0 END) as opened, MAX(CASE WHEN type = 'click' THEN 1 ELSE 0 END) as clicked")
            ->groupBy('delivery_id');
        $branches = DB::table('newsletter_delivery_branches as delivery_branches')
            ->joinSub((clone $deliveries)->select('deliveries.id'), 'scoped', 'scoped.id', '=', 'delivery_branches.delivery_id')
            ->leftJoinSub($branchEvents, 'delivery_events', 'delivery_events.delivery_id', '=', 'delivery_branches.delivery_id')
            ->select('delivery_branches.branch_name as name')
            ->selectRaw('COUNT(*) as recipients, COALESCE(SUM(delivery_events.opened), 0) as opens, COALESCE(SUM(delivery_events.clicked), 0) as clicks')
            ->groupBy('delivery_branches.branch_name')->orderByDesc('recipients')->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'recipients' => (int) $row->recipients,
                'opens' => (int) $row->opens,
                'clicks' => (int) $row->clicks,
            ])->all();

        return [
            'daily' => array_values($daily),
            'hours' => $hours,
            'weekdays' => $weekdays,
            'links' => $links,
            'branches' => $branches,
        ];
    }

    /** @param ReportFilters $filters */
    private function filteredDeliveries(array $filters, User $user): Builder
    {
        $query = DB::table('newsletter_deliveries as deliveries')
            ->whereIn('deliveries.newsletter_run_id', $this->baseRunsQuery($filters, $user)->select('runs.id'))
            ->whereIn('deliveries.status', ['accepted', 'delivered']);
        $this->applyDeliveryFilters($query, $filters, $user);

        return $query;
    }

    private function linkLabel(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (in_array($host, ['wa.me', 'api.whatsapp.com', 'web.whatsapp.com'], true)) {
            return 'WhatsApp'.($path !== '' && $path !== '/' ? ' · '.ltrim($path, '/') : '');
        }

        $host = preg_replace('/^www\./', '', $host) ?? $host;

        return $path === '' || $path === '/' ? $host : $host.$path;
    }

    /** @param ReportFilters $filters */
    private function runsQuery(array $filters, User $user): Builder
    {
        return $this->baseRunsQuery($filters, $user)
            ->leftJoinSub($this->deliveryStatsQuery($filters, $user), 'delivery_stats', 'delivery_stats.newsletter_run_id', '=', 'runs.id')
            ->leftJoinSub($this->eventStatsQuery($filters, $user), 'event_stats', 'event_stats.newsletter_run_id', '=', 'runs.id');
    }

    /** @param ReportFilters $filters */
    private function baseRunsQuery(array $filters, User $user): Builder
    {
        $query = DB::table('newsletter_runs as runs')
            ->join('newsletters', 'newsletters.id', '=', 'runs.newsletter_id')
            ->join('segment_versions', 'segment_versions.id', '=', 'runs.segment_version_id')
            ->join('segments', 'segments.id', '=', 'segment_versions.segment_id')
            ->whereBetween('runs.created_at', $this->utcBounds($filters));
        if ($filters['run'] !== null) {
            $query->where('runs.id', $filters['run']);
        }
        if ($filters['segment'] !== null) {
            $query->where('segments.id', $filters['segment']);
        }

        if ($user->role === Role::Branch) {
            $scope = $this->allowedBranchIds($user);
            if ($scope === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('newsletter_deliveries as scoped_deliveries')
                    ->join('newsletter_delivery_branches as scoped_branches', 'scoped_branches.delivery_id', '=', 'scoped_deliveries.id')
                    ->whereColumn('scoped_deliveries.newsletter_run_id', 'runs.id')
                    ->whereIn('scoped_branches.branch_id', $scope));
            }
        }

        return $query;
    }

    /** @param ReportFilters $filters */
    private function deliveryStatsQuery(array $filters, User $user): Builder
    {
        $query = DB::table('newsletter_deliveries as deliveries')
            ->select('deliveries.newsletter_run_id')
            ->selectRaw(<<<'SQL'
                SUM(CASE WHEN deliveries.status <> 'cancelled' THEN 1 ELSE 0 END) as eligible,
                SUM(CASE WHEN deliveries.status IN ('accepted', 'delivered') THEN 1 ELSE 0 END) as accepted,
                SUM(CASE WHEN deliveries.status = 'delivered' THEN 1 ELSE 0 END) as delivered_confirmed,
                SUM(CASE WHEN deliveries.unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END) as unsubscribes,
                SUM(CASE WHEN deliveries.tracking_token_hash IS NOT NULL THEN 1 ELSE 0 END) as tracked
                SQL)->groupBy('deliveries.newsletter_run_id');
        $this->applyDeliveryFilters($query, $filters, $user);

        return $query;
    }

    /** @param ReportFilters $filters */
    private function eventStatsQuery(array $filters, User $user): Builder
    {
        $query = DB::table('newsletter_tracking_events as events')
            ->join('newsletter_deliveries as deliveries', 'deliveries.id', '=', 'events.delivery_id')
            ->select('deliveries.newsletter_run_id')
            ->selectRaw("SUM(CASE WHEN events.type = 'open' THEN 1 ELSE 0 END) as unique_opens, SUM(CASE WHEN events.type = 'click' THEN 1 ELSE 0 END) as unique_clicks")
            ->groupBy('deliveries.newsletter_run_id');
        $this->applyDeliveryFilters($query, $filters, $user);

        return $query;
    }

    /** @param ReportFilters $filters */
    private function applyDeliveryFilters(Builder $query, array $filters, User $user): void
    {
        if ($filters['gender'] !== null) {
            $query->where('deliveries.gender_snapshot', $filters['gender']);
        }
        if ($filters['branch'] === 'none') {
            $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('newsletter_delivery_branches as selected_branches')
                ->whereColumn('selected_branches.delivery_id', 'deliveries.id')->whereNull('selected_branches.branch_id'));
        } elseif ($filters['branch'] !== null) {
            $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('newsletter_delivery_branches as selected_branches')
                ->whereColumn('selected_branches.delivery_id', 'deliveries.id')->where('selected_branches.branch_id', (int) $filters['branch']));
        }

        if ($user->role === Role::Branch) {
            $scope = $this->allowedBranchIds($user);
            $query->whereExists(fn ($subquery) => $subquery->selectRaw('1')->from('newsletter_delivery_branches as scoped_branches')
                ->whereColumn('scoped_branches.delivery_id', 'deliveries.id')->whereIn('scoped_branches.branch_id', $scope));
        }
    }

    /** @return array{0: Carbon, 1: Carbon} */
    /** @param ReportFilters $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    private function utcBounds(array $filters): array
    {
        $timezone = (string) config('app.business_timezone', 'America/Panama');

        return [
            Carbon::parse($filters['from'], $timezone)->startOfDay()->utc(),
            Carbon::parse($filters['to'], $timezone)->endOfDay()->utc(),
        ];
    }

    /** @return list<int> */
    private function allowedBranchIds(User $user): array
    {
        $query = DB::table($user->role === Role::Branch ? 'user_branch_scopes' : 'branches');
        if ($user->role === Role::Branch) {
            $query->where('user_id', $user->id);
        }

        return array_values($query->pluck($user->role === Role::Branch ? 'branch_id' : 'id')
            ->map(fn ($id): int => (int) $id)->all());
    }

    private function branchFilterAllowed(string $branch, User $user): bool
    {
        if ($branch === 'none') {
            return $user->role !== Role::Branch;
        }
        if (! ctype_digit($branch)) {
            return false;
        }

        return in_array((int) $branch, $this->allowedBranchIds($user), true);
    }

    private function percentage(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : round($numerator * 100 / $denominator, 1);
    }

    private function reportRow(\stdClass $row): CampaignReportRow
    {
        return new CampaignReportRow(
            (int) $row->run_id,
            (string) $row->campaign_name,
            (string) $row->subject,
            (string) $row->segment_name,
            (string) $row->status,
            (string) $row->created_at,
            (int) $row->eligible,
            (int) $row->accepted,
            (int) $row->delivered_confirmed,
            (int) $row->unique_opens,
            (int) $row->unique_clicks,
            (int) $row->unsubscribes,
            (int) $row->tracked,
        );
    }
}
