<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BranchAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_deactivate_branch(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'admin',
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_confirmed_at' => now(),
        ]));

        $this->post('/branches', ['code' => 'qa-01', 'name' => 'Sucursal de prueba', 'active' => true])
            ->assertRedirect('/branches');
        $this->assertDatabaseHas('branches', ['code' => 'QA-01', 'active' => true]);

        $id = DB::table('branches')->where('code', 'QA-01')->value('id');
        $this->patch('/branches/'.$id, ['code' => 'QA-01', 'name' => 'Sucursal de prueba', 'active' => false])
            ->assertRedirect('/branches');
        $this->assertDatabaseHas('branches', ['id' => $id, 'active' => false]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'branch.updated']);
    }

    public function test_branch_role_cannot_create_a_branch(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'branch']))
            ->post('/branches', ['code' => 'QA-01', 'name' => 'Sucursal de prueba', 'active' => true])
            ->assertForbidden();
    }
}
