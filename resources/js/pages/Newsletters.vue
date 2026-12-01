<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { defineAsyncComponent, ref, watch } from 'vue';

const GrapesNewsletterEditor = defineAsyncComponent(
    () => import('@/components/GrapesNewsletterEditor.vue'),
);

type Newsletter = {
    id: number;
    name: string;
    subject: string;
    preheader: string | null;
    heading: string;
    body: string;
    link_url: string | null;
    link_label: string | null;
    segment_version_id: number | null;
    track_opens: boolean;
    track_clicks: boolean;
    content_blocks: ContentBlock[] | null;
    mjml_source: string | null;
    ab_enabled: boolean;
    ab_test_percent: number;
    ab_duration_minutes: number;
    ab_metric: 'manual' | 'click_rate';
    ab_variant_b: {
        subject: string;
        preheader: string | null;
        heading: string;
        body: string;
        link_label: string | null;
        link_url: string | null;
    } | null;
};

type ContentBlock =
    | { type: 'heading' | 'paragraph'; text: string }
    | { type: 'image'; src: string; alt: string }
    | { type: 'divider' }
    | { type: 'spacer'; height: number };

type Preflight = {
    can_approve_simulation: boolean;
    can_send_real: boolean;
    counts: { eligible: number; synthetic_eligible: number };
    checks: {
        key: string;
        label: string;
        status: 'ready' | 'warning' | 'blocked';
        detail: string;
    }[];
};

const props = defineProps<{
    drafts: {
        data: Pick<Newsletter, 'id' | 'name' | 'subject'>[];
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
    templates: {
        id: number;
        name: string;
        subject: string;
        preheader: string | null;
        heading: string;
        body: string;
        link_url: string | null;
        link_label: string | null;
        content_blocks: ContentBlock[] | null;
        mjml_source: string | null;
    }[];
    media: { id: string; mime_type: string; byte_size: number; url: string }[];
    draft: Newsletter | null;
    segments: { id: number; name: string; version: number }[];
    eligible: number | null;
    canTest: boolean;
    canEdit: boolean;
    canApprove: boolean;
    canSend: boolean;
    canUseRecurrence: boolean;
    run: {
        id: number;
        status: string;
        scheduled_at_local: string | null;
        scheduled_timezone: string | null;
        totals: Record<string, number>;
        deferred: number;
        deferred_reasons: Record<string, number>;
        next_deferred_at_local: string | null;
        tracking: Record<string, number>;
        experiment_status: string | null;
        ab_metric: string | null;
        ab_test_ends_at_local: string | null;
        ab_winner_variant: 'A' | 'B' | null;
        ab_held: number;
        ab_variants: Record<
            string,
            {
                assigned: number;
                accepted: number;
                clicks: number;
                rate: number | null;
            }
        >;
        recurrence: null | {
            id: number;
            frequency: 'daily' | 'weekly' | 'monthly';
            timezone: string;
            next_run_at_local: string;
            ends_at_local: string | null;
            paused_at: string | null;
            finished_at: string | null;
        };
        recurrence_error: string | null;
    } | null;
    businessTimezone: string;
    scheduleMinLocal: string;
    scheduleDefaultLocal: string;
    preflight: Preflight | null;
}>();

const form = useForm({
    name: props.draft?.name ?? '',
    subject: props.draft?.subject ?? '',
    preheader: props.draft?.preheader ?? '',
    heading: props.draft?.heading ?? '',
    body: props.draft?.body ?? '',
    link_label: props.draft?.link_label ?? '',
    link_url: props.draft?.link_url ?? '',
    segment_version_id: props.draft?.segment_version_id ?? null,
    track_opens: props.draft?.track_opens ?? false,
    track_clicks: props.draft?.track_clicks ?? false,
    content_blocks: props.draft?.content_blocks ?? [],
    mjml_source: props.draft?.mjml_source ?? '',
    ab_enabled: props.draft?.ab_enabled ?? false,
    ab_test_percent: props.draft?.ab_test_percent ?? 20,
    ab_duration_minutes: props.draft?.ab_duration_minutes ?? 60,
    ab_metric: props.draft?.ab_metric ?? 'manual',
    ab_variant_b: props.draft?.ab_variant_b ?? {
        subject: '',
        preheader: '',
        heading: '',
        body: '',
        link_label: '',
        link_url: '',
    },
});
const test = useForm({ email: '' });
const templateForm = useForm({ name: '' });
const templateEditForm = useForm({
    name: '',
    subject: '',
    preheader: '',
    heading: '',
    body: '',
    link_label: '',
    link_url: '',
    content_blocks: [] as ContentBlock[],
    mjml_source: '',
});
const templateDeleteForm = useForm({});
const editingTemplateId = ref<number | null>(null);
const editorMode = ref<'blocks' | 'mjml'>(
    props.draft?.mjml_source ? 'mjml' : 'blocks',
);
const templateEditorMode = ref<'blocks' | 'mjml'>('blocks');
const campaign = useForm({ campaign: '' });
const winnerForm = useForm({ winner: '' as '' | 'A' | 'B' });
const scheduleForm = useForm({ scheduled_for: props.scheduleDefaultLocal });
const recurrenceForm = useForm({
    frequency: 'weekly' as 'daily' | 'weekly' | 'monthly',
    timezone: props.businessTimezone,
    starts_at: props.scheduleDefaultLocal,
    ends_on: '',
});
const confirmed = ref(false);
const preflight = ref(props.preflight);
const preflightLoading = ref(false);
const preflightError = ref('');
watch(
    () => props.preflight,
    (value) => {
        preflight.value = value;
    },
);
const runStates: Record<string, string> = {
    approved: 'Aprobada',
    scheduled: 'Programada',
    queued: 'En cola',
    testing: 'Prueba A/B en curso',
    awaiting_winner: 'Esperando ganador',
    tie: 'Empate: elige ganador',
    winner_selected: 'Ganador seleccionado',
    paused: 'Pausada',
    completed: 'Completada',
    cancelled: 'Cancelada',
    failed: 'Fallida',
};
const status = ref('');
const mediaAssets = ref([...props.media]);
const mediaUploadBusy = ref(false);
const mediaUploadError = ref('');
const previewMode = ref<'desktop' | 'mobile'>('desktop');
const input = 'block w-full rounded-md border bg-background px-3 py-2';
const button =
    'rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50';
const defaultMjml =
    '<mjml><mj-head><mj-title>Tu newsletter</mj-title><mj-preview>Un mensaje para tus suscriptores</mj-preview></mj-head><mj-body background-color="#f5f5f4"><mj-section background-color="#ffffff" padding="24px"><mj-column><mj-text font-size="24px" font-weight="bold" color="#292524">Tu título</mj-text><mj-text font-size="16px" line-height="1.6" color="#44403c">Escribe aquí el contenido de tu newsletter.</mj-text><mj-button href="https://example.test" background-color="#b91c1c">Ver más</mj-button></mj-column></mj-section></mj-body></mjml>';

function setEditorMode(mode: 'blocks' | 'mjml') {
    if (mode === 'mjml' && form.ab_enabled) return;
    editorMode.value = mode;
    if (mode === 'mjml') form.track_clicks = false;
    form.mjml_source = mode === 'mjml' ? form.mjml_source || defaultMjml : '';
}

function setTemplateEditorMode(mode: 'blocks' | 'mjml') {
    templateEditorMode.value = mode;
    templateEditForm.mjml_source =
        mode === 'mjml' ? templateEditForm.mjml_source || defaultMjml : '';
}

function save() {
    status.value = '';
    const options = {
        onSuccess: () => {
            status.value = 'Borrador guardado.';
        },
    };
    if (props.draft) {
        form.patch(`/newsletters/${props.draft.id}`, options);
    } else {
        form.post('/newsletters', options);
    }
}

function addBlock(type: ContentBlock['type']) {
    const defaults: Record<ContentBlock['type'], ContentBlock> = {
        heading: { type: 'heading', text: '' },
        paragraph: { type: 'paragraph', text: '' },
        image: { type: 'image', src: '', alt: '' },
        divider: { type: 'divider' },
        spacer: { type: 'spacer', height: 24 },
    };
    form.content_blocks.push({ ...defaults[type] });
}

function addTemplateBlock(type: ContentBlock['type']) {
    const defaults: Record<ContentBlock['type'], ContentBlock> = {
        heading: { type: 'heading', text: '' },
        paragraph: { type: 'paragraph', text: '' },
        image: { type: 'image', src: '', alt: '' },
        divider: { type: 'divider' },
        spacer: { type: 'spacer', height: 24 },
    };
    if (templateEditForm.content_blocks.length < 30) {
        templateEditForm.content_blocks.push({ ...defaults[type] });
    }
}

function moveBlock(index: number, delta: -1 | 1) {
    const target = index + delta;
    if (target < 0 || target >= form.content_blocks.length) return;
    const [block] = form.content_blocks.splice(index, 1);
    form.content_blocks.splice(target, 0, block);
}

function moveTemplateBlock(index: number, delta: -1 | 1) {
    const target = index + delta;
    if (target < 0 || target >= templateEditForm.content_blocks.length) return;
    const [block] = templateEditForm.content_blocks.splice(index, 1);
    templateEditForm.content_blocks.splice(target, 0, block);
}

function decodeBlocks(value: ContentBlock[] | string | null): ContentBlock[] {
    if (Array.isArray(value)) return value;
    if (!value) return [];
    try {
        const parsed: unknown = JSON.parse(value);
        return Array.isArray(parsed) ? (parsed as ContentBlock[]) : [];
    } catch {
        return [];
    }
}

async function uploadMedia(event: Event) {
    const inputElement = event.target as HTMLInputElement;
    const file = inputElement.files?.[0];
    inputElement.value = '';
    if (!file || mediaUploadBusy.value) return;
    mediaUploadBusy.value = true;
    mediaUploadError.value = '';
    try {
        const body = new FormData();
        body.append('image', file);
        const csrf =
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.content ?? '';
        const response = await fetch('/newsletter-media', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body,
        });
        if (!response.ok) {
            const payload = (await response.json().catch(() => null)) as {
                message?: string;
                errors?: Record<string, string[]>;
            } | null;
            mediaUploadError.value =
                payload?.errors?.image?.[0] ??
                payload?.message ??
                'No se pudo subir la imagen.';
            return;
        }
        const asset = (await response.json()) as {
            id: string;
            url: string;
        };
        mediaAssets.value.unshift({
            id: asset.id,
            url: asset.url,
            mime_type: file.type,
            byte_size: file.size,
        });
        form.content_blocks.push({ type: 'image', src: asset.url, alt: '' });
        status.value =
            'Imagen cargada. Añade un texto alternativo antes de guardar.';
    } catch {
        mediaUploadError.value = 'No se pudo conectar para subir la imagen.';
    } finally {
        mediaUploadBusy.value = false;
    }
}

