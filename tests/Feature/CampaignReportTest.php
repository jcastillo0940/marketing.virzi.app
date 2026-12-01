<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CampaignReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_approval_snapshots_gender_and_all_branch_labels_for_each_delivery(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $branchA = DB::table('branches')->insertGetId(['code' => 'north', 'name' => 'North', 'created_at' => now(), 'updated_at' => now()]);
        $branchB = DB::table('branches')->insertGetId(['code' => 'south', 'name' => 'South', 'created_at' => now(), 'updated_at' => now()]);
        $contact = Contact::create(['email' => 'report@example.test', 'email_key' => 'report@example.test', 'gender' => 'female']);
        DB::table('contact_branches')->insert([
            ['contact_id' => $contact->id, 'branch_id' => $branchA],
            ['contact_id' => $contact->id, 'branch_id' => $branchB],
        ]);
        $list = DB::table('lists')->insertGetId(['name' => 'Reports']);
        $segment = DB::table('segments')->insertGetId(['name' => 'Reports']);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all', 'version' => 1,
            'rules' => '[]', 'created_at' => now(),
        ]);
        DB::table('subscriptions')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $contact->email_key, 'status' => 'subscribed',
        ]);
        $this->post('/newsletters', [
            'name' => 'Report snapshot', 'subject' => 'Subject', 'heading' => 'Heading', 'body' => 'Body',
            'segment_version_id' => $version,
        ])->assertRedirect();
        $newsletter = DB::table('newsletters')->value('id');

        $this->post("/newsletters/{$newsletter}/approve")->assertRedirect();
        $delivery = DB::table('newsletter_deliveries')->first();

        $this->assertSame('female', $delivery->gender_snapshot);
        $this->assertDatabaseHas('newsletter_delivery_branches', [
            'delivery_id' => $delivery->id, 'branch_id' => $branchA, 'branch_code' => 'north', 'branch_name' => 'North',
        ]);
        $this->assertDatabaseHas('newsletter_delivery_branches', [
            'delivery_id' => $delivery->id, 'branch_id' => $branchB, 'branch_code' => 'south', 'branch_name' => 'South',
        ]);

        DB::table('contacts')->where('id', $contact->id)->update(['gender' => 'male']);
        DB::table('branches')->where('id', $branchA)->update(['name' => 'Renamed branch']);
        $this->assertSame('female', DB::table('newsletter_deliveries')->where('id', $delivery->id)->value('gender_snapshot'));
        $this->assertSame('North', DB::table('newsletter_delivery_branches')->where('delivery_id', $delivery->id)
            ->where('branch_id', $branchA)->value('branch_name'));
    }

    public function test_report_snapshot_migration_backfills_existing_delivery_metadata(): void
    {
        $contact = Contact::create(['email' => 'history@example.test', 'email_key' => 'history@example.test', 'gender' => 'other']);
        $branch = DB::table('branches')->insertGetId(['code' => 'historic', 'name' => 'Histórica', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('contact_branches')->insert(['contact_id' => $contact->id, 'branch_id' => $branch]);
        $run = $this->makeRun('Histórica');
        $delivery = DB::table('newsletter_deliveries')->insertGetId([
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => $contact->email_key,
            'status' => 'accepted', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $list = DB::table('newsletter_runs')->join('segment_versions', 'segment_versions.id', '=', 'newsletter_runs.segment_version_id')
            ->where('newsletter_runs.id', $run)->value('segment_versions.list_id');
        DB::table('contact_consents')->insert([
            'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $contact->email_key,
            'status' => 'unsubscribed', 'source' => 'email_one_click', 'evidence' => 'Token de baja por campaña '.$run,
            'notice_version' => 'one-click-v1', 'created_at' => now()->subMinute(),
        ]);

        Schema::dropIfExists('newsletter_delivery_branches');
        Schema::table('newsletter_deliveries', fn ($table) => $table->dropColumn(['gender_snapshot', 'unsubscribed_at']));
        $migration = require base_path('database/migrations/2026_11_27_002000_add_delivery_report_snapshots.php');
        $migration->up();

        $this->assertDatabaseHas('newsletter_deliveries', ['id' => $delivery, 'gender_snapshot' => 'other']);
        $this->assertDatabaseHas('newsletter_delivery_branches', [
            'delivery_id' => $delivery, 'branch_id' => $branch, 'branch_code' => 'historic', 'branch_name' => 'Histórica',
        ]);
        $this->assertNotNull(DB::table('newsletter_deliveries')->where('id', $delivery)->value('unsubscribed_at'));
    }

    public function test_analyst_sees_aggregate_metrics_with_rates_based_on_accepted_messages_without_delivery_receipts(): void
    {
        $run = $this->makeRun('Reporte privado');
        $this->makeDelivery($run, 'hidden@example.test', 'accepted', 'female');
        DB::table('newsletter_tracking_events')->insert([
            ['delivery_id' => DB::table('newsletter_deliveries')->value('id'), 'type' => 'open', 'first_seen_at' => now()],
            ['delivery_id' => DB::table('newsletter_deliveries')->value('id'), 'type' => 'click', 'first_seen_at' => now()],
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->get('/reports?from='.now('America/Panama')->toDateString().'&to='.now('America/Panama')->toDateString())
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reports')
                ->where('summary.eligible', 1)
                ->where('summary.accepted', 1)
                ->where('summary.delivered_confirmed', 0)
                ->where('summary.unique_opens', 1)
                ->where('summary.unique_clicks', 1)
                ->where('summary.rate_base', 'accepted')
                ->where('summary.open_rate', 100)
                ->where('summary.ctr', 100)
                ->where('summary.ctor', 100)
                ->has('runs.data', 1)
                ->where('insights.hours.'.now('America/Panama')->hour.'.opens', 1)
                ->where('insights.hours.'.now('America/Panama')->hour.'.clicks', 1));

        $this->assertStringNotContainsString('hidden@example.test', $response->getContent());
    }

    public function test_branch_user_without_scope_sees_no_report_rows_or_aggregates(): void
    {
        $run = $this->makeRun('Fuera del alcance');
        $this->makeDelivery($run, 'branch-private@example.test', 'accepted', 'male');

        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->get('/reports')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.eligible', 0)->has('runs.data', 0));
    }

    public function test_report_insights_break_down_link_clicks_and_branch_engagement(): void
    {
        $run = $this->makeRun('Navidad');
        $first = $this->makeDelivery($run, 'one@example.test', 'accepted', 'female');
        $second = $this->makeDelivery($run, 'two@example.test', 'accepted', 'male');
        DB::table('newsletter_delivery_branches')->insert([
            ['delivery_id' => $first, 'branch_id' => null, 'branch_code' => 'STG', 'branch_name' => 'Santiago'],
            ['delivery_id' => $second, 'branch_id' => null, 'branch_code' => 'ARR', 'branch_name' => 'Arraiján'],
        ]);
        DB::table('newsletter_tracking_events')->insert([
            ['delivery_id' => $first, 'type' => 'open', 'first_seen_at' => now()],
            ['delivery_id' => $first, 'type' => 'click', 'first_seen_at' => now()],
        ]);
        DB::table('newsletter_link_clicks')->insert([
            ['delivery_id' => $first, 'link_index' => 0, 'url' => 'https://wa.me/50760000000', 'first_seen_at' => now()],
        ]);
        $today = now('America/Panama')->toDateString();

        $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->get("/reports?from={$today}&to={$today}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reports')
                ->where('summary.open_rate', 50)
                ->has('insights.daily', 1)
                ->where('insights.daily.0.opens', 1)
                ->where('insights.links.0.label', 'WhatsApp · 50760000000')
                ->where('insights.links.0.clicks', 1)
                ->has('insights.branches', 2)
                ->where('insights.branches', fn ($branches) => collect($branches)->firstWhere('name', 'Santiago')['opens'] === 1
                    && collect($branches)->firstWhere('name', 'Arraiján')['opens'] === 0));
    }

    public function test_report_rejects_an_inverted_date_range(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->get('/reports?from=2030-01-02&to=2030-01-01')
            ->assertSessionHasErrors('to');
    }

    public function test_report_branch_and_gender_filters_count_each_delivery_once(): void
    {
        $run = $this->makeRun('Filtrado');
        $north = DB::table('branches')->insertGetId(['code' => 'n', 'name' => 'Norte', 'created_at' => now(), 'updated_at' => now()]);
        $south = DB::table('branches')->insertGetId(['code' => 's', 'name' => 'Sur', 'created_at' => now(), 'updated_at' => now()]);
        $northDelivery = $this->makeDelivery($run, 'north@example.test', 'accepted', 'female');
        $this->makeDelivery($run, 'south@example.test', 'accepted', 'male');
        DB::table('newsletter_delivery_branches')->insert([
            ['delivery_id' => $northDelivery, 'branch_id' => $north, 'branch_code' => 'n', 'branch_name' => 'Norte'],
            ['delivery_id' => $northDelivery, 'branch_id' => $south, 'branch_code' => 's', 'branch_name' => 'Sur'],
        ]);

        $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->get("/reports?branch={$north}&gender=female")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.eligible', 1)
                ->where('summary.accepted', 1)
                ->where('filters.branch', (string) $north)
                ->where('filters.gender', 'female'));
    }

    public function test_branch_user_only_sees_snapshots_for_assigned_branches(): void
    {
        $branch = DB::table('branches')->insertGetId(['code' => 'mine', 'name' => 'Mi sucursal', 'created_at' => now(), 'updated_at' => now()]);
        $run = $this->makeRun('Alcance parcial');
        $delivery = $this->makeDelivery($run, 'scoped@example.test', 'accepted', 'other');
        DB::table('newsletter_delivery_branches')->insert([
            'delivery_id' => $delivery, 'branch_id' => $branch, 'branch_code' => 'mine', 'branch_name' => 'Mi sucursal',
        ]);
        $user = User::factory()->create(['role' => 'branch']);
        DB::table('user_branch_scopes')->insert(['user_id' => $user->id, 'branch_id' => $branch]);

        $this->actingAs($user)->get('/reports')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.eligible', 1)->has('runs.data', 1));
    }

    public function test_csv_export_contains_only_aggregates_and_escapes_spreadsheet_formulas(): void
    {
        $run = $this->makeRun(' =1+1');
        $this->makeDelivery($run, 'csv-private@example.test', 'accepted', 'unspecified');

        $response = $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->get('/reports/export.csv?from='.now('America/Panama')->toDateString().'&to='.now('America/Panama')->toDateString())
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString("' =1+1", $response->streamedContent());
        $this->assertStringNotContainsString('csv-private@example.test', $response->streamedContent());
    }

    private function makeRun(string $name): int
    {
        $list = DB::table('lists')->insertGetId(['name' => $name]);
        $segment = DB::table('segments')->insertGetId(['name' => $name]);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all',
            'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        $newsletter = DB::table('newsletters')->insertGetId([
            'name' => $name, 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Texto',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('newsletter_runs')->insertGetId([
            'newsletter_id' => $newsletter, 'segment_version_id' => $version, 'status' => 'completed',
            'content' => json_encode(['track_opens' => true, 'track_clicks' => true], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeDelivery(int $run, string $email, string $status, string $gender): int
    {
        $contact = Contact::create(['email' => $email, 'email_key' => $email, 'gender' => $gender]);

        return DB::table('newsletter_deliveries')->insertGetId([
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => $email,
            'gender_snapshot' => $gender, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
