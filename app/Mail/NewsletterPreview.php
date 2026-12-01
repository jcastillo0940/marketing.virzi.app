<?php

namespace App\Mail;

use App\Domain\Campaigns\TrackedLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\DB;
use stdClass;

class NewsletterPreview extends Mailable
{
    use Queueable;

    /**
     * @param  array{url: string, label: string}|null  $link
     * @param  array{url: string, label: string}|null  $trackedLink
     * @param  list<array<string, mixed>>|null  $contentBlocks
     */
    public function __construct(
        private string $headline,
        private string $heading,
        private string $body,
        private ?array $link,
        private ?string $unsubscribeUrl = null,
        private bool $simulation = false,
        private ?string $preheader = null,
        private ?string $trackingUrl = null,
        private ?array $trackedLink = null,
        private ?array $contentBlocks = null,
        private ?string $preferencesUrl = null,
        private ?string $compiledHtml = null,
        private ?string $plainText = null,
        private bool $test = false,
        private ?string $clickTrackingUrl = null,
    ) {
        $this->onQueue('mail');
    }

    public function envelope(): Envelope
    {
        $identity = $this->organizationIdentity();
        $envelope = new Envelope(
            from: filled($identity?->sender_email)
                ? new Address($identity->sender_email, $identity->sender_name)
                : null,
            replyTo: filled($identity?->reply_to_email)
                ? [new Address($identity->reply_to_email)]
                : [],
            subject: ($this->simulation ? '[SIMULACIÓN] ' : ($this->test ? '[PRUEBA] ' : '')).$this->headline,
        );
        if ($this->unsubscribeUrl !== null) {
            $url = $this->unsubscribeUrl;
            $envelope->using(function ($message) use ($url): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$url.'>');
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        }

        return $envelope;
    }

    public function content(): Content
    {
        $compiledHtml = $this->htmlWithFooter();

        return new Content(
            view: 'mail.newsletter',
            text: 'mail.newsletter-text',
            with: [
                'heading' => $this->heading, 'body' => $this->body, 'link' => $this->link,
                'unsubscribeUrl' => $this->unsubscribeUrl, 'simulation' => $this->simulation,
                'preheader' => $this->preheader,
                'postalAddress' => $this->organizationIdentity()?->postal_address,
                'trackingUrl' => $this->trackingUrl,
                'trackedLink' => $this->trackedLink,
                'contentBlocks' => $this->contentBlocks,
                'preferencesUrl' => $this->preferencesUrl,
                'compiledHtml' => $compiledHtml,
                'plainText' => $this->plainText,
            ],
        );
    }

    private function htmlWithFooter(): ?string
    {
        if ($this->compiledHtml === null) {
            return null;
        }

        $prefix = '';
        if ($this->preheader !== null && $this->preheader !== '') {
            $prefix .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">'.e($this->preheader).'</div>';
        }
        if ($this->simulation) {
            $prefix .= '<p style="font-family:Arial,sans-serif;color:#991b1b;font-size:12px;font-weight:bold">SIMULACIÓN DE NEWSLETTER</p>';
        }

        $footer = '';
        if ($this->unsubscribeUrl !== null) {
            $footer .= '<p style="margin:20px auto;max-width:600px;text-align:center;font:12px Arial,sans-serif;color:#57534e"><a href="'.e($this->unsubscribeUrl).'">Cancelar suscripción</a></p>';
        }
        if ($this->preferencesUrl !== null) {
            $footer .= '<p style="margin:12px auto;max-width:600px;text-align:center;font:12px Arial,sans-serif;color:#57534e"><a href="'.e($this->preferencesUrl).'">Gestionar preferencias</a></p>';
        }
        $postalAddress = $this->organizationIdentity()?->postal_address;
        if (filled($postalAddress)) {
            $footer .= '<p style="margin:12px auto;max-width:600px;text-align:center;font:12px Arial,sans-serif;color:#57534e">'.e($postalAddress).'</p>';
        }
        if ($this->trackingUrl !== null) {
            $footer .= '<img src="'.e($this->trackingUrl).'" width="1" height="1" alt="" style="width:1px;height:1px;opacity:0" />';
        }

        if (preg_match('/<body\b[^>]*>/i', $this->compiledHtml, $body, PREG_OFFSET_CAPTURE) !== 1
            || preg_match('/<\/body\s*>/i', $this->compiledHtml, $close, PREG_OFFSET_CAPTURE) !== 1) {
            throw new \UnexpectedValueException('Compiled MJML did not produce a document body.');
        }
        $compiledHtml = $this->clickTrackingUrl === null
            ? $this->compiledHtml
            : app(TrackedLinks::class)->rewrite($this->compiledHtml, $this->clickTrackingUrl);
        if ($compiledHtml !== $this->compiledHtml) {
            preg_match('/<body\b[^>]*>/i', $compiledHtml, $body, PREG_OFFSET_CAPTURE);
            preg_match('/<\/body\s*>/i', $compiledHtml, $close, PREG_OFFSET_CAPTURE);
        }
        $bodyEnd = $close[0][1];

        return substr($compiledHtml, 0, $body[0][1] + strlen($body[0][0]))
            .$prefix.substr($compiledHtml, $body[0][1] + strlen($body[0][0]), $bodyEnd - ($body[0][1] + strlen($body[0][0])))
            .$footer.substr($compiledHtml, $bodyEnd);
    }

    private function organizationIdentity(): ?stdClass
    {
        return DB::table('organization_mail_settings')->where('id', 1)->first();
    }
}
