<?php

use App\Domain\Automations\DispatchDueAutomations;
use App\Domain\Campaigns\NewsletterOutbox;
use App\Domain\Campaigns\NewsletterRecurrenceScheduler;
use App\Domain\Campaigns\PublishNewsletterOutbox;
use App\Domain\Campaigns\ResolveAbTests;
use App\Domain\Identity\Role;
use App\Jobs\ImportContacts;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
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

    $this->info('Administrador creado. Puedes activar TOTP en Seguridad.');

    return 0;
})->purpose('Crear un administrador de SC Marketing de forma interactiva');

Artisan::command('audience:record-consent
    {list : ID de la lista}
    {--tag=* : Nombre exacto de una etiqueta; incluye contactos con cualquiera de ellas}
    {--all : Incluye todos los contactos}
    {--source= : Origen del consentimiento}
    {--evidence= : Evidencia verificable del consentimiento}
    {--notice= : Versión del aviso de privacidad o términos}
    {--actor= : Correo del usuario que autoriza el registro}
    {--dry-run : Solo cuenta, no escribe}', function (): int {
    $list = DB::table('lists')->where('id', (int) $this->argument('list'))->first();
    $tags = array_values(array_filter((array) $this->option('tag')));
    $input = [
        'source' => trim((string) $this->option('source')),
        'evidence' => trim((string) $this->option('evidence')),
        'notice' => trim((string) $this->option('notice')),
    ];
    $validator = Validator::make($input, [
        'source' => ['required', 'string', 'max:120'],
        'evidence' => ['required', 'string', 'min:20', 'max:2000'],
        'notice' => ['required', 'string', 'max:40'],
    ]);
    if ($list === null || $validator->fails() || ($tags === [] && ! $this->option('all'))) {
        $this->error($list === null ? 'La lista no existe.' : ($validator->errors()->first() ?: 'Indica --tag o --all.'));

        return 1;
    }
    $actorId = $this->option('actor') === null ? null
        : DB::table('users')->where('email', Str::lower((string) $this->option('actor')))->value('id');
    if ($this->option('actor') !== null && $actorId === null) {
        $this->error('No existe un usuario con ese correo.');

        return 1;
    }

    $query = DB::table('contacts')
        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('suppression_entries')->whereColumn('suppression_entries.email_key', 'contacts.email_key'))
        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('subscriptions')->whereColumn('subscriptions.contact_id', 'contacts.id')
            ->where('subscriptions.list_id', $list->id)->whereIn('subscriptions.status', ['subscribed', 'unsubscribed']));
    if ($tags !== []) {
        $tagIds = DB::table('tags')->whereIn('name', $tags)->whereNull('archived_at')->pluck('id');
        if ($tagIds->count() !== count(array_unique($tags))) {
            $this->error('Alguna etiqueta no existe o está archivada.');

            return 1;
        }
        $query->whereExists(fn ($q) => $q->selectRaw('1')->from('contact_tags')->whereColumn('contact_tags.contact_id', 'contacts.id')->whereIn('contact_tags.tag_id', $tagIds));
    }

    $total = (clone $query)->count();
    $this->info("{$total} contacto(s) recibirán consentimiento en «{$list->name}». Se omiten bajas y supresiones.");
    if ($this->option('dry-run') || $total === 0) {
        return 0;
    }

    $recorded = 0;
    $query->orderBy('contacts.id')->select(['contacts.id', 'contacts.email_key'])->chunkById(500, function ($contacts) use ($list, $input, $actorId, &$recorded): void {
        DB::transaction(function () use ($contacts, $list, $input, $actorId, &$recorded): void {
            $time = now();
            DB::table('subscriptions')->upsert($contacts->map(fn ($c) => [
                'list_id' => $list->id, 'contact_id' => $c->id, 'email_key' => $c->email_key,
                'status' => 'subscribed', 'created_at' => $time, 'updated_at' => $time,
            ])->all(), ['list_id', 'contact_id'], ['email_key', 'status', 'updated_at']);
            DB::table('contact_consents')->insert($contacts->map(fn ($c) => [
                'list_id' => $list->id, 'contact_id' => $c->id, 'actor_id' => $actorId, 'email_key' => $c->email_key,
                'status' => 'subscribed', 'source' => $input['source'], 'evidence' => $input['evidence'],
                'notice_version' => $input['notice'], 'created_at' => $time,
            ])->all());
            $recorded += $contacts->count();
        });
    }, 'contacts.id', 'id');

    DB::table('audit_logs')->insert(['actor_id' => $actorId, 'action' => 'audience.bulk_consent_recorded', 'created_at' => now()]);
    $this->info("Consentimiento registrado para {$recorded} contacto(s).");

    return 0;
})->purpose('Registrar en bloque un consentimiento documentado para contactos de una lista');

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