function approve() {
    if (
        props.draft &&
        !form.isDirty &&
        (preflight.value?.can_approve_simulation || preflight.value?.can_send_real)
    ) {
        campaign.post(`/newsletters/${props.draft.id}/approve`, {
            preserveScroll: true,
        });
    }
}

async function refreshPreflight() {
    if (!props.draft || preflightLoading.value) return;
    preflightLoading.value = true;
    preflightError.value = '';
    try {
        const csrf =
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.content ?? '';
        const response = await fetch(
            `/api/v1/campaigns/${props.draft.id}/preflight`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            },
        );
        if (!response.ok) {
            preflightError.value =
                response.status === 401 || response.status === 419
                    ? 'La sesión venció. Actualiza la página para volver a entrar.'
                    : response.status === 403
                      ? 'Tu cuenta ya no tiene permiso para revisar esta campaña.'
                      : 'No se pudo revisar la campaña. Inténtalo de nuevo.';
            return;
        }
        preflight.value = (await response.json()) as Preflight;
    } catch {
        preflightError.value =
            'No se pudo conectar. Revisa tu conexión e inténtalo de nuevo.';
    } finally {
        preflightLoading.value = false;
    }
}

function preflightStatusLabel(
    state: Preflight['checks'][number]['status'],
    key: string,
): string {
    if (key === 'preheader' && state === 'warning') return 'Opcional';
    return state === 'ready'
        ? 'Listo'
        : state === 'warning'
          ? 'Pendiente para producción'
          : 'Bloquea';
}

function preflightStatusClass(
    state: Preflight['checks'][number]['status'],
): string {
    return state === 'ready'
        ? 'text-emerald-800 dark:text-emerald-300'
        : state === 'warning'
          ? 'text-amber-800 dark:text-amber-300'
          : 'text-red-800 dark:text-red-300';
}

function sendRun() {
    if (props.run && confirmed.value) {
        campaign.post(`/newsletter-runs/${props.run.id}/send`, {
            preserveScroll: true,
            onSuccess: () => {
                confirmed.value = false;
            },
        });
    }
}

function scheduleRun() {
    if (
        props.draft &&
        props.run?.status === 'approved' &&
        !form.isDirty &&
        (preflight.value?.can_approve_simulation || preflight.value?.can_send_real)
    ) {
        scheduleForm.post(`/newsletters/${props.draft.id}/schedule`, {
            preserveScroll: true,
        });
    }
}

function createRecurrence() {
    if (props.run?.status === 'approved' && !form.isDirty) {
        recurrenceForm.post(`/newsletter-runs/${props.run.id}/recurrence`, {
            preserveScroll: true,
        });
    }
}

function pauseRecurrence() {
    if (
        props.run?.recurrence &&
        window.confirm('¿Pausar las siguientes ocurrencias de este newsletter?')
    ) {
        recurrenceForm.post(
            `/newsletter-recurrences/${props.run.recurrence.id}/pause`,
            { preserveScroll: true },
        );
    }
}

function changeRunState(action: 'pause' | 'resume' | 'cancel') {
    if (!props.run) return;
    if (
        action === 'cancel' &&
        !window.confirm(
            '¿Cancelar esta ejecución? Los envíos pendientes se cancelarán.',
        )
    ) {
        return;
    }
    campaign.post(`/newsletter-runs/${props.run.id}/${action}`, {
        preserveScroll: true,
    });
}

function sendTest() {
    if (!props.draft || form.isDirty) {
        return;
    }
    test.post(`/newsletters/${props.draft.id}/test`, {
        preserveScroll: true,
        onSuccess: () => {
            status.value = 'Prueba puesta en cola para Mailpit.';
        },
    });
}

function saveTemplate() {
    if (form.isDirty) return;
    templateForm
        .transform(() => ({
            name: templateForm.name,
            subject: form.subject,
            preheader: form.preheader || null,
            heading: form.heading,
            body: form.body,
            link_label: form.link_label || null,
            link_url: form.link_url || null,
            content_blocks: form.content_blocks,
            mjml_source: form.mjml_source || null,
        }))
        .post('/templates', { preserveScroll: true });
}

function applyTemplate(templateId: number) {
    if (!props.draft || form.isDirty) return;
    campaign.post(`/templates/${templateId}/apply/${props.draft.id}`, {
        preserveScroll: true,
    });
}

function editTemplate(template: (typeof props.templates)[number]) {
    editingTemplateId.value = template.id;
    templateEditForm.name = template.name;
    templateEditForm.subject = template.subject;
    templateEditForm.preheader = template.preheader ?? '';
    templateEditForm.heading = template.heading;
    templateEditForm.body = template.body;
    templateEditForm.link_label = template.link_label ?? '';
    templateEditForm.link_url = template.link_url ?? '';
    templateEditForm.content_blocks = decodeBlocks(template.content_blocks);
    templateEditForm.mjml_source = template.mjml_source ?? '';
    templateEditorMode.value = template.mjml_source ? 'mjml' : 'blocks';
    templateEditForm.clearErrors();
}

