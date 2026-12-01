<?php

namespace App\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use LogicException;

class RestrictedMailManager extends MailManager
{
    public function mailer($name = null): Mailer
    {
        $name ??= $this->getDefaultDriver();

        if (in_array($name, ['array', 'log'], true)) {
            return parent::mailer($name);
        }

        if ($this->app->environment('local') && $name === 'mailpit'
            && config('mail.mailers.mailpit.transport') === 'smtp'
            && config('mail.mailers.mailpit.host') === 'mailpit'
            && (int) config('mail.mailers.mailpit.port') === 1025) {
            return parent::mailer($name);
        }

        if ($this->app->environment('local') && $name === 'smtp'
            && config('mail.mailers.smtp.transport') === 'smtp'
            && config('mail.mailers.smtp.host') === 'mailpit'
            && (int) config('mail.mailers.smtp.port') === 1025
            && ! config('mail.mailers.smtp.url')
            && ! config('mail.mailers.smtp.username')
            && ! config('mail.mailers.smtp.password')) {
            return parent::mailer($name);
        }

        if ($this->app->environment('production') && $name === 'smtp'
            && config('campaigns.live_send_enabled')) {
            $settings = DB::table('organization_mail_settings')->where('id', 1)->first();
            if ($settings === null || ! (bool) $settings->smtp_enabled
                || blank($settings->smtp_host) || blank($settings->smtp_port)
                || blank($settings->smtp_username) || blank($settings->smtp_password_encrypted)) {
                throw new LogicException('El transporte SMTP de campañas no está configurado y habilitado.');
            }

            try {
                $password = Crypt::decryptString($settings->smtp_password_encrypted);
            } catch (\Throwable) {
                throw new LogicException('La credencial SMTP guardada no se pudo descifrar.');
            }

            $senderDomain = strtolower((string) substr(strrchr((string) $settings->sender_email, '@') ?: '', 1));
            config([
                'mail.mailers.smtp' => [
                    'transport' => 'smtp',
                    'scheme' => match ($settings->smtp_encryption) {
                        'ssl' => 'smtps',
                        'tls' => 'smtp',
                        default => null,
                    },
                    'host' => $settings->smtp_host,
                    'port' => (int) $settings->smtp_port,
                    'username' => $settings->smtp_username,
                    'password' => $password,
                    'timeout' => 20,
                    'local_domain' => $senderDomain ?: parse_url((string) config('app.url'), PHP_URL_HOST),
                ],
                'mail.from.address' => $settings->sender_email,
                'mail.from.name' => $settings->sender_name,
            ]);
            $this->purge($name);

            return parent::mailer($name);
        }

        throw new LogicException('El transporte de correo solicitado está deshabilitado.');
    }
}
