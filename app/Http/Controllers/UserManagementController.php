<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class UserManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $query = trim((string) $request->query('q', ''));
        $users = User::query()
            ->when($query !== '', fn ($builder) => $builder->where(function ($builder) use ($query): void {
                $builder->whereRaw('LOWER(name) LIKE ?', ['%'.Str::lower($query).'%'])
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%'.Str::lower($query).'%']);
            }))
            ->orderBy('id')
            ->paginate(25, ['id', 'name', 'email', 'email_verified_at', 'role', 'is_active'])
            ->withQueryString();

        return Inertia::render('Users', [
            'users' => $users,
            'filters' => ['q' => $query],
            'roles' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => [
                'label' => match ($role) {
                    Role::Admin => 'Administrador',
                    Role::Marketing => 'Marketing',
                    Role::Approver => 'Aprobador',
                    Role::Analyst => 'Analista',
                    Role::Branch => 'Sucursal',
                },
                'permissions' => collect(['identity.manage', 'contacts.manage', 'newsletter.edit', 'campaign.approve', 'campaign.send', 'reports.view'])
                    ->filter(fn (string $permission) => $role->allows($permission))->values(),
            ]])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $values = $this->validatedUser($request);
        $user = DB::transaction(function () use ($values, $request): User {
            $user = User::query()->create([
                ...$values,
                'password' => Hash::make(Str::random(64)),
                'is_active' => true,
                'email_verified_at' => null,
            ]);
            $this->audit($request, $user, 'identity.invited');

            return $user;
        });

        return $this->sendInvitation($user, 'Cuenta creada; la invitación quedó pendiente y puede reenviarse.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if ($request->user()?->is($user) && $request->input('role') !== $user->role->value) {
            abort(422, 'No puedes cambiar tu propio rol.');
        }
        $values = $this->validatedUser($request, $user);
        $emailChanged = $values['email'] !== $user->email;
        $roleChanged = $values['role'] !== $user->role;

        DB::transaction(function () use ($request, $user, $values, $emailChanged, $roleChanged): void {
            if ($emailChanged || ($roleChanged && $user->role === Role::Admin)) {
                $this->lockActiveVerifiedAdmins();
                $this->ensureAdminRemains($user, $emailChanged || $values['role'] !== Role::Admin);
            }
            $user->fill(['name' => $values['name'], 'email' => $values['email'], 'role' => $values['role']]);
            if ($emailChanged) {
                $user->email_verified_at = null;
            }
            $user->save();
            if ($emailChanged || $roleChanged) {
                $this->revoke($user);
            }
            $this->audit($request, $user, 'identity.updated');
        });

        return $emailChanged ? $this->sendInvitation($user, 'La cuenta se actualizó; la verificación quedó pendiente y puede reenviarse.')
            : to_route('users.index')->with('success', 'La cuenta se actualizó.');
    }

    public function setStatus(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()?->is($user), 422, 'No puedes cambiar el estado de tu propia cuenta.');
        $values = $request->validate(['is_active' => ['required', 'boolean']]);
        $active = (bool) $values['is_active'];

        DB::transaction(function () use ($request, $user, $active): void {
            if (! $active && $user->role === Role::Admin) {
                $this->lockActiveVerifiedAdmins();
                $this->ensureAdminRemains($user, true);
            }
            $user->is_active = $active;
            $user->save();
            if (! $active) {
                $this->revoke($user);
            }
            $this->audit($request, $user, $active ? 'identity.reactivated' : 'identity.suspended');
        });

        return to_route('users.index')->with('success', $active ? 'La cuenta se reactivó.' : 'La cuenta se suspendió y se revocaron sus sesiones.');
    }

    public function resendInvitation(Request $request, User $user): RedirectResponse
    {
        abort_if($user->email_verified_at !== null, 422, 'La cuenta ya verificó su correo.');

        return $this->sendInvitation($user, 'La invitación quedó pendiente y puede reenviarse.');
    }

    public function revokeSessions(Request $request, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $this->revoke($user);
            $this->audit($request, $user, 'identity.sessions_revoked');
        });

        return to_route('users.index')->with('success', 'Se revocaron las sesiones de la cuenta.');
    }

    /** @return array{name: string, email: string, role: Role} */
    private function validatedUser(Request $request, ?User $user = null): array
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
        $emailRules = ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)];
        if (app()->environment('local', 'testing')) {
            $emailRules[] = 'regex:/\.test\z/i';
        }

        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => $emailRules,
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        return ['name' => trim($values['name']), 'email' => $values['email'], 'role' => Role::from($values['role'])];
    }

    private function sendInvitation(User $user, string $warning): RedirectResponse
    {
        try {
            event(new Registered($user));
            $status = Password::sendResetLink(['email' => $user->email]);

            if ($status !== PasswordBroker::RESET_LINK_SENT) {
                return to_route('users.index')->with('warning', $warning);
            }

            return to_route('users.index')->with('success', 'Se enviaron enlaces de verificación y configuración de contraseña al correo de la cuenta.');
        } catch (Throwable) {
            return to_route('users.index')->with('warning', $warning);
        }
    }

    private function lockActiveVerifiedAdmins(): void
    {
        User::query()->where('role', Role::Admin->value)->where('is_active', true)
            ->whereNotNull('email_verified_at')->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function ensureAdminRemains(User $subject, bool $removing): void
    {
        if ($removing && $subject->is_active && $subject->email_verified_at !== null
            && $subject->role === Role::Admin
            && User::query()->where('role', Role::Admin->value)->where('is_active', true)
                ->whereNotNull('email_verified_at')->count() <= 1) {
            abort(422, 'Debe quedar al menos un administrador activo y verificado.');
        }
    }

    private function revoke(User $user): void
    {
        $user->setRememberToken(Str::random(60));
        $user->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    private function audit(Request $request, User $user, string $action): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'subject_user_id' => $user->id,
            'action' => $action,
            'created_at' => now(),
        ]);
    }
}
