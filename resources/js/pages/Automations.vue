<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type WaitStep = { type: 'wait'; minutes: number };
type ConditionStep = {
    type: 'condition';
    field: string;
    operator: 'equals' | 'not_equals';
    value: string;
    yes: number;
    no: number;
};
type TagStep = { type: 'add_tag'; tag_id: number };
type EndStep = { type: 'end' };
type Step = WaitStep | ConditionStep | TagStep | EndStep;
type Automation = {
    id: number;
    name: string;
    trigger_type: string;
    trigger_config: { tag_id?: number };
    definition: Step[];
    status: 'draft' | 'published' | 'paused' | 'archived';
    published_version: number | null;
    version_count: number;
    draft_dirty: boolean;
    versions: {
        version: number;
        trigger_type: string;
        definition: Step[];
        published_at: string;
    }[];
};

const props = defineProps<{
    automations: Automation[];
    tags: { id: number; name: string }[];
    testContacts: { id: number; email: string }[];
    executions: {
        id: number;
        automation_id: number;
        name: string;
        status: string;
        current_step: number;
        next_run_at: string | null;
        created_at: string;
        last_error_code: string | null;
        steps: {
            step_index: number;
            step_type: string;
            status: string;
            scheduled_at: string | null;
            completed_at: string | null;
            result: Record<string, string> | null;
        }[];
    }[];
    canManageDrafts: boolean;
    canPublish: boolean;
}>();

const editingId = ref<number | null>(null);
const notice = ref('');
const form = useForm({
    name: '',
    trigger_type: 'consent_confirmed',
    trigger_config: { tag_id: null as number | null },
    definition: [{ type: 'end' }] as Step[],
});
const testForm = useForm({ contact_id: null as number | null });
const errors = computed(() => Object.entries(form.errors));
const card = 'rounded-lg border bg-card p-5';
const input = 'mt-1 block w-full rounded-md border bg-background px-3 py-2';
const primary =
    'rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50';
const fields = [
    { value: 'gender', label: 'Género declarado' },
    { value: 'province', label: 'Provincia' },
    { value: 'contact_type', label: 'Tipo de contacto' },
    { value: 'company', label: 'Empresa' },
    { value: 'origin', label: 'Origen' },
    { value: 'preferred_branch_id', label: 'ID de sucursal preferida' },
];
const branches = [
    { key: 'yes' as const, label: 'Si coincide' },
    { key: 'no' as const, label: 'Si no coincide' },
];

function edit(item?: Automation) {
    editingId.value = item?.id ?? null;
    form.name = item?.name ?? '';
    form.trigger_type = item?.trigger_type ?? 'consent_confirmed';
    form.trigger_config = { tag_id: item?.trigger_config?.tag_id ?? null };
    form.definition = item
        ? (JSON.parse(JSON.stringify(item.definition)) as Step[])
        : [{ type: 'end' }];
    form.clearErrors();
    notice.value = '';
}

function insertStep(step: Step) {
    const index = Math.max(0, form.definition.length - 1);
    for (let i = 0; i < form.definition.length; i++) {
        const current = form.definition[i];
        if (current?.type === 'condition') {
            if (current.yes >= index) current.yes++;
            if (current.no >= index) current.no++;
        }
    }
    form.definition.splice(index, 0, step);
    if (step.type === 'condition') {
        step.yes = index + 1;
        step.no = index + 1;
    }
}

function removeStep(index: number) {
    if (form.definition.length <= 1 || form.definition[index]?.type === 'end')
        return;
    form.definition.splice(index, 1);
    for (const current of form.definition) {
        if (current.type === 'condition') {
            if (current.yes > index) current.yes--;
            else if (current.yes === index)
                current.yes = Math.min(index, form.definition.length - 1);
            if (current.no > index) current.no--;
            else if (current.no === index)
                current.no = Math.min(index, form.definition.length - 1);
        }
    }
}

function save() {
    notice.value = '';
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = editingId.value
                ? 'Borrador guardado.'
                : 'Flujo guardado como borrador.';
            edit();
        },
    };
    if (editingId.value) form.patch(`/automations/${editingId.value}`, options);
    else form.post('/automations', options);
}

