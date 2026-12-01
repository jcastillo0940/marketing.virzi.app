<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentityBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_is_closed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_administrator_can_access_the_panel_without_enrolling_in_totp(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->get('/users')->assertOk();
        $this->get('/branches')->assertOk();
    }

    public function test_analyst_cannot_list_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->get('/users')->assertForbidden();
    }

    public function test_local_mail_cannot_select_an_external_transport(): void
    {
        config(['mail.default' => 'ses', 'mail.mailers.smtp.host' => 'external.example.test']);

        $this->expectException(\LogicException::class);
        app('mail.manager')->mailer('ses');
    }
}
