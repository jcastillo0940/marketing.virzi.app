<?php

use App\Domain\Identity\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('identity:create-admin', function (): int {
    $input = [
        'name' => trim((string) $this->ask('Nombre')),
        'email' => Str::lower(trim((string) $this->ask('Correo de administrador'))),
        'password' => (string) $this->secret('Contraseña'),
        'password_confirmation' => (string) $this->secret('Confirma la contraseña'),
    ];

    $validator = Validator::make($input, [
        'name' => ['required', 'string', 'max:120'],
        'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        'password' => ['required', 'confirmed', 'max:72', Password::min(12)],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    DB::transaction(function () use ($input): void {
        $user = new User(collect($input)->except('password_confirmation')->all());
        $user->role = Role::Admin;
        $user->email_verified_at = now();
        $user->save();

        DB::table('audit_logs')->insert([
            'actor_id' => $user->id,
            'action' => 'identity.bootstrap_admin',
            'created_at' => now(),
        ]);
    });

    $this->info('Administrador creado. Configura TOTP al iniciar sesión.');

    return 0;
})->purpose('Crear un administrador de SC Marketing de forma interactiva');

Artisan::command('identity:revoke-sessions {user : ID de la cuenta}', function (): int {
    $user = User::query()->find($this->argument('user'));

    if (! $user instanceof User) {
        $this->error('No se encontró la cuenta.');

        return 1;
    }

    DB::transaction(function () use ($user): void {
        $user->setRememberToken(Str::random(60));
        $user->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();

        DB::table('audit_logs')->insert([
            'subject_user_id' => $user->id,
            'action' => 'identity.revoke_sessions',
            'created_at' => now(),
        ]);
    });

    $this->info('Sesiones revocadas.');

    return 0;
})->purpose('Revocar las sesiones de una cuenta mediante su ID');
