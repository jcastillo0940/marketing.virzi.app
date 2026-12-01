<?php

namespace App\Providers;

use App\Mail\RestrictedMailManager;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('mail.manager', fn ($manager, $app) => new RestrictedMailManager($app));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Gate::define('identity.manage', fn (User $user) => $user->allows('identity.manage'));
        Gate::define('contacts.view', fn (User $user) => $user->allows('contacts.view'));
        Gate::define('contacts.manage', fn (User $user) => $user->allows('contacts.manage'));
        Gate::define('newsletter.edit', fn (User $user) => $user->allows('newsletter.edit'));
        Gate::define('newsletter.view', fn (User $user) => $user->allows('newsletter.edit') || $user->allows('campaign.approve'));
        Gate::define('campaign.approve', fn (User $user) => $user->allows('campaign.approve'));
        Gate::define('campaign.send', fn (User $user) => $user->allows('campaign.send'));
        Gate::define('reports.view', fn (User $user) => $user->allows('reports.view'));
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                DB::table('audit_logs')->insert([
                    'actor_id' => $event->user->id,
                    'action' => 'identity.login',
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