function action(id: number, name: 'publish' | 'pause' | 'resume' | 'archive') {
    if (
        name === 'archive' &&
        !window.confirm(
            '¿Archivar este flujo? Las ejecuciones activas quedarán detenidas.',
        )
    )
        return;
    router.post(
        `/automations/${id}/${name}`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                notice.value = {
                    publish: 'Versión publicada.',
                    pause: 'Flujo pausado.',
                    resume: 'Flujo reanudado.',
                    archive: 'Flujo archivado.',
                }[name];
            },
        },
    );
}

function runTest(id: number) {
    const target = props.automations.find((item) => item.id === id);
    if (!target || testForm.contact_id === null) return;
    testForm.post(`/automations/${id}/test`, { preserveScroll: true });
}

function triggerLabel(trigger: string) {
    return (
        (
            {
                consent_confirmed: 'Consentimiento confirmado',
                tag_added: 'Etiqueta agregada',
                manual_test: 'Prueba manual',
            } as Record<string, string>
        )[trigger] ?? trigger
    );
}

function statusLabel(status: string) {
    return (
        (
            {
                draft: 'Borrador',
                published: 'Publicado',
                paused: 'Pausado',
                archived: 'Archivado',
                queued: 'En cola',
                processing: 'Procesando',
                waiting: 'En espera',
                completed: 'Completado',
                skipped: 'Omitido',
                failed: 'Fallido',
                cancelled: 'Cancelado',
            } as Record<string, string>
        )[status] ?? status
    );
}
</script>