Artisan::command('newsletters:dispatch-scheduled', function (NewsletterOutbox $outbox, PublishNewsletterOutbox $publisher): int {
    if (! app()->environment('local', 'testing', 'production')) {
        return 0;
    }

    foreach (DB::table('newsletter_runs')->where('status', 'scheduled')
        ->whereNotNull('scheduled_at_utc')->where('scheduled_at_utc', '<=', now('UTC'))
        ->orderBy('id')->lazyById() as $candidate) {
        DB::transaction(function () use ($candidate, $outbox): void {
            $run = DB::table('newsletter_runs')->where('id', $candidate->id)->lockForUpdate()->first();
            if ($run === null || $run->status !== 'scheduled' || $run->scheduled_at_utc === null
                || Carbon::parse($run->scheduled_at_utc, 'UTC')->isAfter(now('UTC'))) {
                return;
            }

            $content = json_decode($run->content, true, flags: JSON_THROW_ON_ERROR);
            $updates = ['status' => 'queued', 'updated_at' => now()];
            if (isset($content['ab_test']) && $run->ab_test_started_at === null) {
                $updates += [
                    'experiment_status' => 'testing', 'ab_test_started_at' => now('UTC'),
                    'ab_test_ends_at' => now('UTC')->addMinutes((int) $content['ab_test']['duration_minutes']),
                ];
            }
            DB::table('newsletter_runs')->where('id', $run->id)->update($updates);
            $outbox->enqueueRun((int) $run->id);
            DB::table('audit_logs')->insert([
                'actor_id' => null,
                'newsletter_run_id' => $run->id,
                'action' => 'campaign.schedule_due',
                'created_at' => now(),
            ]);

        });
    }

    $publisher->dispatchDue();

    return 0;
})->purpose('Encolar ejecuciones locales de newsletters cuando llega su hora UTC');

Schedule::command('newsletters:dispatch-scheduled')->everyMinute()->onOneServer();

Artisan::command('newsletters:dispatch-outbox', function (PublishNewsletterOutbox $publisher): int {
    $count = $publisher->dispatchDue();
    $this->info("{$count} trabajo(s) de newsletter publicados.");

    return 0;
})->purpose('Publicar y recuperar intenciones durables de newsletters en la cola');

Schedule::command('newsletters:dispatch-outbox')->everyMinute()->onOneServer();

Artisan::command('newsletters:resolve-ab-tests', function (ResolveAbTests $resolver): int {
    $count = $resolver->resolveDue();
    $this->info("{$count} experimento(s) A/B resuelto(s).");

    return 0;
})->purpose('Resolver ventanas A/B vencidas y liberar sus audiencias restantes');
Schedule::command('newsletters:resolve-ab-tests')->everyMinute()->onOneServer();

Artisan::command('newsletters:dispatch-recurrences', function (
    NewsletterRecurrenceScheduler $recurrences,
    PublishNewsletterOutbox $publisher,
): int {
    $count = $recurrences->dispatchDue();
    $publisher->dispatchDue();
    $this->info("{$count} ocurrencia(s) recurrente(s) generada(s).");

    return 0;
})->purpose('Generar ocurrencias locales recurrentes con audiencia y consentimiento vigentes');
Schedule::command('newsletters:dispatch-recurrences')->everyMinute()->onOneServer();

Artisan::command('imports:recover', function (): int {
    $cutoff = now()->subMinutes(5);
    $recovered = 0;
    foreach (DB::table('imports')->whereIn('status', ['queued', 'processing'])
        ->where('updated_at', '<', $cutoff)->orderBy('id')->limit(100)->get(['id']) as $candidate) {
        $claimed = DB::table('imports')->where('id', $candidate->id)
            ->whereIn('status', ['queued', 'processing'])->where('updated_at', '<', $cutoff)
            ->update(['updated_at' => now()]);
        if ($claimed === 1) {
            ImportContacts::dispatch((int) $candidate->id)->afterCommit();
            $recovered++;
        }
    }

    $this->info("{$recovered} importación(es) recuperada(s).");

    return 0;
})->purpose('Recuperar importaciones encoladas o detenidas tras una caída del worker');

Schedule::command('imports:recover')->everyMinute()->onOneServer();

Artisan::command('imports:expire', function (): int {
    $expired = DB::table('imports')->whereIn('status', ['mapping', 'preview', 'failed'])
        ->where('updated_at', '<', now()->subDay())
        ->update(['status' => 'expired', 'rows' => null, 'headers' => null, 'mapping' => null, 'updated_at' => now()]);
    $this->info("{$expired} importación(es) vencidas y datos temporales eliminados.");

    return 0;
})->purpose('Eliminar datos temporales de previsualizaciones de importación vencidas');

Schedule::command('imports:expire')->hourly()->onOneServer();

Artisan::command('automations:dispatch-due', function (DispatchDueAutomations $automations): int {
    $count = $automations->dispatch();
    $this->info("{$count} ejecución(es) de automatización publicadas.");

    return 0;
})->purpose('Despertar automatizaciones vencidas y recuperar trabajos abandonados');

Schedule::command('automations:dispatch-due')->everyMinute()->onOneServer();
