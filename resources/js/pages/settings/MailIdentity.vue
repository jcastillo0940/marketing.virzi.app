<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    settings: {
        sender_name: string | null;
        sender_email: string | null;
        reply_to_email: string | null;
        postal_address: string | null;
        smtp_host: string | null;
        smtp_port: number | null;
        smtp_encryption: 'tls' | 'ssl' | 'none' | null;
        smtp_username: string | null;
        smtp_password_configured: boolean;
        smtp_enabled: boolean;
    };
    liveSendEnabled: boolean;
    environment: string;
}>();

const form = useForm({
    sender_name: props.settings.sender_name ?? '',
    sender_email: props.settings.sender_email ?? '',
    reply_to_email: props.settings.reply_to_email ?? '',
    postal_address: props.settings.postal_address ?? '',
    smtp_host: props.settings.smtp_host ?? '',
    smtp_port: props.settings.smtp_port ?? null,
    smtp_encryption: props.settings.smtp_encryption ?? 'tls',
    smtp_username: props.settings.smtp_username ?? '',
    smtp_password: '',
    clear_smtp_password: false,
    smtp_enabled: Boolean(props.settings.smtp_enabled),
});
const saved = ref(false);

function save() {
    saved.value = false;
    form.patch('/settings/mail-identity', {
        preserveScroll: true,
        onSuccess: () => {
            saved.value = true;
            form.smtp_password = '';
            form.clear_smtp_password = false;
        },
    });
}
</script>

