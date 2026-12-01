<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Metric = number | null;
type Option = { id: number | string; label: string };
type Filters = {
    from: string;
    to: string;
    run: number | null;
    segment: number | null;
    branch: string | null;
    gender: string | null;
};
type ReportRun = {
    run_id: number;
    campaign_name: string;
    subject: string;
    segment_name: string;
    status: string;
    created_at: string;
    eligible: number;
    accepted: number;
    delivered_confirmed: number;
    unique_opens: number;
    unique_clicks: number;
    unsubscribes: number;
    tracked: number;
};

const props = defineProps<{
    filters: Filters;
    options: {
        campaigns: Option[];
        segments: Option[];
        branches: Option[];
        genders: Option[];
    };
    summary: {
        campaigns: number;
        eligible: number;
        accepted: number;
        delivered_confirmed: number;
        unique_opens: number;
        unique_clicks: number;
        unsubscribes: number;
        tracking_coverage: Metric;
        delivery_rate: Metric;
        open_rate: Metric;
        ctr: Metric;
        ctor: Metric;
        permanent_bounces: Metric;
        temporary_bounces: Metric;
        complaints: Metric;
        cost: Metric;
    };
    runs: {
        data: ReportRun[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        links: { url: string | null; label: string; active: boolean }[];
    };
    exportUrl: string;
}>();

const draft = ref({ ...props.filters });
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);
const dateError = computed(() => errors.value.from ?? errors.value.to ?? '');
const input =
    'mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm';
const label = 'text-sm font-medium text-foreground';

watch(
    () => props.filters,
    (value) => {
        draft.value = { ...value };
    },
    { deep: true },
);

function applyFilters() {
    router.get(
        '/reports',
        {
            from: draft.value.from,
            to: draft.value.to,
            run: draft.value.run || undefined,
            segment: draft.value.segment || undefined,
            branch: draft.value.branch || undefined,
            gender: draft.value.gender || undefined,
        },
        { preserveState: true, replace: true, preserveScroll: true },
    );
}

function clearFilters() {
    const dateParts = new Intl.DateTimeFormat('en-US', {
        timeZone: 'America/Panama',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    })
        .formatToParts(new Date())
        .reduce<Record<string, string>>((values, part) => {
            values[part.type] = part.value;
            return values;
        }, {});
    const today = `${dateParts.year}-${dateParts.month}-${dateParts.day}`;
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - 29);
    const from = date.toISOString().slice(0, 10);
    draft.value = {
        from,
        to: today,
        run: null,
        segment: null,
        branch: null,
        gender: null,
    };
    applyFilters();
}

function percent(value: Metric): string {
    return value === null ? 'N/D' : `${value.toFixed(1)}%`;
}

function dateTime(value: string): string {
    return new Intl.DateTimeFormat('es-PA', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'America/Panama',
    }).format(new Date(`${value.replace(' ', 'T')}Z`));
}

function statusLabel(value: string): string {
    const labels: Record<string, string> = {
        scheduled: 'Programada',
        queued: 'En cola',
        paused: 'Pausada',
        completed: 'Completada',
        cancelled: 'Cancelada',
        failed: 'Fallida',
        approved: 'Aprobada',
    };
    return labels[value] ?? value;
}
</script>