function updateTemplate() {
    if (editingTemplateId.value === null) return;
    templateEditForm
        .transform((data) => ({
            ...data,
            preheader: data.preheader || null,
            link_label: data.link_label || null,
            link_url: data.link_url || null,
            content_blocks: data.content_blocks,
            mjml_source: data.mjml_source || null,
        }))
        .patch(`/templates/${editingTemplateId.value}`, {
            preserveScroll: true,
            onSuccess: () => {
                editingTemplateId.value = null;
                templateEditForm.reset();
            },
        });
}

function deleteTemplate(templateId: number, name: string) {
    if (
        !window.confirm(
            `¿Eliminar la plantilla “${name}”? Los borradores y ejecuciones existentes no cambiarán.`,
        )
    ) {
        return;
    }
    templateDeleteForm.delete(`/templates/${templateId}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Newsletters" />
    <main class="mx-auto w-full max-w-7xl px-5 py-10 sm:px-10">
        <div class="mb-6 flex items-baseline justify-between gap-3">
            <h1 class="text-3xl font-semibold tracking-tight">Newsletters</h1>
            <Link v-if="draft" href="/newsletters" class="text-sm underline"
                >Volver a borradores</Link
            >
        </div>
        <p v-if="status" class="mb-4 text-sm font-medium" role="status">
            {{ status }}
        </p>
        <div class="grid items-start gap-5 lg:grid-cols-2">
            <form
                v-if="canEdit"
                class="space-y-4 rounded-lg border bg-card p-5 text-sm"
                @submit.prevent="save"
            >
                <h2 class="text-base font-semibold">
                    {{ draft ? 'Editar borrador' : 'Nuevo borrador' }}
                </h2>
                <label class="block space-y-1"
                    ><span>Nombre interno</span
                    ><input
                        v-model="form.name"
                        :class="input"
                        maxlength="120"
                        required
                /></label>
                <fieldset class="space-y-2 rounded-md border p-3">
                    <legend class="px-1">Diseño del correo</legend>
                    <div
                        class="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Modo de edición"
                    >
                        <button
                            type="button"
                            class="rounded border px-3 py-2"
                            :aria-pressed="editorMode === 'blocks'"
                            @click="setEditorMode('blocks')"
                        >
                            Editor sencillo
                        </button>
                        <button
                            type="button"
                            class="rounded border px-3 py-2"
                            :aria-pressed="editorMode === 'mjml'"
                            :disabled="form.ab_enabled"
                            @click="setEditorMode('mjml')"
                        >
                            Diseñador visual
                        </button>
                    </div>
                    <p class="text-muted-foreground">
                        El diseñador visual genera y valida MJML en el servidor.
                        La vista previa es local; los correos de prueba se
                        capturan en Mailpit.
                    </p>
                    <p v-if="form.ab_enabled" class="text-amber-700">
                        Desactiva la prueba A/B para usar el diseñador visual.
                    </p>
                </fieldset>
                <div v-if="editorMode === 'mjml'" class="space-y-2">
                    <GrapesNewsletterEditor
                        :key="`newsletter-${draft?.id ?? 'new'}`"
                        v-model="form.mjml_source"
                    />
                    <p
                        v-if="form.errors.mjml_source"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ form.errors.mjml_source }}
                    </p>
                    <p v-if="form.track_clicks" class="text-amber-700">
                        La medición de clics solo cubre el botón del editor
                        sencillo. Desactívala o vuelve al editor sencillo antes
                        de programar.
                    </p>
                </div>
                <label class="block space-y-1"
                    ><span>Asunto</span
                    ><input
                        v-model="form.subject"
                        :class="input"
                        maxlength="150"
                        required
                /></label>
                <label class="block space-y-1"
                    ><span>Preheader opcional</span
                    ><input
                        v-model="form.preheader"
                        :class="input"
                        maxlength="180"
                        placeholder="Texto breve que acompaña al asunto en la bandeja"
                /></label>
                <template v-if="editorMode === 'blocks'">
                    <label class="block space-y-1"
                        ><span>Título</span
                        ><input
                            v-model="form.heading"
                            :class="input"
                            maxlength="160"
                            required
                    /></label>
                    <label class="block space-y-1"
                        ><span>Contenido del mensaje</span
                        ><textarea
                            v-model="form.body"
                            rows="7"
                            :class="input"
                            maxlength="12000"
                            required
                        />
                    </label>
                    <fieldset class="space-y-2 rounded-md border p-3">
                        <legend class="px-1">Botón opcional</legend>
                        <label class="block space-y-1"
                            ><span>Texto del botón</span
                            ><input
                                v-model="form.link_label"
                                :class="input"
                                maxlength="80"
                        /></label>
                        <label class="block space-y-1"
                            ><span>Destino HTTPS</span
                            ><input
                                v-model="form.link_url"
                                type="url"
                                :class="input"
                                maxlength="2048"
                        /></label>
                    </fieldset>
                </template>
                <fieldset class="space-y-3 rounded-md border p-4">
                    <legend class="px-1">Medición opcional</legend>
                    <label class="flex items-start gap-2">
                        <input v-model="form.track_opens" type="checkbox" />
                        <span>
                            Medir aperturas aproximadas. Algunos clientes o
                            proxies bloquean o generan aperturas; no confirma
                            lectura.
                        </span>
                    </label>
                    <label class="flex items-start gap-2">
                        <input v-model="form.track_clicks" type="checkbox" />
                        <span>Medir clics en el botón del newsletter.</span>
                    </label>
                </fieldset>
                <fieldset
                    v-if="editorMode === 'blocks'"
                    class="space-y-3 rounded-md border p-4"
                >
                    <legend class="px-1">Prueba A/B opcional</legend>
                    <label class="flex items-start gap-2">
                        <input v-model="form.ab_enabled" type="checkbox" />
                        <span
                            >Probar dos variantes antes de liberar el resto de
                            la audiencia.</span
                        >
                    </label>
                    <p class="text-muted-foreground">
                        La muestra se divide entre A y B; las demás personas
                        quedan en espera hasta elegir ganador.
                    </p>
                    <div v-if="form.ab_enabled" class="space-y-3">
                        <label class="block space-y-1">
                            <span>Porcentaje de audiencia en la prueba</span>
                            <input
                                v-model.number="form.ab_test_percent"
                                type="number"
                                min="10"
                                max="50"
                                :class="input"
                                required
                            />
                        </label>
                        <p
                            v-if="form.errors.ab_test_percent"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ form.errors.ab_test_percent }}
                        </p>
                        <label class="block space-y-1">
                            <span>Duración de la prueba (minutos)</span>
                            <input
                                v-model.number="form.ab_duration_minutes"
                                type="number"
                                min="15"
                                max="1440"
                                :class="input"
                                required
                            />
                        </label>
                        <p
                            v-if="form.errors.ab_duration_minutes"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ form.errors.ab_duration_minutes }}
                        </p>
                        <label class="block space-y-1">
                            <span>Criterio para elegir ganador</span>
                            <select
                                v-model="form.ab_metric"
                                :class="input"
                                required
                            >
                                <option value="manual">Elección manual</option>
                                <option value="click_rate">
                                    Mayor tasa de clics únicos
                                </option>
                            </select>
                        </label>
                        <p
                            v-if="form.errors.ab_metric"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ form.errors.ab_metric }}
                        </p>
                        <p
                            v-if="
                                form.ab_metric === 'click_rate' &&
                                !form.track_clicks
                            "
                            class="text-sm text-amber-700"
                        >
                            Activa la medición de clics para usar este criterio.
                        </p>
                        <section
                            class="space-y-3 rounded-md border p-3"
                            aria-labelledby="variant-b-title"
                        >
                            <h3 id="variant-b-title" class="font-medium">
                                Variante B
                            </h3>
                            <label class="block space-y-1">
                                <span>Asunto B</span>
                                <input
                                    v-model="form.ab_variant_b.subject"
                                    :class="input"
                                    maxlength="150"
                                    required
                                />
                            </label>
                            <p
                                v-if="form.errors['ab_variant_b.subject']"
                                class="text-sm text-destructive"
                                role="alert"
                            >
                                {{ form.errors['ab_variant_b.subject'] }}
                            </p>
                            <label class="block space-y-1">
                                <span>Preheader B opcional</span>
                                <input
                                    v-model="form.ab_variant_b.preheader"
                                    :class="input"
                                    maxlength="180"
                                />
                            </label>
                            <label class="block space-y-1">
                                <span>Título B</span>
                                <input
                                    v-model="form.ab_variant_b.heading"
                                    :class="input"
                                    maxlength="160"
                                    required
                                />
                            </label>
                            <label class="block space-y-1">
                                <span>Contenido B</span>
                                <textarea
                                    v-model="form.ab_variant_b.body"
                                    rows="5"
                                    :class="`${input} min-h-32 resize-none`"
                                    maxlength="12000"
                                    required
                                />
                            </label>
                            <fieldset class="space-y-2 rounded-md border p-3">
                                <legend class="px-1">
                                    Botón de B opcional
                                </legend>
                                <label class="block space-y-1">
                                    <span>Texto del botón</span>
                                    <input
                                        v-model="form.ab_variant_b.link_label"
                                        :class="input"
                                        maxlength="80"
                                    />
                                </label>
                                <label class="block space-y-1">
                                    <span>Destino HTTPS</span>
                                    <input
                                        v-model="form.ab_variant_b.link_url"
                                        type="url"
                                        :class="input"
                                        maxlength="2048"
                                    />
                                </label>
                            </fieldset>
                        </section>
                    </div>
                </fieldset>
                <section
                    v-if="editorMode === 'blocks'"
                    class="space-y-3 rounded-md border p-4"
                    aria-labelledby="blocks-title"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 id="blocks-title" class="font-medium">
                            Bloques del mensaje
                        </h3>
                        <span class="text-muted-foreground"
                            >{{ form.content_blocks.length }} / 30</span
                        >
                    </div>
                    <p class="text-muted-foreground">
                        Agrega títulos, texto, imágenes alojadas en HTTPS,
                        separadores y espacio. El contenido se escapa al enviar.
                    </p>
                    <ol class="space-y-3">
                        <li
                            v-for="(block, index) in form.content_blocks"
                            :key="index"
                            class="space-y-2 rounded-md border p-3"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="font-medium"
                                    >Bloque {{ index + 1 }} ·
                                    {{ block.type }}</span
                                >
                                <div class="flex gap-1">
                                    <button
                                        type="button"
                                        class="rounded border px-2 py-1"
                                        :aria-label="`Mover bloque ${index + 1} arriba`"
                                        :disabled="index === 0"
                                        @click="moveBlock(index, -1)"
                                    >
                                        ↑
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded border px-2 py-1"
                                        :aria-label="`Mover bloque ${index + 1} abajo`"
                                        :disabled="
                                            index ===
                                            form.content_blocks.length - 1
                                        "
                                        @click="moveBlock(index, 1)"
                                    >
                                        ↓
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded border px-2 py-1 text-destructive"
                                        :aria-label="`Eliminar bloque ${index + 1}`"
                                        @click="
                                            form.content_blocks.splice(index, 1)
                                        "
                                    >
                                        Eliminar
                                    </button>
                                </div>
                            </div>
                            <label
                                v-if="
                                    block.type === 'heading' ||
                                    block.type === 'paragraph'
                                "
                                class="block space-y-1"
                            >
                                <span>{{
                                    block.type === 'heading'
                                        ? 'Título'
                                        : 'Texto'
                                }}</span>
                                <textarea
                                    v-model="block.text"
                                    :class="input"
                                    rows="3"
                                    maxlength="3000"
                                />
                            </label>
                            <template v-else-if="block.type === 'image'">
                                <label class="block space-y-1"
                                    ><span>URL HTTPS de la imagen</span
                                    ><input
                                        v-model="block.src"
                                        type="url"
                                        :class="input"
                                        maxlength="2048"
                                /></label>
                                <label
                                    v-if="mediaAssets.length"
                                    class="block space-y-1"
                                    ><span>Elegir de la biblioteca</span
                                    ><select v-model="block.src" :class="input">
                                        <option value="">
                                            Selecciona una imagen
                                        </option>
                                        <option
                                            v-for="asset in mediaAssets"
                                            :key="asset.id"
                                            :value="asset.url"
                                        >
                                            {{ asset.mime_type }} ·
                                            {{
                                                Math.ceil(
                                                    asset.byte_size / 1024,
                                                )
                                            }}
                                            KB
                                        </option>
                                    </select>
                                </label>
                                <label class="block space-y-1"
                                    ><span>Texto alternativo</span
                                    ><input
                                        v-model="block.alt"
                                        :class="input"
                                        maxlength="250"
                                /></label>
                                <p class="text-muted-foreground">
                                    La vista previa no descarga esta imagen.
                                </p>
                            </template>
                            <label
                                v-else-if="block.type === 'spacer'"
                                class="block space-y-1"
                            >
                                <span>Alto (8 a 64 px)</span>
                                <input
                                    v-model.number="block.height"
                                    type="number"
                                    min="8"
                                    max="64"
                                    :class="input"
                                />
                            </label>
                            <p v-else class="text-muted-foreground">
                                Línea divisoria
                            </p>
                        </li>
                    </ol>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="type in [
                                'heading',
                                'paragraph',
                                'image',
                                'divider',
                                'spacer',
                            ] as const"
                            :key="type"
                            type="button"
                            class="rounded-md border px-3 py-2 disabled:opacity-50"
                            :disabled="form.content_blocks.length >= 30"
                            @click="addBlock(type)"
                        >
                            +
                            {{
                                type === 'heading'
                                    ? 'Título'
                                    : type === 'paragraph'
                                      ? 'Texto'
                                      : type === 'image'
                                        ? 'Imagen'
                                        : type === 'divider'
                                          ? 'Separador'
                                          : 'Espacio'
                            }}
                        </button>
                    </div>
                    <label class="block space-y-1 border-t pt-3">
                        <span
                            >Subir imagen a la biblioteca (PNG, JPEG o GIF ·
                            máximo 5 MB)</span
                        >
                        <input
                            type="file"
                            accept="image/png,image/jpeg,image/gif"
                            :disabled="mediaUploadBusy"
                            @change="uploadMedia"
                        />
                    </label>
                    <p v-if="mediaUploadBusy" role="status">Subiendo imagen…</p>
                    <p
                        v-if="mediaUploadError"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ mediaUploadError }}
                    </p>
                    <p
                        v-if="form.errors.content_blocks"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ form.errors.content_blocks }}
                    </p>
                </section>
                <label class="block space-y-1"
                    ><span>Segmento de destinatarios</span>
                    <select v-model="form.segment_version_id" :class="input">
                        <option :value="null">Sin segmento asignado</option>
                        <option
                            v-for="segment in segments"
                            :key="segment.id"
                            :value="segment.id"
                        >
                            {{ segment.name }} · v{{ segment.version }}
                        </option>
                    </select>
                </label>
                <p v-if="eligible !== null && !form.isDirty">
                    {{ eligible }} destinatarios elegibles en el segmento
                    guardado.
                </p>
                <ul v-if="form.hasErrors" class="text-destructive" role="alert">
                    <li v-for="(error, field) in form.errors" :key="field">
                        {{ error }}
                    </li>
                </ul>
                <button
                    type="submit"
                    :class="button"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Guardando…' : 'Guardar borrador' }}
                </button>
                <div v-if="draft" class="space-y-2 border-t pt-3">
                    <label class="block space-y-1">
                        <span>Guardar contenido como plantilla</span>
                        <input
                            v-model="templateForm.name"
                            :class="input"
                            maxlength="120"
                            placeholder="Ej. Boletín semanal"
                        />
                    </label>
                    <p v-if="form.isDirty" class="text-muted-foreground">
                        Guarda primero el borrador para conservar el mismo
                        contenido.
                    </p>
                    <p
                        v-if="templateForm.errors.name"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ templateForm.errors.name }}
                    </p>
                    <button
                        type="button"
                        class="rounded-md border px-3 py-2 font-medium disabled:opacity-50"
                        :disabled="
                            !templateForm.name ||
                            templateForm.processing ||
                            form.isDirty
                        "
                        @click="saveTemplate"
                    >
                        Guardar plantilla
                    </button>
                </div>
            </form>
            <div class="space-y-5">
                <section
                    v-if="draft && preflight"
                    class="space-y-4 rounded-lg border bg-card p-5 text-sm"
                    aria-labelledby="preflight-title"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <h2 id="preflight-title" class="font-semibold">
                                Revisión antes de aprobar
                            </h2>
                            <p class="mt-1 text-muted-foreground">
                                {{ preflight.counts.eligible }} elegibles ·
                                {{ preflight.counts.synthetic_eligible }}
                                direcciones .test para la simulación
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-md border px-3 py-2 font-medium disabled:opacity-50"
                            :disabled="preflightLoading"
                            @click="refreshPreflight"
                        >
                            {{
                                preflightLoading
                                    ? 'Revisando…'
                                    : 'Actualizar revisión'
                            }}
                        </button>
                    </div>
                    <ul aria-live="polite" class="divide-y">
                        <li
                            v-for="check in preflight.checks"
                            :key="check.key"
                            class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2"
                        >
                            <span class="font-medium">{{ check.label }}</span>
                            <span :class="preflightStatusClass(check.status)">{{
                                preflightStatusLabel(check.status, check.key)
                            }}</span>
                            <p class="basis-full text-muted-foreground">
                                {{ check.detail }}
                            </p>
                        </li>
                    </ul>
                    <p
                        v-if="preflight.can_send_real"
                        class="font-medium text-emerald-800 dark:text-emerald-300"
                        role="status"
                    >
                        El proveedor está habilitado para enviar esta campaña.
                    </p>
                    <p
                        v-else-if="preflight.can_approve_simulation"
                        class="font-medium text-emerald-800 dark:text-emerald-300"
                        role="status"
                    >
                        La simulación local está lista. El envío real permanece
                        bloqueado.
                    </p>
                    <p
                        v-else
                        class="font-medium text-red-800 dark:text-red-300"
                        role="status"
                    >
                        Corrige los bloqueos antes de aprobar la simulación.
                    </p>
                    <p
                        v-if="preflightError"
                        role="alert"
                        class="text-destructive"
                    >
                        {{ preflightError }}
                    </p>
                </section>
                <section
                    v-if="editorMode === 'blocks'"
                    class="rounded-lg border bg-card p-5"
                >
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h2 class="font-semibold">Vista previa</h2>
                        <div
                            class="flex gap-2"
                            role="group"
                            aria-label="Tamaño de vista previa"
                        >
                            <button
                                type="button"
                                class="rounded border px-2 py-1"
                                :aria-pressed="previewMode === 'desktop'"
                                @click="previewMode = 'desktop'"
                            >
                                Escritorio
                            </button>
                            <button
                                type="button"
                                class="rounded border px-2 py-1"
                                :aria-pressed="previewMode === 'mobile'"
                                @click="previewMode = 'mobile'"
                            >
                                Móvil
                            </button>
                        </div>
                    </div>
                    <p class="mb-3 text-sm text-muted-foreground">
                        Asunto · {{ form.subject || 'Sin asunto' }}
                    </p>
                    <p
                        v-if="form.preheader"
                        class="mb-3 text-sm text-muted-foreground"
                    >
                        Preheader · {{ form.preheader }}
                    </p>
                    <div class="rounded-md bg-stone-100 p-4 text-stone-900">
                        <div
                            class="mx-auto overflow-hidden border-t-4 border-red-700 bg-white p-5 transition-[width]"
                            :class="
                                previewMode === 'mobile'
                                    ? 'w-[320px] max-w-full'
                                    : 'w-full'
                            "
                        >
                            <template v-if="form.content_blocks.length">
                                <template
                                    v-for="(
                                        block, index
                                    ) in form.content_blocks"
                                    :key="index"
                                >
                                    <h3
                                        v-if="block.type === 'heading'"
                                        class="my-4 text-xl font-semibold break-words"
                                    >
                                        {{ block.text || 'Título' }}
                                    </h3>
                                    <p
                                        v-else-if="block.type === 'paragraph'"
                                        class="my-3 text-sm leading-relaxed break-words whitespace-pre-wrap"
                                    >
                                        {{ block.text || 'Texto del mensaje' }}
                                    </p>
                                    <div
                                        v-else-if="block.type === 'image'"
                                        class="my-3 grid min-h-20 place-items-center rounded border border-dashed p-3 text-center text-sm text-stone-600"
                                    >
                                        Imagen ·
                                        {{ block.alt || 'Sin texto alternativo'
                                        }}<span
                                            class="block max-w-full text-xs break-all"
                                            >{{
                                                block.src ||
                                                'Agrega una URL HTTPS'
                                            }}</span
                                        >
                                    </div>
                                    <hr
                                        v-else-if="block.type === 'divider'"
                                        class="my-5 border-stone-300"
                                    />
                                    <div
                                        v-else-if="block.type === 'spacer'"
                                        :style="{ height: `${block.height}px` }"
                                    />
                                </template>
                            </template>
                            <template v-else>
                                <h3 class="text-2xl font-semibold break-words">
                                    {{ form.heading || 'Título del mensaje' }}
                                </h3>
                                <p
                                    class="mt-4 text-sm leading-relaxed break-words whitespace-pre-wrap"
                                >
                                    {{ form.body }}
                                </p>
                            </template>
                            <span
                                v-if="form.link_label && form.link_url"
                                class="mt-5 inline-block rounded bg-red-700 px-4 py-2 text-sm text-white"
                                >{{ form.link_label }}</span
                            >
                        </div>
                    </div>
                </section>
                <form
                    v-if="canTest"
                    class="space-y-3 rounded-lg border bg-card p-5 text-sm"
                    @submit.prevent="sendTest"
                >
                    <h2 class="text-base font-semibold">Enviar prueba local</h2>
                    <p>
                        Usa una dirección terminada en .test y revisa el mensaje
                        en Mailpit.
                    </p>
                    <label class="block space-y-1"
                        ><span>Correo de prueba</span
                        ><input
                            v-model="test.email"
                            type="email"
                            placeholder="qa@example.test"
                            required
                            :class="input"
                    /></label>
                    <p v-if="form.isDirty" class="text-muted-foreground">
                        Guarda el borrador antes de enviar la prueba.
                    </p>
                    <p
                        v-if="test.errors.email"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ test.errors.email }}
                    </p>
                    <button
                        type="submit"
                        :class="button"
                        :disabled="test.processing || form.isDirty"
                    >
                        Poner prueba en cola
                    </button>
                </form>
                <section
                    v-if="draft && (run || canApprove)"
                    class="space-y-3 rounded-lg border bg-card p-5 text-sm"
                >
                    <h2 class="text-base font-semibold">
                        {{ preflight?.can_send_real ? 'Campaña con el segmento' : 'Simulación con el segmento' }}
                    </h2>
                    <p v-if="!preflight?.can_send_real">
                        La aprobación fija el contenido y hasta 100
                        destinatarios elegibles con direcciones .test. Los
                        mensajes se capturan en Mailpit.
                    </p>
                    <template v-if="run">
                        <p role="status">
                            {{ runStates[run.status] }} ·
                            {{ run.totals.accepted ?? 0 }} aceptados ·
                            {{ run.totals.excluded ?? 0 }} excluidos ·
                            {{ run.totals.unknown ?? 0 }} con resultado
                            desconocido
                        </p>
                        <div
                            v-if="canUseRecurrence && run.recurrence"
                            class="rounded-md border p-3"
                        >
                            <h3 class="font-medium">
                                Newsletter recurrente ·
                                {{ run.recurrence.frequency }}
                            </h3>
                            <p class="text-muted-foreground">
                                <template v-if="run.recurrence.finished_at"
                                    >Finalizada.</template
                                >
                                <template v-else
                                    >Próxima ocurrencia:
                                    {{ run.recurrence.next_run_at_local }} ({{
                                        run.recurrence.timezone
                                    }}).
                                </template>
                                <template v-if="run.recurrence.ends_at_local">
                                    Finaliza el
                                    {{
                                        run.recurrence.ends_at_local
                                    }}.</template
                                >
                                <template v-if="run.recurrence.paused_at">
                                    Recurrencia pausada.</template
                                >
                            </p>
                            <p
                                v-if="run.recurrence_error"
                                role="alert"
                                class="text-destructive"
                            >
                                {{ run.recurrence_error }}
                            </p>
                            <button
                                v-if="
                                    canUseRecurrence &&
                                    canApprove &&
                                    !run.recurrence.paused_at &&
                                    !run.recurrence.finished_at
                                "
                                type="button"
                                :class="button"
                                :disabled="recurrenceForm.processing"
                                @click="pauseRecurrence"
                            >
                                Pausar recurrencia
                            </button>
                            <button
                                v-if="
                                    canUseRecurrence &&
                                    canApprove &&
                                    run.recurrence.paused_at &&
                                    !run.recurrence.finished_at
                                "
                                type="button"
                                :class="button"
                                :disabled="recurrenceForm.processing"
                                @click="
                                    recurrenceForm.post(
                                        `/newsletter-recurrences/${run.recurrence.id}/resume`,
                                        { preserveScroll: true },
                                    )
                                "
                            >
                                Reanudar recurrencia
                            </button>
                        </div>
                        <div
                            v-if="run.experiment_status"
                            class="space-y-2 rounded-md border p-3"
                        >
                            <h3 class="font-medium">
                                Prueba A/B ·
                                {{
                                    runStates[run.experiment_status] ??
                                    run.experiment_status
                                }}
                            </h3>
                            <p
                                v-if="run.ab_test_ends_at_local"
                                class="text-muted-foreground"
                            >
                                Fin de ventana:
                                {{ run.ab_test_ends_at_local }} ({{
                                    businessTimezone
                                }}). {{ run.ab_held }} destinatarios esperan al
                                ganador.
                            </p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <p
                                    v-for="variant in ['A', 'B']"
                                    :key="variant"
                                    class="rounded border p-2"
                                >
                                    Variante {{ variant }}:
                                    {{
                                        run.ab_variants[variant]?.assigned ?? 0
                                    }}
                                    asignados ·
                                    {{
                                        run.ab_variants[variant]?.accepted ?? 0
                                    }}
                                    aceptados ·
                                    {{ run.ab_variants[variant]?.clicks ?? 0 }}
                                    clics únicos · tasa
                                    {{
                                        run.ab_variants[variant]?.rate ===
                                            null ||
                                        run.ab_variants[variant]?.rate ===
                                            undefined
                                            ? 'N/D'
                                            : `${run.ab_variants[variant].rate}%`
                                    }}
                                </p>
                            </div>
                            <form
                                v-if="
                                    canApprove &&
                                    ['awaiting_winner', 'tie'].includes(
                                        run.experiment_status,
                                    )
                                "
                                class="flex gap-2"
                                @submit.prevent="
                                    winnerForm.post(
                                        `/newsletter-runs/${run.id}/winner`,
                                    )
                                "
                            >
                                <label for="ab-winner" class="sr-only"
                                    >Variante ganadora</label
                                >
                                <select
                                    id="ab-winner"
                                    v-model="winnerForm.winner"
                                    :class="input"
                                    required
                                >
                                    <option value="">Elegir ganador</option>
                                    <option value="A">Variante A</option>
                                    <option value="B">Variante B</option>
                                </select>
                                <button
                                    type="submit"
                                    :class="button"
                                    :disabled="
                                        winnerForm.processing ||
                                        !winnerForm.winner
                                    "
                                >
                                    Liberar audiencia restante
                                </button>
                            </form>
                            <p
                                v-if="winnerForm.errors.winner"
                                role="alert"
                                class="text-destructive"
                            >
                                {{ winnerForm.errors.winner }}
                            </p>
                            <p v-if="run.ab_winner_variant" role="status">
                                Ganadora: variante {{ run.ab_winner_variant }}.
                            </p>
                        </div>
                        <p
                            v-if="run.deferred > 0"
                            class="text-muted-foreground"
                        >
                            {{ run.deferred }} entregas diferidas:
                            {{ run.deferred_reasons.frequency ?? 0 }} por
                            frecuencia · {{ run.deferred_reasons.quota ?? 0 }}
                            por cuota de envío. Próxima reanudación:
                            {{ run.next_deferred_at_local }}
                            ({{ businessTimezone }}).
                        </p>
                        <p class="text-muted-foreground">
                            Seguimiento: {{ run.tracking.open ?? 0 }} aperturas
                            estimadas · {{ run.tracking.click ?? 0 }} clics
                            únicos. Las aperturas pueden ser generadas por
                            proxies de imágenes y no equivalen a lectura
                            confirmada.
                        </p>
                        <p
                            v-if="run.scheduled_at_local"
                            class="text-muted-foreground"
                        >
                            {{ run.scheduled_at_local }} ·
                            {{ run.scheduled_timezone ?? businessTimezone }}
                        </p>
                        <Link
                            v-if="run.status === 'queued'"
                            :href="`/newsletters/${draft.id}`"
                            class="underline"
                            >Actualizar estado</Link
                        >
                        <form
                            v-if="canSend && run.status === 'approved'"
                            class="space-y-3"
                            @submit.prevent="sendRun"
                        >
                            <label class="flex gap-2"
                                ><input v-model="confirmed" type="checkbox" />
                                Confirmo el envío {{ preflight?.can_send_real ? 'real' : 'local' }} a
                                {{ run.totals.pending ?? 0 }}
                                destinatarios.</label
                            >
                            <button
                                type="submit"
                                :class="button"
                                :disabled="!confirmed || campaign.processing"
                            >
                                {{ preflight?.can_send_real ? 'Enviar al segmento' : 'Enviar simulación a Mailpit' }}
                            </button>
                        </form>
                        <form
                            v-if="
                                canUseRecurrence &&
                                canUseRecurrence &&
                                canApprove &&
                                run.status === 'approved' &&
                                !run.recurrence &&
                                !draft.ab_enabled
                            "
                            class="space-y-3 rounded-md border p-3"
                            @submit.prevent="createRecurrence"
                        >
                            <h3 class="font-medium">Newsletter recurrente</h3>
                            <p class="text-muted-foreground">
                                Cada ocurrencia reutiliza el contenido aprobado
                                y vuelve a calcular el segmento y el
                                consentimiento. Se crearán solo destinatarios
                                .test en este entorno.
                            </p>
                            <label class="block space-y-1"
                                ><span>Frecuencia</span
                                ><select
                                    v-model="recurrenceForm.frequency"
                                    :class="input"
                                >
                                    <option value="daily">Diaria</option>
                                    <option value="weekly">Semanal</option>
                                    <option value="monthly">Mensual</option>
                                </select></label
                            >
                            <label class="block space-y-1"
                                ><span
                                    >Primera ocurrencia ({{
                                        businessTimezone
                                    }})</span
                                ><input
                                    v-model="recurrenceForm.starts_at"
                                    type="datetime-local"
                                    :min="scheduleMinLocal"
                                    required
                                    :class="input"
                            /></label>
                            <label class="block space-y-1"
                                ><span>Fecha final (opcional)</span
                                ><input
                                    v-model="recurrenceForm.ends_on"
                                    type="date"
                                    :class="input"
                            /></label>
                            <p
                                v-if="
                                    Object.values(recurrenceForm.errors).some(
                                        Boolean,
                                    )
                                "
                                role="alert"
                                class="text-destructive"
                            >
                                {{
                                    Object.values(recurrenceForm.errors).find(
                                        Boolean,
                                    )
                                }}
                            </p>
                            <button
                                type="submit"
                                :class="button"
                                :disabled="
                                    recurrenceForm.processing || form.isDirty
                                "
                            >
                                Activar recurrencia
                            </button>
                        </form>
                        <form
                            v-if="canSend && run.status === 'approved'"
                            class="space-y-3 rounded-md border p-3"
                            @submit.prevent="scheduleRun"
                        >
                            <h3 class="font-medium">{{ preflight?.can_send_real ? 'Programar envío' : 'Programar envío local' }}</h3>
                            <p class="text-muted-foreground">
                                La hora se interpreta en {{ businessTimezone }}.
                                Los destinatarios se vuelven a validar al
                                ejecutarse.
                            </p>
                            <label class="block space-y-1">
                                <span>Fecha y hora</span>
                                <input
                                    v-model="scheduleForm.scheduled_for"
                                    type="datetime-local"
                                    :min="scheduleMinLocal"
                                    required
                                    :class="input"
                                />
                            </label>
                            <p
                                v-if="scheduleForm.errors.scheduled_for"
                                class="text-destructive"
                                role="alert"
                            >
                                {{ scheduleForm.errors.scheduled_for }}
                            </p>
                            <button
                                type="submit"
                                :class="button"
                                :disabled="
                                    scheduleForm.processing || form.isDirty
                                "
                            >
                                {{
                                    scheduleForm.processing
                                        ? 'Programando…'
                                        : 'Programar en Mailpit'
                                }}
                            </button>
                        </form>
                        <div v-if="canSend" class="flex flex-wrap gap-3">
                            <button
                                v-if="
                                    ['queued', 'scheduled'].includes(run.status)
                                "
                                type="button"
                                :class="button"
                                :disabled="campaign.processing"
                                @click="changeRunState('pause')"
                            >
                                Pausar
                            </button>
                            <button
                                v-if="run.status === 'paused'"
                                type="button"
                                :class="button"
                                :disabled="campaign.processing"
                                @click="changeRunState('resume')"
                            >
                                Reanudar
                            </button>
                            <button
                                v-if="
                                    [
                                        'approved',
                                        'queued',
                                        'paused',
                                        'scheduled',
                                    ].includes(run.status)
                                "
                                type="button"
                                :class="button"
                                :disabled="campaign.processing"
                                @click="changeRunState('cancel')"
                            >
                                Cancelar ejecución
                            </button>
                        </div>
                    </template>
                    <button
                        v-if="
                            canApprove &&
                            (preflight?.can_approve_simulation ||
                                preflight?.can_send_real) &&
                            (!run ||
                                ['completed', 'cancelled'].includes(run.status))
                        "
                        type="button"
                        :class="button"
                        :disabled="
                            form.isDirty ||
                            eligible === null ||
                            campaign.processing
                        "
                        @click="approve"
                    >
                        {{ preflight?.can_send_real ? 'Aprobar campaña' : 'Aprobar simulación' }}
                    </button>
                    <p
                        v-if="campaign.errors.campaign"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ campaign.errors.campaign }}
                    </p>
                </section>
                <section v-if="drafts" class="rounded-lg border bg-card p-5">
                    <div class="mb-5 border-b pb-4">
                        <h2 class="font-semibold">Plantillas guardadas</h2>
                        <ul
                            v-if="templates.length"
                            class="mt-2 divide-y text-sm"
                        >
                            <li
                                v-for="template in templates"
                                :key="template.id"
                                class="space-y-2 py-3"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-3"
                                >
                                    <div>
                                        <p class="font-medium">
                                            {{ template.name }}
                                        </p>
                                        <p class="text-muted-foreground">
                                            {{ template.subject }}
                                        </p>
                                        <p
                                            v-if="template.preheader"
                                            class="text-muted-foreground"
                                        >
                                            {{ template.preheader }}
                                        </p>
                                    </div>
                                    <div v-if="canEdit" class="flex gap-2">
                                        <button
                                            v-if="
                                                editingTemplateId !==
                                                template.id
                                            "
                                            type="button"
                                            class="rounded-md border px-3 py-2 font-medium"
                                            @click="editTemplate(template)"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-md border px-3 py-2 font-medium text-destructive disabled:opacity-50"
                                            :disabled="
                                                templateDeleteForm.processing
                                            "
                                            @click="
                                                deleteTemplate(
                                                    template.id,
                                                    template.name,
                                                )
                                            "
                                        >
                                            Eliminar
                                        </button>
                                    </div>
                                </div>
                                <form
                                    v-if="
                                        canEdit &&
                                        editingTemplateId === template.id
                                    "
                                    class="grid gap-3 rounded-md border p-3 sm:grid-cols-2"
                                    @submit.prevent="updateTemplate"
                                >
                                    <label class="space-y-1"
                                        ><span>Nombre</span
                                        ><input
                                            v-model="templateEditForm.name"
                                            :class="input"
                                            maxlength="120"
                                            required
                                    /></label>
                                    <label class="space-y-1"
                                        ><span>Asunto</span
                                        ><input
                                            v-model="templateEditForm.subject"
                                            :class="input"
                                            maxlength="150"
                                            required
                                    /></label>
                                    <label class="space-y-1"
                                        ><span>Preheader opcional</span
                                        ><input
                                            v-model="templateEditForm.preheader"
                                            :class="input"
                                            maxlength="180"
                                    /></label>
                                    <fieldset
                                        class="space-y-2 rounded border p-3 sm:col-span-2"
                                    >
                                        <legend class="px-1">Diseño</legend>
                                        <div
                                            class="flex gap-2"
                                            role="group"
                                            aria-label="Diseño de plantilla"
                                        >
                                            <button
                                                type="button"
                                                class="rounded border px-3 py-2"
                                                :aria-pressed="
                                                    templateEditorMode ===
                                                    'blocks'
                                                "
                                                @click="
                                                    setTemplateEditorMode(
                                                        'blocks',
                                                    )
                                                "
                                            >
                                                Sencillo
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded border px-3 py-2"
                                                :aria-pressed="
                                                    templateEditorMode ===
                                                    'mjml'
                                                "
                                                @click="
                                                    setTemplateEditorMode(
                                                        'mjml',
                                                    )
                                                "
                                            >
                                                Visual
                                            </button>
                                        </div>
                                    </fieldset>
                                    <GrapesNewsletterEditor
                                        v-if="templateEditorMode === 'mjml'"
                                        v-model="templateEditForm.mjml_source"
                                    />
                                    <p
                                        v-if="
                                            templateEditForm.errors.mjml_source
                                        "
                                        class="text-sm text-destructive sm:col-span-2"
                                        role="alert"
                                    >
                                        {{
                                            templateEditForm.errors.mjml_source
                                        }}
                                    </p>
                                    <label v-if="templateEditorMode === 'blocks'" class="space-y-1"
                                        ><span>Título</span
                                        ><input
                                            v-model="templateEditForm.heading"
                                            :class="input"
                                            maxlength="160"
                                            :required="templateEditorMode === 'blocks'"
                                    /></label>
                                    <label v-if="templateEditorMode === 'blocks'" class="space-y-1 sm:col-span-2"
                                        ><span>Texto</span
                                        ><textarea
                                            v-model="templateEditForm.body"
                                            :class="input"
                                            maxlength="12000"
                                            rows="4"
                                            :required="templateEditorMode === 'blocks'"
                                        />
                                    </label>
                                    <fieldset v-if="templateEditorMode === 'blocks'"
                                        class="space-y-3 rounded-md border p-3 sm:col-span-2"
                                    >
                                        <legend class="px-1">Bloques</legend>
                                        <div
                                            v-for="(
                                                block, index
                                            ) in templateEditForm.content_blocks"
                                            :key="index"
                                            class="space-y-2 rounded border p-3"
                                        >
                                            <div
                                                class="flex items-center justify-between gap-2"
                                            >
                                                <span class="font-medium">{{
                                                    block.type
                                                }}</span>
                                                <div class="flex gap-1">
                                                    <button
                                                        type="button"
                                                        class="rounded border px-2"
                                                        :aria-label="`Mover bloque de plantilla ${index + 1} arriba`"
                                                        :disabled="index === 0"
                                                        @click="
                                                            moveTemplateBlock(
                                                                index,
                                                                -1,
                                                            )
                                                        "
                                                    >
                                                        ↑</button
                                                    ><button
                                                        type="button"
                                                        class="rounded border px-2"
                                                        :aria-label="`Mover bloque de plantilla ${index + 1} abajo`"
                                                        :disabled="
                                                            index ===
                                                            templateEditForm
                                                                .content_blocks
                                                                .length -
                                                                1
                                                        "
                                                        @click="
                                                            moveTemplateBlock(
                                                                index,
                                                                1,
                                                            )
                                                        "
                                                    >
                                                        ↓</button
                                                    ><button
                                                        type="button"
                                                        class="rounded border px-2 text-destructive"
                                                        :aria-label="`Eliminar bloque de plantilla ${index + 1}`"
                                                        @click="
                                                            templateEditForm.content_blocks.splice(
                                                                index,
                                                                1,
                                                            )
                                                        "
                                                    >
                                                        Eliminar
                                                    </button>
                                                </div>
                                            </div>
                                            <label
                                                v-if="
                                                    block.type === 'heading' ||
                                                    block.type === 'paragraph'
                                                "
                                                class="block space-y-1"
                                                ><span>{{
                                                    block.type === 'heading'
                                                        ? 'Título'
                                                        : 'Texto'
                                                }}</span
                                                ><textarea
                                                    v-model="block.text"
                                                    :class="input"
                                                    rows="2"
                                                    maxlength="3000"
                                                />
                                            </label>
                                            <template
                                                v-else-if="
                                                    block.type === 'image'
                                                "
                                                ><label class="block space-y-1"
                                                    ><span>URL HTTPS</span
                                                    ><input
                                                        v-model="block.src"
                                                        type="url"
                                                        :class="input"
                                                        maxlength="2048" /></label
                                                ><label class="block space-y-1"
                                                    ><span
                                                        >Texto alternativo</span
                                                    ><input
                                                        v-model="block.alt"
                                                        :class="input"
                                                        maxlength="250" /></label
                                            ></template>
                                            <label
                                                v-else-if="
                                                    block.type === 'spacer'
                                                "
                                                class="block space-y-1"
                                                ><span>Alto (8 a 64 px)</span
                                                ><input
                                                    v-model.number="
                                                        block.height
                                                    "
                                                    type="number"
                                                    min="8"
                                                    max="64"
                                                    :class="input"
                                            /></label>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button
                                                v-for="type in [
                                                    'heading',
                                                    'paragraph',
                                                    'image',
                                                    'divider',
                                                    'spacer',
                                                ] as const"
                                                :key="type"
                                                type="button"
                                                class="rounded border px-2 py-1 disabled:opacity-50"
                                                :disabled="
                                                    templateEditForm
                                                        .content_blocks
                                                        .length >= 30
                                                "
                                                @click="addTemplateBlock(type)"
                                            >
                                                + {{ type }}
                                            </button>
                                        </div>
                                    </fieldset>
                                    <label class="space-y-1"
                                        ><span>Texto del botón</span
                                        ><input
                                            v-model="
                                                templateEditForm.link_label
                                            "
                                            :class="input"
                                            maxlength="80"
                                    /></label>
                                    <label class="space-y-1"
                                        ><span>Destino HTTPS</span
                                        ><input
                                            v-model="templateEditForm.link_url"
                                            :class="input"
                                            type="url"
                                            maxlength="2048"
                                    /></label>
                                    <p
                                        v-if="
                                            Object.keys(templateEditForm.errors)
                                                .length
                                        "
                                        class="text-sm text-destructive sm:col-span-2"
                                        role="alert"
                                    >
                                        {{
                                            Object.values(
                                                templateEditForm.errors,
                                            ).join(' ')
                                        }}
                                    </p>
                                    <div class="flex gap-2 sm:col-span-2">
                                        <button
                                            type="submit"
                                            class="rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50"
                                            :disabled="
                                                templateEditForm.processing
                                            "
                                        >
                                            Guardar cambios
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-md border px-4 py-2"
                                            @click="
                                                editingTemplateId = null;
                                                templateEditForm.reset();
                                                templateEditForm.clearErrors();
                                            "
                                        >
                                            Cancelar
                                        </button>
                                    </div>
                                </form>
                            </li>
                        </ul>
                        <p v-else class="mt-2 text-sm text-muted-foreground">
                            Guarda una plantilla desde un borrador existente.
                        </p>
                    </div>
                    <h2 class="font-semibold">Borradores guardados</h2>
                    <ul v-if="drafts.data.length" class="mt-2 divide-y text-sm">
                        <li
                            v-for="item in drafts.data"
                            :key="item.id"
                            class="py-3"
                        >
                            <Link
                                :href="`/newsletters/${item.id}`"
                                class="underline"
                                >{{ item.name }}</Link
                            >
                            <span class="ml-2 text-muted-foreground">{{
                                item.subject
                            }}</span>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-muted-foreground">
                        Todavía no hay borradores.
                    </p>
                    <nav
                        class="mt-3 flex gap-4 text-sm"
                        aria-label="Paginación de borradores"
                    >
                        <Link
                            v-if="drafts.prev_page_url"
                            :href="drafts.prev_page_url"
                            class="underline"
                            >Anterior</Link
                        >
                        <Link
                            v-if="drafts.next_page_url"
                            :href="drafts.next_page_url"
                            class="underline"
                            >Siguiente</Link
                        >
                    </nav>
                </section>
                <section
                    v-if="draft && templates.length"
                    class="rounded-lg border bg-card p-5"
                >
                    <h2 class="font-semibold">Aplicar una plantilla</h2>
                    <ul class="mt-2 divide-y text-sm">
                        <li
                            v-for="template in templates"
                            :key="template.id"
                            class="flex items-center justify-between gap-3 py-3"
                        >
                            <span
                                >{{ template.name }} ·
                                {{ template.subject }}</span
                            >
                            <button
                                type="button"
                                class="rounded-md border px-3 py-2 font-medium disabled:opacity-50"
                                :disabled="form.isDirty || campaign.processing"
                                @click="applyTemplate(template.id)"
                            >
                                Aplicar
                            </button>
                        </li>
                    </ul>
                    <p
                        v-if="campaign.errors.campaign"
                        class="mt-2 text-destructive"
                        role="alert"
                    >
                        {{ campaign.errors.campaign }}
                    </p>
                </section>
            </div>
        </div>
    </main>
</template>
