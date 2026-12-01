<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SegmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_filters_a_list_and_global_suppression_takes_precedence(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Newsletter']);
        foreach (['visible' => 'female', 'blocked' => 'female', 'other' => 'male'] as $label => $gender) {
            $email = $label.'@example.test';
            $contact = Contact::create(['email' => $email, 'email_key' => $email, 'gender' => $gender]);
            DB::table('subscriptions')->insert(['list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email, 'status' => 'subscribed']);
        }
        DB::table('suppression_entries')->insert(['email_key' => 'blocked@example.test', 'reason' => 'manual', 'created_at' => now()]);
        $this->post('/segments', [
            'name' => 'Audiencia de prueba',
            'list_id' => $list,
            'operator' => 'all',
            'rules' => [['field' => 'gender', 'value' => 'female']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('segments')->value('id');

        $this->get("/segments/{$id}")->assertInertia(fn ($page) => $page
            ->component('Segments')
            ->where('recipients.total', 1)
            ->where('recipients.data.0.email', 'visible@example.test'));
        $this->assertDatabaseHas('segment_versions', ['segment_id' => $id, 'version' => 1]);
    }

    public function test_marketing_edits_segment_as_new_version_without_changing_a_newsletter_snapshot(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Versioned audience']);
        $rulesV1 = [
            'type' => 'group', 'operator' => 'all',
            'children' => [['type' => 'rule', 'field' => 'gender', 'operator' => 'is', 'value' => 'female']],
        ];
        $this->post('/segments', ['name' => 'Audience v1', 'list_id' => $list, 'rules' => $rulesV1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $segmentId = (int) DB::table('segments')->value('id');
        $versionOneId = (int) DB::table('segment_versions')->where('segment_id', $segmentId)->value('id');
        DB::table('newsletters')->insert([
            'author_id' => auth()->id(), 'segment_version_id' => $versionOneId,
            'name' => 'Newsletter fijada', 'subject' => 'Asunto', 'heading' => 'Título', 'body' => 'Cuerpo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get("/segments/{$segmentId}")->assertInertia(fn ($page) => $page
            ->where('selected.version', 1)
            ->where('selected.list_id', $list)
            ->where('selected.rules.children.0.value', 'female'));

        $rulesV2 = [
            'type' => 'group', 'operator' => 'all',
            'children' => [['type' => 'rule', 'field' => 'gender', 'operator' => 'is', 'value' => 'male']],
        ];
        $this->patch("/segments/{$segmentId}", [
            'name' => 'Audience final', 'list_id' => $list, 'rules' => $rulesV2,
        ])->assertRedirect("/segments/{$segmentId}")->assertSessionHasNoErrors();

        $this->assertDatabaseHas('segments', ['id' => $segmentId, 'name' => 'Audience final']);
        $this->assertDatabaseHas('segment_versions', ['segment_id' => $segmentId, 'version' => 1, 'id' => $versionOneId]);
        $this->assertDatabaseHas('segment_versions', ['segment_id' => $segmentId, 'version' => 2, 'list_id' => $list]);
        $this->assertDatabaseHas('newsletters', ['name' => 'Newsletter fijada', 'segment_version_id' => $versionOneId]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => auth()->id(), 'action' => 'segment.version_created',
            'subject_type' => 'segment', 'subject_id' => $segmentId,
        ]);
    }

    public function test_branch_user_cannot_edit_a_saved_segment(): void
    {
        $list = DB::table('lists')->insertGetId(['name' => 'Scoped audience']);
        $segment = DB::table('segments')->insertGetId(['name' => 'Fixed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('segment_versions')->insert([
            'segment_id' => $segment, 'list_id' => $list, 'version' => 1, 'operator' => 'all',
            'rules' => json_encode(['type' => 'group', 'operator' => 'all', 'children' => [
                ['type' => 'rule', 'field' => 'gender', 'operator' => 'is', 'value' => 'female'],
            ]], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);

        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->patch("/segments/{$segment}", ['name' => 'Changed', 'list_id' => $list, 'rules' => []])
            ->assertForbidden();
        $this->assertDatabaseCount('segment_versions', 1);
    }

    public function test_undefined_rules_and_unscoped_access_are_rejected(): void
    {
        $list = DB::table('lists')->insertGetId(['name' => 'Newsletter']);
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/segments', ['name' => 'QA', 'list_id' => $list, 'operator' => 'all', 'rules' => [['field' => 'invalid', 'value' => 2]]])
            ->assertSessionHasErrors('rules.0.field');
        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->get('/segments')->assertForbidden();
    }

    public function test_nested_and_or_groups_are_saved_and_evaluated_with_precedence(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Nested Newsletter']);
        $branches = [];
        foreach (['NORTE', 'CENTRO', 'SUR'] as $code) {
            $branches[] = DB::table('branches')->insertGetId([
                'code' => $code, 'name' => $code, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $matching = [];
        foreach ([
            ['female', $branches[0]],
            ['female', $branches[1]],
            ['female', $branches[2]],
            ['male', $branches[0]],
        ] as $index => [$gender, $branch]) {
            $email = "nested{$index}@example.test";
            $contact = Contact::create(['email' => $email, 'email_key' => $email, 'gender' => $gender]);
            DB::table('contact_branches')->insert(['contact_id' => $contact->id, 'branch_id' => $branch]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($gender === 'female' && in_array($branch, [$branches[0], $branches[1]], true)) {
                $matching[] = $email;
            }
        }

        $response = $this->post('/segments', [
            'name' => 'Mujeres del norte o centro',
            'list_id' => $list,
            'rules' => [
                'type' => 'group',
                'operator' => 'all',
                'children' => [
                    ['type' => 'rule', 'field' => 'gender', 'operator' => 'is', 'value' => 'female'],
                    [
                        'type' => 'group',
                        'operator' => 'any',
                        'children' => [
                            ['type' => 'rule', 'field' => 'branch', 'operator' => 'is', 'value' => $branches[0]],
                            ['type' => 'rule', 'field' => 'branch', 'operator' => 'is', 'value' => $branches[1]],
                        ],
                    ],
                ],
            ],
        ])->assertRedirect();

        $segmentId = DB::table('segments')->value('id');
        $savedTree = json_decode((string) DB::table('segment_versions')->value('rules'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('group', $savedTree['type']);
        $this->assertSame('all', DB::table('segment_versions')->value('operator'));
        $this->get("/segments/{$segmentId}")->assertInertia(fn ($page) => $page
            ->where('recipients.total', 2)
            ->where('recipients.data.0.email', $matching[0])
            ->where('recipients.data.1.email', $matching[1]));
    }

    public function test_nested_segment_tree_rejects_unknown_fields_and_excessive_depth(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Validation List']);
        $invalidField = [
            'type' => 'group', 'operator' => 'all',
            'children' => [['type' => 'rule', 'field' => 'sql', 'operator' => 'is', 'value' => '1=1']],
        ];
        $this->from('/segments')->post('/segments', [
            'name' => 'Invalid Field', 'list_id' => $list, 'rules' => $invalidField,
        ])->assertSessionHasErrors('rules');

        $deep = ['type' => 'rule', 'field' => 'gender', 'operator' => 'is', 'value' => 'female'];
        for ($index = 0; $index < 5; $index++) {
            $deep = ['type' => 'group', 'operator' => 'all', 'children' => [$deep]];
        }
        $this->from('/segments')->post('/segments', [
            'name' => 'Too Deep', 'list_id' => $list, 'rules' => $deep,
        ])->assertSessionHasErrors('rules');
        $this->assertDatabaseCount('segments', 0);
    }

    public function test_negative_preferred_branch_operator_includes_contacts_without_a_preference(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Negative Rule List']);
        $branchOne = DB::table('branches')->insertGetId([
            'code' => 'NEG-1', 'name' => 'Sucursal uno', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $branchTwo = DB::table('branches')->insertGetId([
            'code' => 'NEG-2', 'name' => 'Sucursal dos', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['assigned-to-one@example.test', $branchOne],
            ['assigned-to-two@example.test', $branchTwo],
            ['no-preference@example.test', null],
        ] as [$email, $preferredBranch]) {
            $contact = Contact::create([
                'email' => $email, 'email_key' => $email, 'preferred_branch_id' => $preferredBranch,
            ]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->post('/segments', [
            'name' => 'Sin preferencia en sucursal uno',
            'list_id' => $list,
            'rules' => [
                'type' => 'group', 'operator' => 'all',
                'children' => [[
                    'type' => 'rule', 'field' => 'preferred_branch', 'operator' => 'is_not', 'value' => $branchOne,
                ]],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $segmentId = DB::table('segments')->value('id');
        $this->get("/segments/{$segmentId}")->assertInertia(fn ($page) => $page
            ->where('recipients.total', 2)
            ->where('recipients.data.0.email', 'assigned-to-two@example.test')
            ->where('recipients.data.1.email', 'no-preference@example.test'));
    }

    public function test_existing_flat_segment_versions_remain_readable(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Legacy List']);
        $segment = DB::table('segments')->insertGetId([
            'name' => 'Legacy Segment', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('segment_versions')->insert([
            'segment_id' => $segment,
            'list_id' => $list,
            'version' => 1,
            'operator' => 'all',
            'rules' => json_encode([['field' => 'gender', 'value' => 'female']], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        foreach ([['legacy-female@example.test', 'female'], ['legacy-male@example.test', 'male']] as [$email, $gender]) {
            $contact = Contact::create(['email' => $email, 'email_key' => $email, 'gender' => $gender]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->get("/segments/{$segment}")->assertInertia(fn ($page) => $page
            ->where('recipients.total', 1)
            ->where('recipients.data.0.email', 'legacy-female@example.test'));
    }

    public function test_province_type_and_origin_filters_work_inside_nested_groups(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Attribute Filters']);
        foreach ([
            ['company@example.test', 'Panamá', 'company', 'Web'],
            ['individual@example.test', 'Panamá', 'individual', 'Web'],
            ['other-origin@example.test', 'Panamá', 'company', 'Importación'],
            ['other-province@example.test', 'Veraguas', 'company', 'Web'],
        ] as [$email, $province, $type, $origin]) {
            $contact = Contact::create([
                'email' => $email,
                'email_key' => $email,
                'province' => $province,
                'contact_type' => $type,
                'origin' => $origin,
            ]);
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->post('/segments', [
            'name' => 'Empresas Panamá Web',
            'list_id' => $list,
            'rules' => [
                'type' => 'group', 'operator' => 'all', 'children' => [
                    ['type' => 'rule', 'field' => 'province', 'operator' => 'is', 'value' => 'Panamá'],
                    [
                        'type' => 'group', 'operator' => 'all', 'children' => [
                            ['type' => 'rule', 'field' => 'contact_type', 'operator' => 'is', 'value' => 'company'],
                            ['type' => 'rule', 'field' => 'origin', 'operator' => 'is', 'value' => 'Web'],
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $segmentId = DB::table('segments')->value('id');
        $this->get("/segments/{$segmentId}")->assertInertia(fn ($page) => $page
            ->where('recipients.total', 1)
            ->where('recipients.data.0.email', 'company@example.test'));
    }

    public function test_tag_filters_include_and_exclude_contacts_inside_nested_groups(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Tag audience']);
        $tag = DB::table('tags')->insertGetId([
            'name' => 'Clientes VIP', 'tag_key' => 'clientes vip', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([['vip@example.test', true], ['regular@example.test', false]] as [$email, $tagged]) {
            $contact = Contact::create(['email' => $email, 'email_key' => $email]);
            if ($tagged) {
                DB::table('contact_tags')->insert(['contact_id' => $contact->id, 'tag_id' => $tag]);
            }
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->post('/segments', [
            'name' => 'No VIP', 'list_id' => $list,
            'rules' => ['type' => 'group', 'operator' => 'all', 'children' => [[
                'type' => 'group', 'operator' => 'all', 'children' => [[
                    'type' => 'rule', 'field' => 'tag', 'operator' => 'is_not', 'value' => $tag,
                ]],
            ]]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $id = DB::table('segments')->value('id');
        $this->get("/segments/{$id}")->assertInertia(fn ($page) => $page
            ->where('recipients.total', 1)
            ->where('recipients.data.0.email', 'regular@example.test'));
    }

    public function test_tag_segment_rule_rejects_unknown_tag_ids(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Invalid tag audience']);

        $this->from('/segments')->post('/segments', [
            'name' => 'Unknown tag', 'list_id' => $list,
            'rules' => ['type' => 'group', 'operator' => 'all', 'children' => [[
                'type' => 'rule', 'field' => 'tag', 'operator' => 'is', 'value' => 999,
            ]]],
        ])->assertSessionHasErrors('rules');

        $this->assertDatabaseCount('segments', 0);
    }

    public function test_multi_tag_rules_match_any_or_all_and_never_include_suppressed_contacts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Multi tag audience']);
        $vip = DB::table('tags')->insertGetId([
            'name' => 'VIP', 'tag_key' => 'vip', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $new = DB::table('tags')->insertGetId([
            'name' => 'Nuevos', 'tag_key' => 'nuevos', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['only-vip@example.test', [$vip]],
            ['only-new@example.test', [$new]],
            ['both@example.test', [$vip, $new]],
            ['blocked@example.test', [$vip, $new]],
            ['neither@example.test', []],
        ] as [$email, $tagIds]) {
            $contact = Contact::create(['email' => $email, 'email_key' => $email]);
            foreach ($tagIds as $tagId) {
                DB::table('contact_tags')->insert(['contact_id' => $contact->id, 'tag_id' => $tagId]);
            }
            DB::table('subscriptions')->insert([
                'list_id' => $list, 'contact_id' => $contact->id, 'email_key' => $email,
                'status' => 'subscribed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('suppression_entries')->insert([
            'email_key' => 'blocked@example.test', 'reason' => 'manual', 'created_at' => now(),
        ]);

        foreach ([
            ['Any tag', 'has_any', ['only-vip@example.test', 'only-new@example.test', 'both@example.test']],
            ['All tags', 'has_all', ['both@example.test']],
        ] as [$name, $operator, $expected]) {
            $this->post('/segments', [
                'name' => $name, 'list_id' => $list,
                'rules' => ['type' => 'group', 'operator' => 'all', 'children' => [[
                    'type' => 'rule', 'field' => 'tag', 'operator' => $operator, 'value' => [$vip, $new],
                ]]],
            ])->assertRedirect()->assertSessionHasNoErrors();
            $id = (int) DB::table('segments')->where('name', $name)->value('id');
            $emails = $this->get("/segments/{$id}")->viewData('page')['props']['recipients']['data'];
            $this->assertSame($expected, array_column($emails, 'email'));
        }
    }

    public function test_multi_tag_rules_reject_empty_repeated_missing_and_archived_tag_ids(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Invalid multi tag']);
        $tag = DB::table('tags')->insertGetId([
            'name' => 'Active', 'tag_key' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[], [$tag, $tag], [$tag, 999]] as $index => $ids) {
            $this->from('/segments')->post('/segments', [
                'name' => 'Invalid set '.$index, 'list_id' => $list,
                'rules' => ['type' => 'group', 'operator' => 'all', 'children' => [[
                    'type' => 'rule', 'field' => 'tag', 'operator' => 'has_all', 'value' => $ids,
                ]]],
            ])->assertSessionHasErrors('rules');
        }

        $this->assertDatabaseCount('segments', 0);
    }

    public function test_archived_tags_are_hidden_from_new_segment_options_and_rejected_in_new_rules(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $list = DB::table('lists')->insertGetId(['name' => 'Active tag choices']);
        $archived = DB::table('tags')->insertGetId([
            'name' => 'Retirada', 'tag_key' => 'retirada', 'archived_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/segments')->assertInertia(fn ($page) => $page->where('tags', []));
        $this->from('/segments')->post('/segments', [
            'name' => 'Nueva regla archivada', 'list_id' => $list,
            'rules' => ['type' => 'group', 'operator' => 'all', 'children' => [[
                'type' => 'rule', 'field' => 'tag', 'operator' => 'is', 'value' => $archived,
            ]]],
        ])->assertSessionHasErrors('rules');
        $this->assertDatabaseCount('segments', 0);
    }
}
