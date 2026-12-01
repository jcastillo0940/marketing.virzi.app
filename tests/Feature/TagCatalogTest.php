<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_can_rename_archive_and_restore_a_tag_without_changing_contact_or_segment_references(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/tags', ['name' => '  Clientes   VIP  '])
            ->assertRedirect('/tags')->assertSessionHasNoErrors();

        $tag = DB::table('tags')->where('tag_key', 'clientes vip')->first();
        $this->assertNotNull($tag);
        $contact = Contact::create(['email' => 'vip@example.test', 'email_key' => 'vip@example.test']);
        DB::table('contact_tags')->insert(['contact_id' => $contact->id, 'tag_id' => $tag->id]);
        $list = DB::table('lists')->insertGetId(['name' => 'Lista VIP']);
        $segment = DB::table('segments')->insertGetId(['name' => 'VIP', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('segment_versions')->insert([
            'segment_id' => $segment, 'list_id' => $list, 'version' => 1, 'operator' => 'all',
            'rules' => json_encode(['type' => 'group', 'operator' => 'all', 'children' => [[
                'type' => 'rule', 'field' => 'tag', 'operator' => 'is', 'value' => $tag->id,
            ]]], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);

        $this->patch("/tags/{$tag->id}", ['name' => 'Clientes preferentes'])
            ->assertRedirect('/tags')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'tag_key' => 'clientes preferentes']);
        $this->assertDatabaseHas('contact_tags', ['contact_id' => $contact->id, 'tag_id' => $tag->id]);

        $this->post("/tags/{$tag->id}/archive")->assertRedirect('/tags?filter=archived');
        $this->assertDatabaseHas('tags', ['id' => $tag->id]);
        $this->assertDatabaseHas('contact_tags', ['contact_id' => $contact->id, 'tag_id' => $tag->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tag.archived', 'subject_type' => 'tag', 'subject_id' => $tag->id,
        ]);

        $this->post("/tags/{$tag->id}/restore")->assertRedirect('/tags');
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'archived_at' => null]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tag.restored', 'subject_type' => 'tag', 'subject_id' => $tag->id,
        ]);
    }

    public function test_tag_catalog_rejects_duplicate_names_and_branch_role_cannot_manage_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->post('/tags', ['name' => 'VIP'])->assertRedirect('/tags');
        $id = (int) DB::table('tags')->value('id');

        $this->from('/tags')->post('/tags', ['name' => ' vip '])->assertSessionHasErrors('name');
        $this->from('/tags')->patch("/tags/{$id}", ['name' => 'Another'])->assertSessionHasNoErrors();

        $this->actingAs(User::factory()->create(['role' => 'branch']))->get('/tags')->assertForbidden();
        $this->post('/tags', ['name' => 'Bloqueada'])->assertForbidden();

        $this->assertDatabaseCount('tags', 1);
    }

    public function test_tag_catalog_separates_active_and_archived_and_reports_usage(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $active = DB::table('tags')->insertGetId([
            'name' => 'Activo', 'tag_key' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $archived = DB::table('tags')->insertGetId([
            'name' => 'Archivado', 'tag_key' => 'archivado', 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $contact = Contact::create(['email' => 'catalog@example.test', 'email_key' => 'catalog@example.test']);
        DB::table('contact_tags')->insert(['contact_id' => $contact->id, 'tag_id' => $active]);
        $list = DB::table('lists')->insertGetId(['name' => 'Lista catálogo']);
        $segment = DB::table('segments')->insertGetId(['name' => 'Segmento activo', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('segment_versions')->insert([
            'segment_id' => $segment, 'list_id' => $list, 'version' => 1, 'operator' => 'all',
            'rules' => json_encode(['type' => 'group', 'operator' => 'all', 'children' => [[
                'type' => 'rule', 'field' => 'tag', 'operator' => 'is', 'value' => $active,
            ]]], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);

        $this->get('/tags')->assertInertia(fn ($page) => $page
            ->where('filter', 'active')
            ->where('tags.data.0.id', $active)
            ->where('tags.data.0.contacts_count', 1)
            ->where('tags.data.0.segment_versions_count', 1));
        $this->get('/tags?filter=archived')->assertInertia(fn ($page) => $page
            ->where('filter', 'archived')
            ->where('tags.data.0.id', $archived));
    }
}
