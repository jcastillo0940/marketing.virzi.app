<?php

namespace App\Domain\Campaigns;

use App\Domain\Audience\SegmentRecipients;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use stdClass;

class NewsletterPreflight
{
    public function __construct(
        private SegmentRecipients $recipients,
        private AbTestAssignment $abAssignment,
    ) {}

    /**
     * @return array{
     *     can_approve_simulation: bool,
     *     can_send_real: bool,
     *     counts: array{eligible: int, synthetic_eligible: int},
     *     checks: list<array{key: string, label: string, status: 'ready'|'warning'|'blocked', detail: string}>
     * }
     */
    public function evaluate(stdClass $newsletter): array
    {
        $local = app()->environment('local', 'testing');
        $mailSettings = DB::table('organization_mail_settings')->where('id', 1)->first();
        $quota = config('campaigns.quota', []);
        $quotaReady = min([
            (int) ($quota['per_second'] ?? 0), (int) ($quota['per_minute'] ?? 0),
            (int) ($quota['per_day'] ?? 0), (int) ($quota['per_domain_second'] ?? 0),
            (int) ($quota['per_domain_minute'] ?? 0), (int) ($quota['per_domain_day'] ?? 0),
            (int) ($quota['max_concurrent'] ?? 0), (int) ($quota['lease_seconds'] ?? 0),
        ]) > 0;
        $smtpReady = app()->environment('production')
            && (bool) config('campaigns.live_send_enabled')
            && $mailSettings !== null
            && (bool) $mailSettings->smtp_enabled
            && filled($mailSettings->smtp_host)
            && filled($mailSettings->smtp_port)
            && filled($mailSettings->smtp_username)
            && filled($mailSettings->smtp_password_encrypted);
        $checks = [];
        $add = static function (string $key, string $label, PreflightState $status, string $detail) use (&$checks): void {
            $checks[] = ['key' => $key, 'label' => $label, 'status' => $status->value, 'detail' => $detail];
        };

        $mjmlReady = filled($newsletter->mjml_source ?? null)
            && filled($newsletter->compiled_html ?? null) && filled($newsletter->plain_text ?? null);
        $contentReady = filled($newsletter->subject) && ($mjmlReady
            || (filled($newsletter->heading) && filled($newsletter->body)));
        $add('content', 'Contenido', $contentReady ? PreflightState::Ready : PreflightState::Blocked, $contentReady
            ? ($mjmlReady ? 'Asunto y diseño MJML compilado por el servidor.' : 'Asunto, título y mensaje están completos.')
            : 'Completa el asunto, título y mensaje antes de aprobar.');

        $eligibleCount = 0;
        $syntheticCount = 0;
        $version = $newsletter->segment_version_id === null ? null
            : DB::table('segment_versions')->where('id', $newsletter->segment_version_id)->first();
        if ($version !== null) {
            $rules = json_decode($version->rules, true, flags: JSON_THROW_ON_ERROR);
            $audience = $this->recipients->forRules((int) $version->list_id, $version->operator, $rules);
            $eligibleCount = (clone $audience)->count();
            $syntheticCount = (clone $audience)->where('contacts.email_key', 'like', '%.test')->count();
        }

        $audienceReady = $local
            ? $syntheticCount >= 1 && $syntheticCount <= 100
            : $version !== null && $eligibleCount > 0;
        $audienceDetail = $version === null
            ? 'Asigna un segmento con consentimiento vigente.'
            : ($eligibleCount === 0
                ? 'No hay contactos elegibles con consentimiento vigente.'
                : ($local
                    ? ($syntheticCount === 0
                        ? 'La simulación requiere destinatarios sintéticos .test con consentimiento vigente.'
                        : ($syntheticCount > 100
                            ? 'La simulación local admite como máximo 100 destinatarios .test.'
                            : "{$syntheticCount} destinatario(s) .test elegible(s) con consentimiento vigente."))
                    : "{$eligibleCount} destinatario(s) elegible(s) con consentimiento vigente."));
        $add('audience', 'Audiencia y consentimiento', $audienceReady ? PreflightState::Ready : PreflightState::Blocked, $audienceDetail);

        $linkReady = $newsletter->link_url === null
            || (is_string($newsletter->link_url)
                && filter_var($newsletter->link_url, FILTER_VALIDATE_URL) !== false
                && parse_url($newsletter->link_url, PHP_URL_SCHEME) === 'https'
                && filled($newsletter->link_label));
        $add('links', 'Enlaces', $linkReady ? PreflightState::Ready : PreflightState::Blocked, $linkReady
            ? 'Los enlaces configurados usan HTTPS.'
            : 'Corrige el botón: requiere etiqueta y destino HTTPS válido.');

        $unsubscribeReady = Schema::hasColumn('newsletter_deliveries', 'unsubscribe_token_hash')
            && Route::has('unsubscribe.show') && Route::has('unsubscribe.store');
        $add('unsubscribe', 'Baja', $unsubscribeReady ? PreflightState::Ready : PreflightState::Blocked, $unsubscribeReady
            ? 'Cada mensaje incluye enlace visible y baja de un clic.'
            : 'Aplica migraciones para habilitar el enlace de baja.');

        $mailer = config('mail.default');
        $localTransportReady = ($local && app()->environment('testing') && $mailer === 'array')
            || ($local && app()->environment('local') && $mailer === 'mailpit'
                && config('mail.mailers.mailpit.transport') === 'smtp'
                && config('mail.mailers.mailpit.host') === 'mailpit'
                && (int) config('mail.mailers.mailpit.port') === 1025
                && ! config('mail.mailers.mailpit.url')
                && ! config('mail.mailers.mailpit.username')
                && ! config('mail.mailers.mailpit.password'));
        $transportReady = $localTransportReady || $smtpReady;
        $add('transport', 'Transporte', $transportReady ? PreflightState::Ready : PreflightState::Blocked, $transportReady
            ? ($smtpReady ? 'SMTP está configurado y habilitado; confirma las credenciales y la cuota con tu proveedor.' : (app()->environment('testing') ? 'La ejecución usa transporte aislado en memoria.' : 'El mensaje se captura únicamente en Mailpit local.'))
            : 'Completa las credenciales SMTP y activa el interruptor de producción para enviar fuera del entorno local.');

        $productionStatus = PreflightState::Warning;
        $mailIdentity = $mailSettings;
        $identityConfigured = $mailIdentity !== null
            && filled($mailIdentity->sender_name)
            && filled($mailIdentity->sender_email);
        $add('sender', 'Identidad del remitente', $identityConfigured ? PreflightState::Ready : PreflightState::Blocked, $identityConfigured
            ? 'Se usará el nombre y correo de remitente configurados.'
            : 'Configura nombre y correo del remitente antes de aprobar.');
        $hasPreheader = filled($newsletter->preheader ?? null);
        $add('preheader', 'Preheader', $hasPreheader ? PreflightState::Ready : PreflightState::Warning, $hasPreheader
            ? 'El texto de vista previa está configurado y se incluye en la versión de texto.'
            : 'Es opcional; si se deja vacío, algunos clientes mostrarán el inicio del mensaje.');
        $postalConfigured = $mailIdentity !== null && filled($mailIdentity->postal_address);
        $add('postal_address', 'Dirección postal', $postalConfigured ? PreflightState::Ready : PreflightState::Blocked, $postalConfigured
            ? 'La dirección postal se incluirá en el pie del mensaje.'
            : 'Configura la dirección postal oficial antes de un envío real.');
        $add('authentication', 'Autenticación del dominio', PreflightState::Warning, 'Confirma SPF, DKIM y DMARC con tu proveedor antes de enviar para proteger la entregabilidad.');
        $add('quota', 'Cuota y límites', $smtpReady && $quotaReady ? PreflightState::Ready : PreflightState::Blocked, $smtpReady && $quotaReady
            ? 'Las cuotas de envío deben respetar el límite de tu proveedor SMTP.'
            : 'Configura SMTP para conocer y aplicar los límites de tu proveedor.');

        $abEnabled = (bool) ($newsletter->ab_enabled ?? false);
        $abReady = ! $abEnabled || $local;
        $abDetail = 'No se configuró una prueba A/B.';
        if ($abEnabled) {
            if (! $local) {
                $abDetail = 'Las pruebas A/B siguen disponibles solo en simulación. Desactívala para enviar esta campaña.';
            } else {
            try {
                $sampleSize = $this->abAssignment->testCohortSize($local ? $syntheticCount : $eligibleCount, (int) $newsletter->ab_test_percent);
                $abReady = $sampleSize < ($local ? $syntheticCount : $eligibleCount);
                $abDetail = $abReady
                    ? "{$sampleSize} destinatario(s) probarán A/B; el resto queda en espera."
                    : 'La audiencia debe reservar al menos un destinatario para recibir la variante ganadora.';
            } catch (\InvalidArgumentException) {
                $abDetail = 'La prueba A/B necesita al menos tres destinatarios elegibles para probar A/B y reservar una audiencia.';
            }
            }
        }
        $add('ab_sample', 'Muestra A/B', $abReady ? PreflightState::Ready : PreflightState::Blocked, $abDetail);

        $localReady = $local && collect($checks)->whereIn('key', ['content', 'audience', 'ab_sample', 'links', 'unsubscribe', 'transport'])
            ->every(fn (array $check): bool => $check['status'] === 'ready');
        $realReady = ! $local && $smtpReady && $quotaReady && $identityConfigured && $postalConfigured
            && collect($checks)->whereIn('key', ['content', 'audience', 'ab_sample', 'links', 'unsubscribe', 'transport', 'sender', 'postal_address'])
                ->every(fn (array $check): bool => $check['status'] === 'ready');

        return [
            'can_approve_simulation' => $localReady,
            'can_send_real' => $realReady,
            'counts' => ['eligible' => $eligibleCount, 'synthetic_eligible' => $syntheticCount],
            'checks' => $checks,
        ];
    }
}
