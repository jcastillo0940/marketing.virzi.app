<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewsletterRecurrenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_recurrence_generates_one_unique_occurrence_with_fresh_eligible_audience(): void
    {
        Carbon::setTestNow('2026-11-27 11:00:00');
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        [$run, $contact] = $this->makeApprovedRun('daily');

        $this->post("/newsletter-runs/{$run}/recurrence", [
            'frequency' => 'daily', 'timezone' => 'America/Panama',
            'starts_at' => '2026-11-27T07:00', 'ends_on' => '2026-11-29',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $recurrence = DB::table('newsletter_recurrences')->first();
        $this->assertSame('2026-11-27 12:00:00', Carbon::parse($recurrence->next_run_at_utc)->toDateTimeString());
        Carbon::setTestNow('2026-11-27 12:00:00');
        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);

        $occurrence = DB::table('newsletter_runs')->where('recurrence_id', $recurrence->id)->first();
        $this->assertNotNull($occurrence);
        $this->assertSame('queued', $occurrence->status);
        $this->assertSame(1, DB::table('newsletter_deliveries')->where('newsletter_run_id', $occurrence->id)
            ->where('contact_id', $contact)->count());
        $this->assertSame('2026-11-28 12:00:00', DB::table('newsletter_recurrences')
            ->where('id', $recurrence->id)->value('next_run_at_utc'));

        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);
        $this->assertSame(1, DB::table('newsletter_runs')->where('recurrence_id', $recurrence->id)->count());
    }

    public function test_recurrence_occurrence_rechecks_consent_before_creating_deliveries(): void
    {
        Carbon::setTestNow('2026-11-27 11:00:00');
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        [$run, $contact, $list] = $this->makeApprovedRun('revoked');
        $this->post("/newsletter-runs/{$run}/recurrence", [
            'frequency' => 'weekly', 'timezone' => 'America/Panama',
            'starts_at' => '2026-11-27T07:00', 'ends_on' => null,
        ])->assertRedirect();
        DB::table('subscriptions')->where(['list_id' => $list, 'contact_id' => $contact])->update(['status' => 'unsubscribed']);
        Carbon::setTestNow('2026-11-27 12:00:00');

        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);

        $occurrenceId = DB::table('newsletter_runs')->whereNotNull('recurrence_id')->value('id');
        $this->assertNotNull($occurrenceId);
        $this->assertSame(0, DB::table('newsletter_deliveries')->where('newsletter_run_id', $occurrenceId)->count());
    }

    public function test_paused_recurrence_resumes_at_the_next_future_local_occurrence(): void
    {
        Carbon::setTestNow('2026-11-27 11:00:00');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        [$run] = $this->makeApprovedRun('resume');
        $this->post("/newsletter-runs/{$run}/recurrence", [
            'frequency' => 'daily', 'timezone' => 'America/Panama',
            'starts_at' => '2026-11-27T07:00', 'ends_on' => null,
        ])->assertRedirect();
        $id = (int) DB::table('newsletter_recurrences')->value('id');
        $this->post("/newsletter-recurrences/{$id}/pause")->assertRedirect();
        Carbon::setTestNow('2026-11-30 12:30:00');

        $this->post("/newsletter-recurrences/{$id}/resume")->assertRedirect();

        $this->assertSame('2026-12-01 12:00:00', DB::table('newsletter_recurrences')->where('id', $id)->value('next_run_at_utc'));
        $this->assertDatabaseHas('audit_logs', ['newsletter_run_id' => $run, 'action' => 'campaign.recurrence_resumed']);
    }

    public function test_monthly_recurrence_keeps_day_31_without_drifting_after_february(): void
    {
        Carbon::setTestNow('2027-01-30 12:00:00');
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        [$run] = $this->makeApprovedRun('monthly');
        $this->post("/newsletter-runs/{$run}/recurrence", [
            'frequency' => 'monthly', 'timezone' => 'America/Panama',
            'starts_at' => '2027-01-31T07:00', 'ends_on' => null,
        ])->assertRedirect();
        $recurrenceId = (int) DB::table('newsletter_recurrences')->value('id');
        Carbon::setTestNow('2027-01-31 12:00:00');
        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);
        $this->assertSame('2027-02-28 12:00:00', DB::table('newsletter_recurrences')->where('id', $recurrenceId)->value('next_run_at_utc'));
        Carbon::setTestNow('2027-02-28 12:00:00');
        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);
        $this->assertSame('2027-03-31 12:00:00', DB::table('newsletter_recurrences')->where('id', $recurrenceId)->value('next_run_at_utc'));
    }

    public function test_end_date_finishes_recurrence_without_labeling_it_paused(): void
    {
        Carbon::setTestNow('2026-11-27 11:00:00');
        Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        [$run] = $this->makeApprovedRun('ends');
        $this->post("/newsletter-runs/{$run}/recurrence", [
            'frequency' => 'daily', 'timezone' => 'America/Panama',
            'starts_at' => '2026-11-27T07:00', 'ends_on' => '2026-11-27',
        ])->assertRedirect()->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-11-27 12:00:00');

        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);

        $recurrence = DB::table('newsletter_recurrences')->first();
        $this->assertNotNull($recurrence->finished_at);
        $this->assertNull($recurrence->paused_at);
        $this->post("/newsletter-recurrences/{$recurrence->id}/pause")->assertSessionHasErrors('recurrence');
        $this->artisan('newsletters:dispatch-recurrences')->assertExitCode(0);
        $this->assertSame(1, DB::table('newsletter_runs')->where('recurrence_id', $recurrence->id)->count());
    }

    /** @return array{int, int, int} */
    private function makeApprovedRun(string $name): array
    {
        $list = DB::table('lists')->insertGetId(['name' => $name]);
        $segment = DB::table('segments')->insertGetId(['name' => $name]);
        $version = DB::table('segment_versions')->insertGetId([
            'list_id' => $list, 'segment_id' => $segment, 'operator' => 'all', 'version' => 1, 'rules' => '[]', 'created_at' => now(),
        ]);
        $email = "{$name}@example.test";
        $contact = Contact::create(['email' => $email, 'email_key' => $email]);
        DB::table('subscriptions')->insert(['list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email, 'status' => 'subscribed']);
        $newsletter = DB::table('newsletters')->insertGetId([
            'name' => $name, 'subject' => 'Asunto', 'heading' => 'Hola', 'body' => 'Texto',
            'segment_version_id' => $version, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $run = DB::table('newsletter_runs')->insertGetId([
            'newsletter_id' => $newsletter, 'segment_version_id' => $version, 'status' => 'approved',
            'content' => json_encode(['subject' => 'Asunto', 'heading' => 'Hola', 'body' => 'Texto', 'link' => null]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = Str::random(64);
        DB::table('newsletter_deliveries')->insert([
            'newsletter_run_id' => $run, 'contact_id' => $contact->id, 'email_key' => $email, 'status' => 'pending',
            'unsubscribe_token_hash' => hash('sha256', $token), 'unsubscribe_token_encrypted' => Crypt::encryptString($token),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$run, (int) $contact->id, $list];
    }
}
