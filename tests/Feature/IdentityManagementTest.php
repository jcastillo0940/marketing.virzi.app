<?php

namespace Tests\Feature;

use App\Domain\Identity\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IdentityManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_users_cannot_authenticate_with_valid_credentials(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_existing_session_for_inactive_user_is_invalidated(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $response = $this->actingAs($user)->get('/dashboard');
        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_active_unverified_user_can_reach_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_can_search_users_and_receives_only_safe_directory_props(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $match = User::factory()->create(['name' => 'Marketing One', 'email' => 'marketing.one@example.test']);
        User::factory()->create(['name' => 'Analyst Two', 'email' => 'analyst.two@example.test']);

        $this->actingAs($admin)->get('/users?q=MARKETING')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users')
                ->where('filters.q', 'MARKETING')
                ->has('users.data', 1)
                ->where('users.data.0.id', $match->id)
                ->where('users.data.0.is_active', true)
                ->where('users.data.0.email_verified_at', $match->email_verified_at?->toISOString())
                ->has('roles', 5)
                ->missing('users.data.0.password')
                ->missing('users.data.0.two_factor_secret'));
    }

    public function test_non_admin_cannot_view_user_directory(): void
    {
        $user = User::factory()->create(['role' => Role::Analyst]);

        $this->actingAs($user)->get('/users')->assertForbidden();
    }

    public function test_admin_can_invite_test_account_with_captured_notifications(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->post('/users', [
            'name' => 'New Teammate', 'email' => '  New.Teammate@Example.Test ', 'role' => 'marketing',
        ])->assertRedirect('/users')->assertSessionHas('success');

        $user = User::query()->where('email', 'new.teammate@example.test')->firstOrFail();
        $this->assertSame(Role::Marketing, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('audit_logs', ['subject_user_id' => $user->id, 'action' => 'identity.invited']);
    }

    public function test_local_invites_reject_non_test_email_domains(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->from('/users')->post('/users', [
            'name' => 'External', 'email' => 'person@example.com', 'role' => 'marketing',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'person@example.com']);
    }

    public function test_admin_cannot_suspend_or_demote_the_last_verified_admin(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $other = User::factory()->create(['role' => Role::Marketing]);
        $this->actingAs($other);

        $this->patch('/users/'.$admin->id.'/status', ['is_active' => false])->assertForbidden();
        $this->actingAs($admin)->patch('/users/'.$admin->id.'/status', ['is_active' => false])->assertUnprocessable();
        $this->actingAs($admin)->patch('/users/'.$admin->id, [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'analyst',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_email_change_clears_verification_and_revokes_remember_token(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => Role::Admin]);
        $member = User::factory()->create(['email' => 'member@example.test', 'role' => Role::Marketing]);
        $rememberToken = $member->getRememberToken();

        $this->actingAs($admin)->patch('/users/'.$member->id, [
            'name' => $member->name, 'email' => 'member.new@example.test', 'role' => 'marketing',
        ])->assertRedirect('/users')->assertSessionHas('success');

        $member->refresh();
        $this->assertSame('member.new@example.test', $member->email);
        $this->assertNull($member->email_verified_at);
        $this->assertNotSame($rememberToken, $member->getRememberToken());
        Notification::assertSentTo($member, VerifyEmail::class);
        Notification::assertSentTo($member, ResetPassword::class);
    }

    public function test_session_revocation_rotates_remember_token_and_audits_action(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $member = User::factory()->create(['role' => Role::Marketing]);
        $rememberToken = $member->getRememberToken();

        $this->actingAs($admin)->post('/users/'.$member->id.'/revoke-sessions')
            ->assertRedirect('/users')->assertSessionHas('success');

        $this->assertNotSame($rememberToken, $member->fresh()->getRememberToken());
        $this->assertDatabaseHas('audit_logs', ['subject_user_id' => $member->id, 'action' => 'identity.sessions_revoked']);
    }

    public function test_actor_cannot_change_their_own_role_or_active_state(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->patch('/users/'.$admin->id, [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'analyst',
        ])->assertUnprocessable();
        $this->patch('/users/'.$admin->id.'/status', ['is_active' => false])->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_throttled_password_link_keeps_invitation_pending_and_shows_warning(): void
    {
        Notification::fake();
        Password::shouldReceive('sendResetLink')->once()
            ->andReturn(PasswordBroker::RESET_THROTTLED);
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->post('/users', [
            'name' => 'Pending Invite', 'email' => 'pending.invite@example.test', 'role' => 'marketing',
        ])->assertRedirect('/users')->assertSessionHas('warning');

        $user = User::query()->where('email', 'pending.invite@example.test')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['subject_user_id' => $user->id, 'action' => 'identity.invited']);
    }
}
