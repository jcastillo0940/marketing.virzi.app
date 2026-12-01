<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_creates_a_contact_without_granting_consent(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $branch = Branch::create(['code' => 'QA', 'name' => 'Prueba']);
        $this->post('/contacts', [
            'email' => 'QA+TAG@example.test',
            'first_name' => 'Prueba',
            'branch_ids' => [$branch->id],
            'preferred_branch_id' => $branch->id,
        ])->assertRedirect('/contacts');

        $this->assertDatabaseHas('contacts', ['email_key' => 'qa+tag@example.test']);
        $this->assertDatabaseHas('contact_branches', ['branch_id' => $branch->id]);
    }

    public function test_branch_user_cannot_see_unassigned_contacts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $branch = Branch::create(['code' => 'QA', 'name' => 'Prueba']);
        $this->post('/contacts', ['email' => 'outside@example.test'])->assertRedirect('/contacts');
        $this->post('/contacts', ['email' => 'inside@example.test', 'branch_ids' => [$branch->id]])->assertRedirect('/contacts');

        $user = User::factory()->create(['role' => 'branch']);
        DB::table('user_branch_scopes')->insert(['user_id' => $user->id, 'branch_id' => $branch->id]);
        $this->actingAs($user)->get('/contacts')->assertInertia(fn ($page) => $page
            ->has('contacts.data', 1)
            ->where('contacts.data.0.email', 'inside@example.test'));
        $this->post('/contacts', ['email' => 'blocked@example.test'])->assertForbidden();
    }

    public function test_contact_attributes_are_persisted_and_shared_with_authorized_directory(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $this->post('/contacts', [
            'email' => 'attributes@example.test',
            'phone' => '+507 6000-1234',
            'date_of_birth' => '1990-05-12',
            'province' => 'Panamá',
            'contact_type' => 'company',
            'company' => 'Comercial de Prueba',
            'origin' => 'Formulario web',
        ])->assertRedirect('/contacts')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('contacts', [
            'email_key' => 'attributes@example.test',
            'phone' => '+507 6000-1234',
            'date_of_birth' => '1990-05-12',
            'province' => 'Panamá',
            'contact_type' => 'company',
            'company' => 'Comercial de Prueba',
            'origin' => 'Formulario web',
        ]);
        $this->get('/contacts')->assertInertia(fn ($page) => $page
            ->where('contacts.data.0.phone', '+507 6000-1234')
            ->where('contacts.data.0.province', 'Panamá')
            ->where('contacts.data.0.contact_type', 'company')
            ->where('contacts.data.0.company', 'Comercial de Prueba')
            ->where('contacts.data.0.origin', 'Formulario web'));
    }

    public function test_contact_rejects_invalid_type_and_future_birth_date(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']))
            ->from('/contacts')->post('/contacts', [
                'email' => 'invalid-attributes@example.test',
                'contact_type' => 'retailer',
                'date_of_birth' => now()->addDay()->toDateString(),
            ])->assertSessionHasErrors(['contact_type', 'date_of_birth']);

        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_marketing_can_assign_normalized_shared_tags_to_a_contact(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'marketing']));
        $this->post('/contacts', [
            'email' => 'tagged@example.test',
            'tags' => [' VIP ', 'Clientes frecuentes', 'vip'],
        ])->assertRedirect('/contacts')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tags', 2);
        $this->assertDatabaseHas('tags', ['tag_key' => 'vip', 'name' => 'VIP']);
        $this->get('/contacts')->assertInertia(fn ($page) => $page
            ->where('contacts.data.0.tags.0.tag_key', 'vip')
            ->where('contacts.data.0.tags.1.tag_key', 'clientes frecuentes')
            ->has('tagOptions', 2));

        $contactId = (int) DB::table('contacts')->where('email_key', 'tagged@example.test')->value('id');
        $this->patch("/contacts/{$contactId}", ['email' => 'tagged@example.test'])
            ->assertRedirect('/contacts')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contact_tags', 2);
    }

    public function test_branch_directory_does_not_expose_tags_or_tag_catalog(): void
    {
        $marketing = User::factory()->create(['role' => 'marketing']);
        $this->actingAs($marketing);
        $branch = Branch::create(['code' => 'TAG', 'name' => 'Sucursal etiquetas']);
        $this->post('/contacts', [
            'email' => 'scoped-tags@example.test', 'branch_ids' => [$branch->id], 'tags' => ['interno'],
        ])->assertRedirect('/contacts');
        $contact = DB::table('contacts')->where('email_key', 'scoped-tags@example.test')->first();

        $branchUser = User::factory()->create(['role' => 'branch']);
        DB::table('user_branch_scopes')->insert(['user_id' => $branchUser->id, 'branch_id' => $branch->id]);
        $this->actingAs($branchUser)->get('/contacts')->assertInertia(fn ($page) => $page
            ->missing('contacts.data.0.tags')
            ->where('tagOptions', []));
        $this->assertNotNull($contact);
    }

    public function test_archived_tags_are_not_offered_for_new_assignment_but_existing_contact_keeps_them(): void
    {
        $user = User::factory()->create(['role' => 'marketing']);
        $this->actingAs($user);
        $tag = DB::table('tags')->insertGetId([
            'name' => 'Archivo', 'tag_key' => 'archivo', 'archived_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $existing = Contact::create([
            'email' => 'legacy@example.test', 'email_key' => 'legacy@example.test',
        ]);
        DB::table('contact_tags')->insert(['contact_id' => $existing->id, 'tag_id' => $tag]);

        $this->get('/contacts')->assertInertia(fn ($page) => $page
            ->where('tagOptions', [])
            ->where('contacts.data.0.tags.0.archived_at', fn ($value) => $value !== null));
        $this->from('/contacts')->post('/contacts', [
            'email' => 'new@example.test', 'tags' => ['Archivo'],
        ])->assertSessionHasErrors('tags');
        $this->patch("/contacts/{$existing->id}", [
            'email' => 'legacy@example.test', 'tags' => ['Archivo'],
        ])->assertRedirect('/contacts')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('contact_tags', ['contact_id' => $existing->id, 'tag_id' => $tag]);
        $this->assertDatabaseCount('contacts', 1);
    }
}
