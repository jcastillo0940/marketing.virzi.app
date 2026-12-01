<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Validation\ValidationException;

class OrganizationMailSettingsController extends Controller
{
    public function edit(): Response
    {
        $settings = DB::table('organization_mail_settings')->where('id', 1)->first([
            'sender_name', 'sender_email', 'reply_to_email', 'postal_address',
            'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username',
            'smtp_password_encrypted', 'smtp_enabled',
        ]);

        if ($settings !== null) {
            $settings->smtp_password_configured = filled($settings->smtp_password_encrypted);
            unset($settings->smtp_password_encrypted);
        }

        return Inertia::render('settings/MailIdentity', [
            'settings' => $settings ?? (object) [
                'sender_name' => null,
                'sender_email' => null,
                'reply_to_email' => null,
                'postal_address' => null,
                'smtp_host' => null,
                'smtp_port' => null,
                'smtp_encryption' => 'tls',
                'smtp_username' => null,
                'smtp_password_configured' => false,
                'smtp_enabled' => false,
            ],
            'liveSendEnabled' => (bool) config('campaigns.live_send_enabled'),
            'environment' => app()->environment(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'sender_name' => ['required', 'string', 'max:120', 'not_regex:/[\r\n]/'],
            'sender_email' => ['required', 'string', 'email', 'max:254'],
            'reply_to_email' => ['nullable', 'string', 'email', 'max:254'],
            'postal_address' => ['required', 'string', 'max:500'],
            'smtp_host' => ['nullable', 'string', 'max:255', 'regex:/\A(?=.{1,253}\z)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*\z/', 'required_with:smtp_port'],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535', 'required_with:smtp_host'],
            'smtp_encryption' => ['nullable', 'in:tls,ssl,none'],
            'smtp_username' => ['nullable', 'string', 'max:254', 'not_regex:/[\r\n]/'],
            'smtp_password' => ['nullable', 'string', 'max:500', 'not_regex:/[\r\n]/'],
            'clear_smtp_password' => ['sometimes', 'boolean'],
            'smtp_enabled' => ['required', 'boolean'],
        ]);

        $existing = DB::table('organization_mail_settings')->where('id', 1)->first([
            'smtp_password_encrypted',
        ]);
        $password = filled($values['smtp_password'] ?? null)
            ? Crypt::encryptString($values['smtp_password'])
            : ($values['clear_smtp_password'] ?? false ? null : $existing?->smtp_password_encrypted);

        if ($values['smtp_enabled'] && (
            blank($values['smtp_host'] ?? null)
            || blank($values['smtp_port'] ?? null)
            || blank($values['smtp_username'] ?? null)
            || blank($password)
        )) {
            throw ValidationException::withMessages([
                'smtp_enabled' => 'Completa servidor, puerto, usuario y contraseña antes de habilitar SMTP.',
            ]);
        }

        unset($values['smtp_password'], $values['clear_smtp_password']);

        DB::transaction(function () use ($request, $values, $password): void {
            DB::table('organization_mail_settings')->updateOrInsert(
                ['id' => 1],
                [
                    ...$values,
                    'smtp_password_encrypted' => $password,
                    'smtp_encryption' => $values['smtp_encryption'] ?? 'tls',
                    'smtp_enabled' => (bool) $values['smtp_enabled'],
                    'updated_by' => $request->user()?->getAuthIdentifier(),
                    'updated_at' => now(),
                ],
            );

            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'action' => 'mail_identity.updated',
                'subject_type' => 'organization_mail_settings',
                'subject_id' => 1,
                'created_at' => now(),
            ]);
        });

        return to_route('settings.mail-identity.edit');
    }
}
