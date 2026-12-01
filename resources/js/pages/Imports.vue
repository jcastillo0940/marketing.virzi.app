<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const mappingFields = [
    ['email', 'Correo'],
    ['first_name', 'Nombre'],
    ['last_name', 'Apellido'],
    ['phone', 'Teléfono'],
    ['date_of_birth', 'Fecha de nacimiento'],
    ['province', 'Provincia'],
    ['contact_type', 'Tipo de contacto'],
    ['company', 'Empresa'],
    ['origin', 'Origen'],
    ['tags', 'Etiquetas (separadas por |)'],
] as const;

type ImportRecord = {
    id: number;
    status: string;
    valid_count: number;
    processed_count: number;
    created_count: number;
    skipped_count: number;
};
const props = defineProps<{
    imports: {
        data: ImportRecord[];
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
    selected:
        | (ImportRecord & {
              invalid_count: number;
              duplicate_count: number;
              skipped_count: number;
              preview: {
                  email: string;
                  first_name: string | null;
                  last_name: string | null;
                  phone: string | null;
                  date_of_birth: string | null;
                  province: string | null;
                  contact_type: string | null;
                  company: string | null;
                  origin: string | null;
              }[];
              headers?: string[];
              mapping?: Record<string, string | null>;
              sample?: Record<string, string | null>[];
              issues: { row: number; message: string }[];
          })
        | null;
}>();

const upload = useForm({ file: null as File | null });
const mappingForm = useForm({
    mapping: Object.fromEntries(
        mappingFields.map(([field]) => [field, '']),
    ) as Record<string, string>,
});
const confirm = useForm({});
const cancel = useForm({ import: '' });
const cancelArmed = ref(false);
const states: Record<string, string> = {
    mapping: 'Mapear columnas',
    preview: 'Por confirmar',
    queued: 'En cola',
    processing: 'Procesando',
    completed: 'Completada',
    failed: 'Fallida',
    cancelled: 'Cancelada',
    expired: 'Vencida',
};

watch(
    () => props.selected,
    (selected) => {
        if (selected?.status === 'mapping') {
            mappingForm.mapping = Object.fromEntries(
                mappingFields.map(([field]) => [
                    field,
                    selected.mapping?.[field] ?? '',
                ]),
            );
            mappingForm.clearErrors();
        }
    },
    { immediate: true },
);

function selectFile(event: Event) {
    if (event.target instanceof HTMLInputElement) {
        upload.file = event.target.files?.item(0) ?? null;
    }
}

function submitCancellation() {
    if (!props.selected) return;
    if (!cancelArmed.value) {
        cancelArmed.value = true;
        return;
    }
    cancel.post(`/imports/${props.selected.id}/cancel`, {
        preserveScroll: true,
        onSuccess: () => {
            cancelArmed.value = false;
        },
    });
}

function progress(
    record: Pick<ImportRecord, 'valid_count' | 'processed_count'>,
) {
    if (record.valid_count === 0) return 0;
    return Math.min(
        100,
        Math.round((record.processed_count / record.valid_count) * 100),
    );
}

function submitConfirmation() {
    if (props.selected) {
        confirm.post(`/imports/${props.selected.id}/confirm`);
    }
}

function submitMapping() {
    if (!props.selected) return;
    mappingForm
        .transform(({ mapping }) => ({
            mapping: Object.fromEntries(
                Object.entries(mapping).map(([field, source]) => [
                    field,
                    source || null,
                ]),
            ),
        }))
        .post(`/imports/${props.selected.id}/map`);
}
</script>

<template>
    <Head title="Importaciones" />
    <main class="mx-auto w-full max-w-6xl px-5 py-10 sm:px-10">
        <h1 class="mb-6 text-3xl font-semibold tracking-tight">
            Importaciones
        </h1>
        <section v-if="imports" class="space-y-6">
            <form
                class="space-y-4 rounded-lg border bg-card p-5 text-sm"
                @submit.prevent="
                    upload.post('/imports', { forceFormData: true })
                "
            >
                <div>
                    <h2 class="font-semibold">
                        Cargar contactos desde CSV o Excel
                    </h2>
                    <p class="mt-1 text-muted-foreground">
                        Usa UTF-8 y los encabezados email, first_name y
                        last_name, phone, date_of_birth (AAAA-MM-DD), province,
                        contact_type (individual/company), company y origin.
                        Solo correo es obligatorio. Si los encabezados no son
                        reconocidos, podrás asignar sus columnas antes de
                        validar. La importación no concede consentimiento. Hasta
                        1000 filas o 1 MB por archivo.
                    </p>
                </div>
                <label class="block"
                    >Archivo CSV o Excel
                    <input
                        type="file"
                        accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        required
                        class="mt-2 block max-w-full"
                        @change="selectFile"
                /></label>
                <p
                    v-if="upload.errors.file"
                    role="alert"
                    class="text-destructive"
                >
                    {{ upload.errors.file }}
                </p>
                <button
                    type="submit"
                    class="rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50"
                    :disabled="!upload.file || upload.processing"
                >
                    {{ upload.processing ? 'Analizando…' : 'Revisar archivo' }}
                </button>
                <div class="flex flex-wrap gap-4 text-sm">
                    <a
                        href="/imports/template/csv"
                        class="underline underline-offset-4"
                        >Descargar plantilla CSV</a
                    >
                    <a
                        href="/imports/template/xlsx"
                        class="underline underline-offset-4"
                        >Descargar plantilla Excel</a
                    >
                </div>
            </form>
            <section class="rounded-lg border bg-card p-5">
                <h2 class="font-semibold">Mis importaciones</h2>
                <ul v-if="imports.data.length" class="mt-2 divide-y text-sm">
                    <li
                        v-for="item in imports.data"
                        :key="item.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <Link :href="`/imports/${item.id}`" class="underline"
                            >Importación {{ item.id }}</Link
                        >
                        <span>{{ states[item.status] }}</span>
                        <span class="text-muted-foreground">
                            {{ item.processed_count }} /
                            {{ item.valid_count }} procesados ·
                            {{ item.created_count }} nuevos ·
                            {{ item.skipped_count }} omitidos
                        </span>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    Todavía no has importado archivos.
                </p>
                <nav
                    class="mt-3 flex gap-4 text-sm"
                    aria-label="Paginación de importaciones"
                >
                    <Link
                        v-if="imports.prev_page_url"
                        :href="imports.prev_page_url"
                        class="underline"
                        >Anterior</Link
                    >
                    <Link
                        v-if="imports.next_page_url"
                        :href="imports.next_page_url"
                        class="underline"
                        >Siguiente</Link
                    >
                </nav>
            </section>
        </section>
        <section
            v-if="selected"
            class="space-y-4 rounded-lg border bg-card p-5 text-sm"
        >
            <Link href="/imports" class="underline"
                >Volver a importaciones</Link
            >
            <h2 class="text-lg font-semibold">
                Importación {{ selected.id }} · {{ states[selected.status] }}
            </h2>
            <form
                v-if="selected.status === 'mapping'"
                class="space-y-4 rounded-md border bg-background p-4"
                @submit.prevent="submitMapping"
            >
                <div>
                    <h3 class="font-semibold">
                        Asigna las columnas del archivo
                    </h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        El correo es obligatorio. Cada columna fuente se puede
                        usar una sola vez; deja las demás en “Omitir”.
                    </p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        v-for="[field, label] in mappingFields"
                        :key="field"
                        class="block text-sm"
                    >
                        <span>{{ label }}</span>
                        <select
                            v-model="mappingForm.mapping[field]"
                            class="mt-1 block w-full rounded border bg-background px-3 py-2"
                            :required="field === 'email'"
                        >
                            <option value="">Omitir</option>
                            <option
                                v-for="header in selected.headers"
                                :key="header"
                                :value="header"
                            >
                                {{ header }}
                            </option>
                        </select>
                    </label>
                </div>
                <div
                    v-if="selected.sample?.length"
                    class="overflow-x-auto rounded border"
                >
                    <table class="w-full text-left text-xs">
                        <thead class="bg-muted">
                            <tr>
                                <th
                                    v-for="header in selected.headers"
                                    :key="header"
                                    class="p-2"
                                >
                                    {{ header }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(row, index) in selected.sample"
                                :key="index"
                                class="border-t"
                            >
                                <td
                                    v-for="header in selected.headers"
                                    :key="header"
                                    class="max-w-64 p-2 break-words"
                                >
                                    {{ row[header] || '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    v-if="mappingForm.errors.mapping"
                    role="alert"
                    class="text-destructive"
                >
                    {{ mappingForm.errors.mapping }}
                </p>
                <ul
                    v-if="mappingForm.hasErrors"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    <li
                        v-for="(error, field) in mappingForm.errors"
                        :key="field"
                    >
                        {{ error }}
                    </li>
                </ul>
                <button
                    type="submit"
                    class="rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50"
                    :disabled="
                        mappingForm.processing || !mappingForm.mapping.email
                    "
                >
                    {{
                        mappingForm.processing
                            ? 'Validando…'
                            : 'Validar columnas'
                    }}
                </button>
            </form>
            <p>
                <template v-if="selected.status !== 'mapping'">
                    {{ selected.valid_count }} válidos ·
                    {{ selected.invalid_count }} inválidos ·
                    {{ selected.duplicate_count }} duplicados en el archivo
                </template>
                <template v-else
                    >{{ selected.sample?.length ?? 0 }} filas de muestra ·
                    archivo pendiente de mapear</template
                >
            </p>
            <p v-if="selected.status === 'completed'" role="status">
                {{ selected.created_count }} contactos creados ·
                {{ selected.skipped_count }} direcciones existentes omitidas
            </p>
            <p v-if="selected.status === 'cancelled'" role="status">
                Cancelada después de procesar {{ selected.processed_count }} de
                {{ selected.valid_count }} filas:
                {{ selected.created_count }} contactos nuevos y
                {{ selected.skipped_count }} existentes omitidos. Esas filas ya
                confirmadas permanecen en Contactos.
            </p>
            <p v-if="selected.status === 'failed'" role="status">
                Antes del error se procesaron {{ selected.processed_count }} de
                {{ selected.valid_count }} filas:
                {{ selected.created_count }} contactos nuevos y
                {{ selected.skipped_count }} existentes omitidos. Al reanudar se
                continúa desde el checkpoint.
            </p>
            <div
                v-if="
                    [
                        'queued',
                        'processing',
                        'completed',
                        'cancelled',
                        'failed',
                    ].includes(selected.status)
                "
                class="space-y-1"
            >
                <div class="flex justify-between">
                    <span>Progreso</span><span>{{ progress(selected) }}%</span>
                </div>
                <progress
                    class="h-3 w-full accent-red-700"
                    :value="selected.processed_count"
                    :max="Math.max(selected.valid_count, 1)"
                    :aria-label="`Progreso de importación: ${progress(selected)} por ciento`"
                />
            </div>
            <p v-if="selected.status === 'failed'" role="alert">
                La importación falló. Puedes volver a ponerla en cola.
            </p>
            <div v-if="selected.preview.length">
                <h3 class="font-medium">Primeras filas válidas</h3>
                <ul class="space-y-1">
                    <li
                        v-for="row in selected.preview"
                        :key="row.email"
                        class="break-all"
                    >
                        {{ row.email }} {{ row.first_name }} {{ row.last_name }}
                        <span class="text-muted-foreground"
                            >{{ row.phone }} · {{ row.province }} ·
                            {{ row.company }} · {{ row.origin }}</span
                        >
                    </li>
                </ul>
            </div>
            <details v-if="selected.issues.length">
                <summary class="cursor-pointer font-medium">
                    Ver errores por fila
                </summary>
                <ul class="mt-2 space-y-1">
                    <li v-for="issue in selected.issues" :key="issue.row">
                        Fila {{ issue.row }} · {{ issue.message }}
                    </li>
                </ul>
                <a
                    :href="`/imports/${selected.id}/errors.csv`"
                    class="mt-3 inline-block underline underline-offset-4"
                    >Descargar errores CSV</a
                >
            </details>
            <p
                v-if="
                    [
                        'mapping',
                        'preview',
                        'queued',
                        'processing',
                        'failed',
                    ].includes(selected.status)
                "
                class="text-muted-foreground"
            >
                La importación crea contactos. El consentimiento se gestiona por
                lista.
            </p>
            <div class="flex flex-wrap gap-3">
                <button
                    v-if="
                        selected.valid_count &&
                        ['preview', 'failed'].includes(selected.status)
                    "
                    type="button"
                    class="rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50"
                    :disabled="confirm.processing"
                    @click="submitConfirmation"
                >
                    {{
                        selected.status === 'preview'
                            ? 'Confirmar importación'
                            : 'Reanudar importación fallida'
                    }}
                </button>
                <button
                    v-if="['queued', 'processing'].includes(selected.status)"
                    type="button"
                    class="rounded-md border px-4 py-2"
                    @click="router.reload()"
                >
                    Actualizar estado
                </button>
                <button
                    v-if="
                        [
                            'mapping',
                            'preview',
                            'queued',
                            'processing',
                            'failed',
                        ].includes(selected.status)
                    "
                    type="button"
                    class="rounded-md border border-destructive px-4 py-2 text-destructive disabled:opacity-50"
                    :disabled="cancel.processing"
                    @click="submitCancellation"
                >
                    {{
                        cancelArmed
                            ? 'Confirmar cancelación'
                            : 'Cancelar importación'
                    }}
                </button>
            </div>
            <p v-if="cancelArmed" class="text-amber-800" role="alert">
                La cancelación elimina las filas que faltan por procesar. Los
                contactos ya creados no se revierten.
            </p>
            <p
                v-if="cancel.errors.import"
                class="text-destructive"
                role="alert"
            >
                {{ cancel.errors.import }}
            </p>
        </section>
    </main>
</template>