<template>
    <Head title="Identidad de correo" />
    <h1 class="sr-only">Identidad de correo</h1>

    <div class="space-y-7">
        <Heading
            variant="small"
            title="Identidad de correo"
            description="Configura cómo aparecerán el remitente y la dirección postal en los mensajes."
        />

        <div
            class="rounded-md border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
            role="note"
        >
            <p class="font-medium">
                Esto no verifica el dominio ni habilita envíos externos.
            </p>
            <p class="mt-1">
                Los correos de desarrollo y prueba siguen aislados en Mailpit.
                La verificación SPF, DKIM, DMARC y del proveedor se hará antes
                de cualquier envío real.
            </p>
        </div>

        <form class="space-y-6" @submit.prevent="save">
            <div class="grid gap-2">
                <Label for="sender_name">Nombre del remitente</Label>
                <Input
                    id="sender_name"
                    v-model="form.sender_name"
                    name="sender_name"
                    maxlength="120"
                    autocomplete="organization"
                    required
                    :aria-invalid="Boolean(form.errors.sender_name)"
                    aria-describedby="sender-name-error"
                />
                <InputError
                    id="sender-name-error"
                    :message="form.errors.sender_name"
                />
            </div>

            <div class="grid gap-2">
                <Label for="sender_email">Correo del remitente</Label>
                <Input
                    id="sender_email"
                    v-model="form.sender_email"
                    name="sender_email"
                    type="email"
                    maxlength="254"
                    autocomplete="email"
                    required
                    :aria-invalid="Boolean(form.errors.sender_email)"
                    aria-describedby="sender-email-error"
                />
                <InputError
                    id="sender-email-error"
                    :message="form.errors.sender_email"
                />
            </div>

            <div class="grid gap-2">
                <Label for="reply_to_email">Correo para respuestas</Label>
                <Input
                    id="reply_to_email"
                    v-model="form.reply_to_email"
                    name="reply_to_email"
                    type="email"
                    maxlength="254"
                    autocomplete="email"
                    :aria-invalid="Boolean(form.errors.reply_to_email)"
                    aria-describedby="reply-to-error"
                />
                <p class="text-sm text-muted-foreground">
                    Opcional. Se usará como Reply-To en mensajes capturados.
                </p>
                <InputError
                    id="reply-to-error"
                    :message="form.errors.reply_to_email"
                />
            </div>

            <div class="grid gap-2">
                <Label for="postal_address"
                    >Dirección postal de la organización</Label
                >
                <textarea
                    id="postal_address"
                    v-model="form.postal_address"
                    name="postal_address"
                    class="min-h-24 w-full resize-y rounded-md border bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    maxlength="500"
                    autocomplete="street-address"
                    required
                    :aria-invalid="Boolean(form.errors.postal_address)"
                    aria-describedby="postal-address-help postal-address-error"
                />
                <p
                    id="postal-address-help"
                    class="text-sm text-muted-foreground"
                >
                    Se incluirá al pie del mensaje. Usa la dirección postal
                    oficial de la organización.
                </p>
                <InputError
                    id="postal-address-error"
                    :message="form.errors.postal_address"
                />
            </div>

            <section class="space-y-5 border-t pt-6" aria-labelledby="smtp-title">
                <div class="space-y-1">
                    <h2 id="smtp-title" class="text-base font-semibold">Servidor SMTP</h2>
                    <p class="text-sm text-muted-foreground">Conecta el servidor de correo de tu organización para campañas reales. La contraseña se guarda cifrada y nunca vuelve a mostrarse.</p>
                </div>
                <div class="rounded-md border-l-4 border-sky-500 bg-sky-50 px-4 py-3 text-sm text-sky-950 dark:bg-sky-950/40 dark:text-sky-100" role="note">
                    <template v-if="props.environment !== 'production'">
                        <p>Este panel está en {{ props.environment }}. Aquí los correos se capturan únicamente en Mailpit; guardar estos datos no habilita un servidor externo.</p>
                        <p class="mt-1">Para enviar campañas a destinatarios reales, el despliegue de producción debe tener <code>EMAIL_LIVE_SEND_ENABLED=true</code>, credenciales SMTP válidas y esta configuración habilitada. No actives el transporte externo en desarrollo.</p>
                    </template>
                    <template v-else-if="!props.liveSendEnabled">
                        <p>Producción aún tiene bloqueado el envío externo. Las campañas no podrán enviarse hasta que el responsable del despliegue habilite <code>EMAIL_LIVE_SEND_ENABLED=true</code>.</p>
                        <p class="mt-1">Al habilitarlo, confirma primero SPF, DKIM, DMARC y los límites autorizados por el proveedor.</p>
                    </template>
                    <template v-else>
                        <p>Producción permite SMTP cuando esta configuración también está habilitada y el preflight no tiene bloqueos.</p>
                        <p class="mt-1">Confirma SPF, DKIM, DMARC y los límites autorizados por el proveedor antes de enviar.</p>
                    </template>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="smtp_host">Servidor</Label>
                        <Input id="smtp_host" v-model="form.smtp_host" name="smtp_host" autocomplete="off" maxlength="255" placeholder="smtp.tu-proveedor.com" :aria-invalid="Boolean(form.errors.smtp_host)" />
                        <InputError :message="form.errors.smtp_host" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="smtp_port">Puerto</Label>
                        <Input id="smtp_port" v-model.number="form.smtp_port" name="smtp_port" type="number" min="1" max="65535" inputmode="numeric" :aria-invalid="Boolean(form.errors.smtp_port)" />
                        <InputError :message="form.errors.smtp_port" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="smtp_encryption">Cifrado de conexión</Label>
                        <select id="smtp_encryption" v-model="form.smtp_encryption" name="smtp_encryption" class="h-10 rounded-md border bg-background px-3 text-sm">
                            <option value="tls">STARTTLS · puerto 587</option>
                            <option value="ssl">TLS implícito · puerto 465</option>
                            <option value="none">Sin cifrado · solo relay privado</option>
                        </select>
                        <InputError :message="form.errors.smtp_encryption" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="smtp_username">Usuario SMTP</Label>
                        <Input id="smtp_username" v-model="form.smtp_username" name="smtp_username" autocomplete="username" maxlength="254" :aria-invalid="Boolean(form.errors.smtp_username)" />
                        <InputError :message="form.errors.smtp_username" />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label for="smtp_password">Contraseña SMTP</Label>
                        <Input id="smtp_password" v-model="form.smtp_password" name="smtp_password" type="password" autocomplete="new-password" maxlength="500" :placeholder="props.settings.smtp_password_configured ? 'Guardada · deja vacío para conservarla' : 'Contraseña o clave de aplicación'" :aria-invalid="Boolean(form.errors.smtp_password)" />
                        <p class="text-xs text-muted-foreground">Usuario y contraseña se usan únicamente en el servidor. Usa una clave de aplicación SMTP si tu proveedor la ofrece.</p>
                        <InputError :message="form.errors.smtp_password" />
                        <label v-if="props.settings.smtp_password_configured" class="flex items-center gap-2 text-sm">
                            <input v-model="form.clear_smtp_password" type="checkbox" />
                            Borrar la contraseña guardada
                        </label>
                    </div>
                </div>
                <label class="flex items-start gap-3 rounded-md border p-4 text-sm">
                    <input v-model="form.smtp_enabled" name="smtp_enabled" type="checkbox" class="mt-1" />
                    <span>
                        <span class="block font-medium">Permitir SMTP para campañas</span>
                        <span class="mt-1 block text-muted-foreground">El envío externo solo se habilita si producción también tiene EMAIL_LIVE_SEND_ENABLED=true. Local y pruebas siempre usan captura.</span>
                    </span>
                </label>
                <InputError :message="form.errors.smtp_enabled" />
            </section>

            <p
                v-if="saved"
                class="text-sm font-medium text-emerald-800 dark:text-emerald-300"
                role="status"
            >
                Configuración guardada. La contraseña SMTP quedó oculta.
            </p>

            <div class="flex items-center gap-4 border-t pt-5">
                <Button type="submit" :disabled="form.processing">
                    {{ form.processing ? 'Guardando…' : 'Guardar identidad' }}
                </Button>
                <span
                    v-if="form.processing"
                    class="text-sm text-muted-foreground"
                    role="status"
                >
                    Guardando cambios…
                </span>
            </div>
        </form>
    </div>
</template>