<template>
    <Head title="Reportes" />
    <main class="mx-auto w-full max-w-7xl px-5 py-8 sm:px-8">
        <header
            class="mb-6 flex flex-wrap items-end justify-between gap-4 border-b pb-5"
        >
            <div>
                <p
                    class="mb-1 text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                >
                    Campañas · actividad registrada
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">Reportes</h1>
                <p class="mt-2 max-w-3xl text-sm text-muted-foreground">
                    Los resultados reflejan la captura local y los eventos
                    observados. La aceptación en Mailpit no confirma llegada a
                    una bandeja.
                </p>
            </div>
            <a
                :href="exportUrl"
                class="inline-flex min-h-10 items-center rounded-md border px-4 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                Descargar CSV agregado
            </a>
        </header>

        <form
            class="mb-6 grid gap-4 rounded-lg border bg-card p-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6"
            novalidate
            @submit.prevent="applyFilters"
        >
            <label :class="label">
                Desde
                <input
                    v-model="draft.from"
                    :class="input"
                    type="date"
                    :aria-invalid="dateError ? 'true' : undefined"
                    :aria-describedby="
                        dateError ? 'report-date-error' : undefined
                    "
                />
            </label>
            <label :class="label">
                Hasta
                <input
                    v-model="draft.to"
                    :class="input"
                    type="date"
                    :aria-invalid="dateError ? 'true' : undefined"
                    :aria-describedby="
                        dateError ? 'report-date-error' : undefined
                    "
                />
            </label>
            <label :class="label">
                Campaña
                <select v-model="draft.run" :class="input">
                    <option :value="null">Todas</option>
                    <option
                        v-for="option in options.campaigns"
                        :key="option.id"
                        :value="Number(option.id)"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <label :class="label">
                Segmento
                <select v-model="draft.segment" :class="input">
                    <option :value="null">Todos</option>
                    <option
                        v-for="option in options.segments"
                        :key="option.id"
                        :value="Number(option.id)"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <label :class="label">
                Sucursal
                <select v-model="draft.branch" :class="input">
                    <option :value="null">Todas</option>
                    <option
                        v-for="option in options.branches"
                        :key="option.id"
                        :value="String(option.id)"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <label :class="label">
                Género declarado
                <select v-model="draft.gender" :class="input">
                    <option :value="null">Todos</option>
                    <option
                        v-for="option in options.genders"
                        :key="option.id"
                        :value="String(option.id)"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <div
                class="flex items-center gap-2 sm:col-span-2 lg:col-span-3 2xl:col-span-6"
            >
                <button
                    type="submit"
                    class="inline-flex min-h-10 items-center rounded-md bg-red-700 px-4 text-sm font-medium text-white transition-colors hover:bg-red-800 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50"
                >
                    Aplicar filtros
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-10 items-center rounded-md px-4 text-sm font-medium text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="clearFilters"
                >
                    Limpiar
                </button>
                <p class="ml-auto text-xs text-muted-foreground">
                    Fechas comerciales en America/Panama · máximo 366 días
                </p>
            </div>
            <p
                v-if="dateError"
                id="report-date-error"
                class="text-sm text-destructive sm:col-span-2 lg:col-span-3 2xl:col-span-6"
                role="alert"
            >
                {{ dateError }}
            </p>
        </form>

        <section
            aria-label="Resumen de resultados"
            class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <article
                class="rounded-lg border border-l-4 border-l-red-700 bg-card p-4"
            >
                <p class="text-sm text-muted-foreground">
                    Destinatarios elegibles
                </p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ summary.eligible.toLocaleString('es-PA') }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Instantáneas de las ejecuciones
                </p>
            </article>
            <article class="rounded-lg border bg-card p-4">
                <p class="text-sm text-muted-foreground">Aceptados</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ summary.accepted.toLocaleString('es-PA') }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Incluye captura simulada local
                </p>
            </article>
            <article class="rounded-lg border bg-card p-4">
                <p class="text-sm text-muted-foreground">Entrega confirmada</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ summary.delivered_confirmed.toLocaleString('es-PA') }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Tasa {{ percent(summary.delivery_rate) }}
                </p>
            </article>
            <article class="rounded-lg border bg-card p-4">
                <p class="text-sm text-muted-foreground">Tracking activado</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ percent(summary.tracking_coverage) }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Aperturas estimadas y clics únicos
                </p>
            </article>
        </section>

        <section
            class="mb-6 overflow-hidden rounded-lg border bg-card"
            aria-label="Eventos observados"
        >
            <div class="grid divide-y sm:grid-cols-4 sm:divide-x sm:divide-y-0">
                <div class="p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Aperturas únicas estimadas
                    </p>
                    <p class="mt-1 text-lg font-semibold tabular-nums">
                        {{ summary.unique_opens.toLocaleString('es-PA') }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Tasa vs. entregados: {{ percent(summary.open_rate) }}
                    </p>
                </div>
                <div class="p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Clics únicos
                    </p>
                    <p class="mt-1 text-lg font-semibold tabular-nums">
                        {{ summary.unique_clicks.toLocaleString('es-PA') }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        CTR {{ percent(summary.ctr) }} · CTOR
                        {{ percent(summary.ctor) }}
                    </p>
                </div>
                <div class="p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Bajas atribuidas
                    </p>
                    <p class="mt-1 text-lg font-semibold tabular-nums">
                        {{ summary.unsubscribes.toLocaleString('es-PA') }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Registradas desde el enlace de campaña
                    </p>
                </div>
                <div class="p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Rebotes · quejas · costos
                    </p>
                    <p class="mt-1 text-lg font-semibold">N/D</p>
                    <p class="text-xs text-muted-foreground">
                        No hay fuente de eventos o tarifas configurada
                    </p>
                </div>
            </div>
            <p
                class="border-t bg-muted/40 px-4 py-3 text-xs leading-5 text-muted-foreground"
            >
                Las aperturas pueden incluir solicitudes de proxy o protección
                de privacidad. Una tasa aparece como N/D cuando no hay
                destinatarios entregados confirmados para usar como denominador.
            </p>
        </section>

        <section
            aria-labelledby="campaigns-heading"
            class="overflow-hidden rounded-lg border bg-card"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3"
            >
                <div>
                    <h2 id="campaigns-heading" class="font-semibold">
                        Ejecuciones de campaña
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ runs.total.toLocaleString('es-PA') }} resultado(s) ·
                        {{ runs.from ?? 0 }}–{{ runs.to ?? 0 }}
                    </p>
                </div>
                <span class="text-xs text-muted-foreground"
                    >Subtotales por sucursal pueden solaparse; el total cuenta
                    entregas únicas.</span
                >
            </div>
            <div v-if="runs.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[1080px] text-left text-sm">
                    <thead
                        class="border-b bg-muted/70 text-xs tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th scope="col" class="px-4 py-3">Campaña</th>
                            <th scope="col" class="px-4 py-3">Fecha local</th>
                            <th scope="col" class="px-4 py-3">Estado</th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Elegibles
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aceptados
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Entregados
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aperturas
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Clics
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Bajas
                            </th>
                            <th scope="col" class="px-4 py-3">Open rate</th>
                            <th scope="col" class="px-4 py-3">CTR</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="run in runs.data"
                            :key="run.run_id"
                            class="align-top hover:bg-muted/30"
                        >
                            <td class="max-w-72 px-4 py-3">
                                <p class="font-medium">
                                    {{ run.campaign_name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                    :title="run.subject"
                                >
                                    {{ run.subject }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ run.segment_name }} · #{{ run.run_id }}
                                </p>
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ dateTime(run.created_at) }}
                            </td>
                            <td class="px-4 py-3">
                                {{ statusLabel(run.status) }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ run.eligible.toLocaleString('es-PA') }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ run.accepted.toLocaleString('es-PA') }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{
                                    run.delivered_confirmed.toLocaleString(
                                        'es-PA',
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ run.unique_opens.toLocaleString('es-PA') }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ run.unique_clicks.toLocaleString('es-PA') }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ run.unsubscribes.toLocaleString('es-PA') }}
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{
                                    percent(
                                        run.delivered_confirmed
                                            ? Math.round(
                                                  (run.unique_opens * 1000) /
                                                      run.delivered_confirmed,
                                              ) / 10
                                            : null,
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{
                                    percent(
                                        run.delivered_confirmed
                                            ? Math.round(
                                                  (run.unique_clicks * 1000) /
                                                      run.delivered_confirmed,
                                              ) / 10
                                            : null,
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="px-6 py-12 text-center">
                <h3 class="font-medium">
                    No hay ejecuciones para estos filtros
                </h3>
                <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                    No hay ejecuciones guardadas para este período y los filtros
                    seleccionados. Amplía el rango o limpia los filtros.
                </p>
                <button
                    type="button"
                    class="mt-4 rounded-md border px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="clearFilters"
                >
                    Limpiar filtros
                </button>
            </div>
            <nav
                v-if="runs.last_page > 1"
                aria-label="Paginación de ejecuciones"
                class="flex items-center justify-between border-t px-4 py-3"
            >
                <p class="text-sm text-muted-foreground">
                    Página {{ runs.current_page }} de {{ runs.last_page }}
                </p>
                <div class="flex gap-2">
                    <Link
                        v-for="link in runs.links
                            .slice(0, 1)
                            .concat(runs.links.slice(-1))"
                        :key="link.label"
                        :href="link.url ?? '#'"
                        class="rounded-md border px-3 py-2 text-sm transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="{ 'pointer-events-none opacity-50': !link.url }"
                        :aria-current="link.active ? 'page' : undefined"
                        v-html="link.label"
                    />
                </div>
            </nav>
        </section>
    </main>
</template>