<template>
    <Head title="Automatizaciones" />
    <main class="mx-auto max-w-7xl space-y-6 p-6">
        <header
            class="flex flex-wrap items-end justify-between gap-4 border-b pb-5"
        >
            <div>
                <p
                    class="text-sm font-semibold tracking-[0.14em] text-red-700 uppercase"
                >
                    Hito 6 · Flujos
                </p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                    Automatizaciones
                </h1>
                <p class="mt-2 max-w-3xl text-muted-foreground">
                    Publica flujos versionados para responder a nuevos
                    consentimientos o etiquetas. Cada ejecución registra su
                    progreso y sus tiempos.
                </p>
            </div>
            <button
                v-if="canManageDrafts"
                type="button"
                class="rounded-md border px-4 py-2"
                @click="edit()"
            >
                Nuevo flujo
            </button>
        </header>

        <p v-if="notice" role="status" class="rounded-md border p-3">
            {{ notice }}
        </p>
        <section
            class="grid gap-6 xl:grid-cols-[minmax(0,1.15fr)_minmax(20rem,0.85fr)]"
        >
            <div class="space-y-4">
                <article
                    v-for="automation in automations"
                    :key="automation.id"
                    class="rounded-lg border bg-card"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-4 border-b p-5"
                    >
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-semibold">
                                    {{ automation.name }}
                                </h2>
                                <span
                                    class="rounded-full bg-muted px-2.5 py-1 text-xs"
                                    >{{ statusLabel(automation.status) }}</span
                                >
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ triggerLabel(automation.trigger_type) }} ·
                                versión
                                {{
                                    automation.published_version ??
                                    'sin publicar'
                                }}
                                · {{ automation.version_count }} publicación(es)
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="
                                    canManageDrafts &&
                                    automation.status !== 'archived'
                                "
                                type="button"
                                class="rounded-md border px-3 py-1.5"
                                @click="edit(automation)"
                            >
                                Editar borrador
                            </button>
                            <button
                                v-if="
                                    canPublish &&
                                    automation.status !== 'archived' &&
                                    (automation.status !== 'published' ||
                                        automation.draft_dirty)
                                "
                                type="button"
                                class="rounded-md bg-red-700 px-3 py-1.5 text-white"
                                @click="action(automation.id, 'publish')"
                            >
                                {{
                                    automation.published_version
                                        ? `Publicar v${automation.published_version + 1}`
                                        : 'Publicar'
                                }}
                            </button>
                            <button
                                v-if="
                                    canPublish &&
                                    automation.status === 'published'
                                "
                                type="button"
                                class="rounded-md border px-3 py-1.5"
                                @click="action(automation.id, 'pause')"
                            >
                                Pausar
                            </button>
                            <button
                                v-if="
                                    canPublish && automation.status === 'paused'
                                "
                                type="button"
                                class="rounded-md border px-3 py-1.5"
                                @click="action(automation.id, 'resume')"
                            >
                                Reanudar
                            </button>
                            <button
                                v-if="
                                    canPublish &&
                                    automation.status !== 'archived'
                                "
                                type="button"
                                class="rounded-md border px-3 py-1.5 text-destructive"
                                @click="action(automation.id, 'archive')"
                            >
                                Archivar
                            </button>
                        </div>
                    </div>
                    <div
                        class="grid gap-3 p-5 sm:grid-cols-[1fr_auto] sm:items-end"
                    >
                        <p class="text-sm text-muted-foreground">
                            {{ automation.definition.length }} pasos · envíos de
                            correo aún no disponibles en los flujos
                        </p>
                        <form
                            v-if="
                                canPublish &&
                                automation.status === 'published' &&
                                automation.trigger_type === 'manual_test'
                            "
                            class="flex flex-wrap gap-2"
                            @submit.prevent="runTest(automation.id)"
                        >
                            <label
                                class="sr-only"
                                :for="`test-contact-${automation.id}`"
                                >Contacto sintético para probar</label
                            >
                            <select
                                :id="`test-contact-${automation.id}`"
                                v-model="testForm.contact_id"
                                :class="input"
                                required
                            >
                                <option :value="null" disabled>
                                    Contacto .test con consentimiento
                                </option>
                                <option
                                    v-for="contact in testContacts"
                                    :key="contact.id"
                                    :value="contact.id"
                                >
                                    {{ contact.email }}
                                </option>
                            </select>
                            <button
                                :class="primary"
                                :disabled="
                                    testForm.processing ||
                                    testForm.contact_id === null
                                "
                            >
                                Probar flujo
                            </button>
                            <p
                                v-if="testForm.errors.contact_id"
                                class="w-full text-sm text-destructive"
                                role="alert"
                            >
                                {{ testForm.errors.contact_id }}
                            </p>
                        </form>
                    </div>
                    <details
                        v-if="automation.versions.length"
                        class="border-t px-5 py-3"
                    >
                        <summary class="cursor-pointer text-sm font-medium">
                            Historial de versiones publicadas
                        </summary>
                        <ol
                            class="mt-3 space-y-2 text-sm text-muted-foreground"
                        >
                            <li
                                v-for="version in automation.versions"
                                :key="version.version"
                                class="flex flex-wrap justify-between gap-2"
                            >
                                <span
                                    >Versión {{ version.version }} ·
                                    {{ triggerLabel(version.trigger_type) }} ·
                                    {{ version.definition.length }} pasos</span
                                ><time>{{ version.published_at }}</time>
                            </li>
                        </ol>
                    </details>
                </article>
                <div
                    v-if="!automations.length"
                    class="rounded-lg border border-dashed p-10 text-center"
                >
                    <h2 class="font-semibold">Aún no hay flujos</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Crea un borrador para configurar cuándo inicia y qué
                        pasos ejecuta.
                    </p>
                </div>
            </div>

            <form
                v-if="canManageDrafts"
                :class="[card, 'space-y-5']"
                novalidate
                @submit.prevent="save"
            >
                <div>
                    <p
                        class="text-sm font-semibold tracking-wide text-red-700 uppercase"
                    >
                        {{ editingId ? 'Editar borrador' : 'Constructor' }}
                    </p>
                    <h2 class="mt-1 text-xl font-semibold">
                        {{ editingId ? 'Configura el flujo' : 'Nuevo flujo' }}
                    </h2>
                </div>
                <label class="block text-sm font-medium"
                    >Nombre del flujo<input
                        v-model="form.name"
                        :class="input"
                        maxlength="120"
                        required
                /></label>
                <label class="block text-sm font-medium"
                    >Iniciar cuando<select
                        v-model="form.trigger_type"
                        :class="input"
                    >
                        <option value="consent_confirmed">
                            Se confirma el consentimiento
                        </option>
                        <option value="tag_added">
                            Se agrega una etiqueta
                        </option>
                        <option value="manual_test">Prueba manual</option>
                    </select></label
                >
                <label
                    v-if="form.trigger_type === 'tag_added'"
                    class="block text-sm font-medium"
                    >Etiqueta disparadora<select
                        v-model="form.trigger_config.tag_id"
                        :class="input"
                        required
                    >
                        <option :value="null" disabled>
                            Selecciona una etiqueta
                        </option>
                        <option
                            v-for="tag in tags"
                            :key="tag.id"
                            :value="tag.id"
                        >
                            {{ tag.name }}
                        </option>
                    </select></label
                >

                <section class="space-y-3" aria-labelledby="steps-title">
                    <div class="flex items-center justify-between gap-3">
                        <h3 id="steps-title" class="font-semibold">
                            Pasos del flujo
                        </h3>
                        <span class="text-xs text-muted-foreground"
                            >{{ form.definition.length }}/30</span
                        >
                    </div>
                    <ol class="space-y-3">
                        <li
                            v-for="(step, index) in form.definition"
                            :key="index"
                            class="relative rounded-md border bg-background p-4"
                        >
                            <div
                                class="mb-3 flex items-center justify-between gap-2"
                            >
                                <span
                                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                    >{{ String(index + 1).padStart(2, '0') }} ·
                                    {{
                                        step.type === 'wait'
                                            ? 'Espera'
                                            : step.type === 'condition'
                                              ? 'Condición'
                                              : step.type === 'add_tag'
                                                ? 'Agregar etiqueta'
                                                : 'Finalizar'
                                    }}</span
                                ><button
                                    v-if="step.type !== 'end'"
                                    type="button"
                                    class="text-sm text-destructive underline"
                                    @click="removeStep(index)"
                                >
                                    Quitar paso
                                </button>
                            </div>
                            <div
                                v-if="step.type === 'wait'"
                                class="grid gap-2 sm:grid-cols-[1fr_8rem] sm:items-center"
                            >
                                <label :for="`wait-${index}`" class="text-sm"
                                    >Esperar antes de continuar</label
                                >
                                <div>
                                    <input
                                        :id="`wait-${index}`"
                                        v-model.number="step.minutes"
                                        type="number"
                                        min="1"
                                        max="43200"
                                        :class="input"
                                    /><span
                                        class="text-xs text-muted-foreground"
                                        >minutos</span
                                    >
                                </div>
                            </div>
                            <div
                                v-else-if="step.type === 'condition'"
                                class="grid gap-3 sm:grid-cols-2"
                            >
                                <label class="text-sm"
                                    >Campo<select
                                        v-model="step.field"
                                        :class="input"
                                    >
                                        <option
                                            v-for="field in fields"
                                            :key="field.value"
                                            :value="field.value"
                                        >
                                            {{ field.label }}
                                        </option>
                                    </select></label
                                >
                                <label class="text-sm"
                                    >Comparación<select
                                        v-model="step.operator"
                                        :class="input"
                                    >
                                        <option value="equals">Es</option>
                                        <option value="not_equals">
                                            No es
                                        </option>
                                    </select></label
                                >
                                <label class="text-sm"
                                    >Valor<input
                                        v-model="step.value"
                                        :class="input"
                                        maxlength="120"
                                /></label>
                                <label
                                    v-for="branch in branches"
                                    :key="branch.key"
                                    class="text-sm"
                                    >{{ branch.label
                                    }}<select
                                        v-model.number="step[branch.key]"
                                        :class="input"
                                    >
                                        <option
                                            v-for="target in form.definition
                                                .map(
                                                    (_, targetIndex) =>
                                                        targetIndex,
                                                )
                                                .filter(
                                                    (targetIndex) =>
                                                        targetIndex > index,
                                                )"
                                            :key="target"
                                            :value="target"
                                        >
                                            Paso {{ target + 1 }}
                                        </option>
                                    </select></label
                                >
                            </div>
                            <label
                                v-else-if="step.type === 'add_tag'"
                                class="block text-sm"
                                >Etiqueta<select
                                    v-model.number="step.tag_id"
                                    :class="input"
                                >
                                    <option :value="0" disabled>
                                        Selecciona una etiqueta
                                    </option>
                                    <option
                                        v-for="tag in tags"
                                        :key="tag.id"
                                        :value="tag.id"
                                    >
                                        {{ tag.name }}
                                    </option>
                                </select></label
                            >
                            <p v-else class="text-sm text-muted-foreground">
                                Termina esta ruta de ejecución.
                            </p>
                        </li>
                    </ol>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-sm"
                            :disabled="form.definition.length >= 30"
                            @click="insertStep({ type: 'wait', minutes: 5 })"
                        >
                            Agregar espera</button
                        ><button
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-sm"
                            :disabled="form.definition.length >= 30"
                            @click="
                                insertStep({
                                    type: 'condition',
                                    field: 'gender',
                                    operator: 'equals',
                                    value: 'female',
                                    yes: 1,
                                    no: 1,
                                })
                            "
                        >
                            Agregar condición</button
                        ><button
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-sm"
                            :disabled="
                                form.definition.length >= 30 || !tags.length
                            "
                            @click="
                                insertStep({
                                    type: 'add_tag',
                                    tag_id: tags[0]?.id ?? 0,
                                })
                            "
                        >
                            Agregar etiqueta
                        </button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Los envíos de correo se habilitarán cuando el nodo use
                        el pipeline aprobado de campañas. No se permite HTML ni
                        código ejecutable.
                    </p>
                </section>

                <ul
                    v-if="errors.length"
                    class="space-y-1 text-sm text-destructive"
                    role="alert"
                >
                    <li v-for="[field, message] in errors" :key="field">
                        {{ message }}
                    </li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <button :class="primary" :disabled="form.processing">
                        {{
                            form.processing
                                ? 'Guardando…'
                                : editingId
                                  ? 'Guardar borrador'
                                  : 'Crear borrador'
                        }}</button
                    ><button
                        v-if="editingId"
                        type="button"
                        class="rounded-md border px-4 py-2"
                        @click="edit()"
                    >
                        Cancelar
                    </button>
                </div>
                <p v-if="!canPublish" class="text-sm text-muted-foreground">
                    Publicar, pausar y archivar requiere permiso de envío
                    (`campaign.send`).
                </p>
            </form>
        </section>

        <section :class="card">
            <div class="mb-4 flex items-end justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold">Ejecuciones recientes</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Se conserva el estado y próximo paso, sin incluir el
                        correo del contacto.
                    </p>
                </div>
                <span class="text-sm text-muted-foreground"
                    >{{ executions.length }} registros</span
                >
            </div>
            <div v-if="executions.length" class="overflow-x-auto">
                <table class="w-full min-w-[50rem] text-left text-sm">
                    <thead>
                        <tr class="border-b text-muted-foreground">
                            <th class="px-3 py-2 font-medium">Flujo</th>
                            <th class="px-3 py-2 font-medium">Estado</th>
                            <th class="px-3 py-2 font-medium">Paso</th>
                            <th class="px-3 py-2 font-medium">
                                Próxima ejecución (UTC)
                            </th>
                            <th class="px-3 py-2 font-medium">Inicio</th>
                            <th class="px-3 py-2 font-medium">
                                <span class="sr-only">Detalle</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="execution in executions"
                            :key="execution.id"
                            ><tr class="border-b">
                                <td class="px-3 py-3">
                                    {{ execution.name }}
                                    <span class="text-muted-foreground"
                                        >#{{ execution.id }}</span
                                    >
                                    <p
                                        v-if="execution.last_error_code"
                                        class="text-xs text-destructive"
                                    >
                                        {{ execution.last_error_code }}
                                    </p>
                                </td>
                                <td class="px-3 py-3">
                                    {{ statusLabel(execution.status) }}
                                </td>
                                <td class="px-3 py-3">
                                    {{ execution.current_step + 1 }}
                                </td>
                                <td class="px-3 py-3">
                                    {{ execution.next_run_at ?? '—' }}
                                </td>
                                <td class="px-3 py-3">
                                    {{ execution.created_at }}
                                </td>
                                <td class="px-3 py-3">
                                    <details v-if="execution.steps.length">
                                        <summary
                                            class="cursor-pointer underline"
                                        >
                                            Pasos
                                        </summary>
                                        <ol
                                            class="absolute z-10 mt-2 max-w-sm space-y-2 rounded-md border bg-popover p-3 shadow-lg"
                                        >
                                            <li
                                                v-for="step in execution.steps"
                                                :key="step.step_index"
                                            >
                                                {{ step.step_index + 1 }} ·
                                                {{ step.step_type }} ·
                                                {{ statusLabel(step.status)
                                                }}<span
                                                    v-if="step.scheduled_at"
                                                >
                                                    ·
                                                    {{ step.scheduled_at }}
                                                    UTC</span
                                                >
                                            </li>
                                        </ol>
                                    </details>
                                </td>
                            </tr></template
                        >
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Las ejecuciones aparecerán cuando llegue un evento nuevo o
                ejecutes una prueba manual.
            </p>
        </section>
    </main>
</template>
