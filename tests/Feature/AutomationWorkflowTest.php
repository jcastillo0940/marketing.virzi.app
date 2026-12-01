<?php

namespace Tests\Feature;

use App\Domain\Automations\AutomationEngine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutomationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_can_create_publish_and_revise_a_versioned_automation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/automations')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Automations'));

        $definition = [
            ['type' => 'wait', 'minutes' => 5],
            ['type' => 'condition', 'field' => 'gender', 'operator' => 'equals', 'value' => 'female', 'yes' => 2, 'no' => 3],
            ['type' => 'add_tag', 'tag_id' => 1],
            ['type' => 'end'],
        ];
        DB::table('tags')->insert(['name' => 'Bienvenida', 'tag_key' => 'bienvenida', 'created_at' => now(), 'updated_at' => now()]);

        $this->post('/automations', ['name' => 'Bienvenida', 'trigger_type' => 'consent_confirmed', 'definition' => $definition])
            ->assertRedirect()->assertSessionHasNoErrors();
        $automationId = (int) DB::table('automations')->value('id');
        $this->post("/automations/{$automationId}/publish")->assertRedirect();
        $this->assertDatabaseHas('automation_versions', ['automation_id' => $automationId, 'version' => 1]);

        $versionOneDefinition = json_encode($definition, JSON_THROW_ON_ERROR);
        $definition[0]['minutes'] = 10;
        $this->patch("/automations/{$automationId}", ['name' => 'Bienvenida v2', 'trigger_type' => 'consent_confirmed', 'definition' => $definition])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('automation_versions', [
            'automation_id' => $automationId, 'version' => 1, 'definition' => $versionOneDefinition,
        ]);
    }

    public function test_invalid_graph_and_send_action_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->from('/automations')->post('/automations', [
            'name' => 'Flujo inválido', 'trigger_type' => 'tag_added',
            'definition' => [['type' => 'condition', 'field' => 'password', 'operator' => 'equals', 'value' => 'x', 'yes' => 99, 'no' => 0]],
        ])->assertRedirect('/automations')->assertSessionHasErrors('definition.0');
        $this->from('/automations')->post('/automations', [
            'name' => 'Envío no conectado', 'trigger_type' => 'manual_test',
            'definition' => [['type' => 'send', 'newsletter_id' => 1], ['type' => 'end']],
        ])->assertRedirect('/automations')->assertSessionHasErrors('definition.0.type');
        $this->assertDatabaseCount('automations', 0);
    }

    public function test_branch_role_cannot_manage_automations(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'branch']));
        $this->get('/automations')->assertForbidden();
    }

    public function test_execution_waits_branches_adds_a_tag_and_finishes_once(): void
    {
        Carbon::setTestNow('2026-11-27 12:00:00');
        $tag = DB::table('tags')->insertGetId(['name' => 'Bienvenida', 'tag_key' => 'bienvenida', 'created_at' => now(), 'updated_at' => now()]);
        $contactId = $this->eligibleContact();
        $automationId = $this->publishedAutomation([
            ['type' => 'wait', 'minutes' => 1],
            ['type' => 'condition', 'field' => 'gender', 'operator' => 'equals', 'value' => 'female', 'yes' => 2, 'no' => 3],
            ['type' => 'add_tag', 'tag_id' => $tag],
            ['type' => 'end'],
        ]);
        $engine = app(AutomationEngine::class);

        $created = $engine->trigger('consent_confirmed', $contactId, 'confirmation:501');
        $this->assertCount(1, $created);
        $this->assertSame([], $engine->trigger('consent_confirmed', $contactId, 'confirmation:501'));

        $engine->process($created[0]);
        $this->assertDatabaseHas('automation_executions', ['id' => $created[0], 'status' => 'waiting']);
        Carbon::setTestNow(now()->addMinute());
        $engine->process($created[0]);
        $this->assertDatabaseHas('automation_executions', ['id' => $created[0], 'current_step' => 1]);
        $engine->process($created[0]);
        $this->assertDatabaseHas('automation_executions', ['id' => $created[0], 'current_step' => 2]);
        $engine->process($created[0]);
        $this->assertDatabaseHas('automation_executions', ['id' => $created[0], 'current_step' => 3]);
        $engine->process($created[0]);

        $this->assertDatabaseHas('contact_tags', ['contact_id' => $contactId, 'tag_id' => $tag]);
        $this->assertDatabaseHas('automation_executions', ['id' => $created[0], 'status' => 'completed']);
        $this->assertSame(4, DB::table('automation_step_executions')->where('automation_execution_id', $created[0])->count());
        Carbon::setTestNow();
    }

    public function test_contact_suppression_after_enrollment_skips_all_steps(): void
    {
        $tag = DB::table('tags')->insertGetId(['name' => 'No contactar', 'tag_key' => 'no-contactar', 'created_at' => now(), 'updated_at' => now()]);
        $contactId = $this->eligibleContact('stop@example.test');
        $this->publishedAutomation([['type' => 'add_tag', 'tag_id' => $tag], ['type' => 'end']]);
        $engine = app(AutomationEngine::class);
        $created = $engine->trigger('consent_confirmed', $contactId, 'confirmation:502');
        DB::table('suppression_entries')->insert(['email_key' => 'stop@example.test', 'reason' => 'unsubscribe', 'created_at' => now()]);

        $engine->process($created[0]);
        $this->assertDatabaseHas('automation_executions', ['id' => $created[0], 'status' => 'skipped', 'last_error_code' => 'contact_not_eligible']);
        $this->assertDatabaseMissing('contact_tags', ['contact_id' => $contactId, 'tag_id' => $tag]);
    }

    public function test_tag_added_event_only_enrolls_matching_published_automation(): void
    {
        $tag = DB::table('tags')->insertGetId(['name' => 'Interés', 'tag_key' => 'interes', 'created_at' => now(), 'updated_at' => now()]);
        $contactId = $this->eligibleContact();
        $this->publishedAutomation([['type' => 'end']], 'tag_added', ['tag_id' => $tag]);
        $engine = app(AutomationEngine::class);

        $this->assertSame([], $engine->trigger('tag_added', $contactId, 'tag-event:wrong', ['tag_id' => $tag + 1]));
        $ids = $engine->trigger('tag_added', $contactId, 'tag-event:match', ['tag_id' => $tag]);
        $this->assertCount(1, $ids);
        $this->assertSame([], $engine->trigger('tag_added', $contactId, 'tag-event:match', ['tag_id' => $tag]));
    }

    private function eligibleContact(string $email = 'flow@example.test'): int
    {
        $contactId = DB::table('contacts')->insertGetId([
            'email' => $email, 'email_key' => $email, 'gender' => 'female', 'archived' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $listId = DB::table('lists')->insertGetId(['name' => 'Automation list']);
        DB::table('subscriptions')->insert([
            'contact_id' => $contactId, 'list_id' => $listId, 'email_key' => $email,
            'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $contactId;
    }

    /** @param list<array<string, mixed>> $definition */
    private function publishedAutomation(array $definition, string $trigger = 'consent_confirmed', array $triggerConfig = []): int
    {
        $id = DB::table('automations')->insertGetId([
            'name' => 'Flow test', 'trigger_type' => $trigger,
            'trigger_config' => json_encode($triggerConfig, JSON_THROW_ON_ERROR),
            'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'status' => 'draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $versionId = DB::table('automation_versions')->insertGetId([
            'automation_id' => $id, 'version' => 1, 'trigger_type' => $trigger,
            'trigger_config' => json_encode($triggerConfig, JSON_THROW_ON_ERROR), 'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('automations')->where('id', $id)->update(['published_version' => 1, 'status' => 'published']);

        return $id;
    }
}
