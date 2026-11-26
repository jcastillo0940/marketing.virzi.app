<?php

namespace App\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\MailManager;
use LogicException;

class RestrictedMailManager extends MailManager
{
    public function mailer($name = null): Mailer
    {
        $name ??= $this->getDefaultDriver();

        if (in_array($name, ['array', 'log'], true)) {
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

        throw new LogicException('El transporte de correo solicitado está deshabilitado.');
    }
}
