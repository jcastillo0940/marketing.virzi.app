<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdentityCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_requires_confirmation_and_creates_an_audited_administrator(): void
    {
        $this->artisan('identity:create-admin')
            ->expectsQuestion('Nombre', 'Persona de prueba')
            ->expectsQuestion('Correo de administrador', 'ADMIN@EXAMPLE.TEST')
            ->expectsQuestion('Contraseña', 'test-only-password')
            ->expectsQuestion('Confirma la contraseña', 'test-only-password')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'admin@example.test', 'role' => 'admin']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.bootstrap_admin']);
    }

    public function test_session_revocation_clears_the_selected_accounts_sessions(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        DB::table('sessions')->insert([
            ['id' => 'test-session-a', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 1],
            ['id' => 'test-session-b', 'user_id' => $otherUser->id, 'payload' => '', 'last_activity' => 1],
        ]);

        $this->artisan('identity:revoke-sessions', ['user' => $user->id])->assertSuccessful();

        $this->assertDatabaseMissing('sessions', ['id' => 'test-session-a']);
        $this->assertDatabaseHas('sessions', ['id' => 'test-session-b']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'identity.revoke_sessions',
            'subject_user_id' => $user->id,
        ]);
    }
}
