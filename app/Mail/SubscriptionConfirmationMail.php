<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SubscriptionConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $token, public readonly string $formName, public readonly ?string $preferencesUrl = null) {}

    public function build(): self
    {
        return $this->subject('Confirma tu suscripción')
            ->view('mail.subscription-confirmation', [
                'confirmationUrl' => route('subscribe.confirm.show', $this->token),
                'formName' => $this->formName,
                'preferencesUrl' => $this->preferencesUrl,
            ]);
    }
}
