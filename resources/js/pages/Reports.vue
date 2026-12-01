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
type Engagement = { opens: number; clicks: number };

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
        rate_base: 'delivered' | 'accepted';
        open_rate: Metric;
        ctr: Metric;
        ctor: Metric;
        unsubscribe_rate: Metric;
    };
    insights: {
        daily: ({ date: string } & Engagement)[];
        hours: ({ hour: number } & Engagement)[];
        weekdays: ({ day: number } & Engagement)[];
        links: { url: string; label: string; clicks: number }[];
        branches: ({ name: string; recipients: number } & Engagement)[];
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

const numericKeys = ['eligible', 'accepted', 'delivered_confirmed', 'unique_opens', 'unique_clicks', 'unsubscribes', 'tracked'] as const;
const runRows = computed(() =>
    props.runs.data.map((run) => {
        const row = { ...run };
        numericKeys.forEach((key) => (row[key] = Number(run[key]) || 0));
        return { ...row, sent: row.delivered_confirmed > 0 ? row.delivered_confirmed : row.accepted };
    }),
);
function people(count: number, verb: '' | 'open' | 'click' = ''): string {
    const verbs = { '': ['', ''], open: ['abrió', 'abrieron'], click: ['hizo clic', 'hicieron clic'] } as const;
    const [one, many] = verbs[verb];
    return `${nf.format(count)} ${count === 1 ? `persona ${one}` : `personas ${many}`}`.trim();
}

const draft = ref({ ...props.filters });
const showFilters = ref(false);
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);
const dateError = computed(() => errors.value.from ?? errors.value.to ?? '');
const input =
    'mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm';
const label = 'text-xs font-medium text-muted-foreground';
const nf = new Intl.NumberFormat('es-PA');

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

function panamaToday(): string {
    const parts = new Intl.DateTimeFormat('en-US', {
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
    return `${parts.year}-${parts.month}-${parts.day}`;
}

function setRange(days: number) {
    const today = panamaToday();
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - (days - 1));
    draft.value.from = date.toISOString().slice(0, 10);
    draft.value.to = today;
    applyFilters();
}

function clearFilters() {
    draft.value = { ...draft.value, run: null, segment: null, branch: null, gender: null };
    setRange(30);
}

const activeRange = computed(() => {
    const today = panamaToday();
    if (props.filters.to !== today) return null;
    const days =
        (Date.parse(`${props.filters.to}T00:00:00Z`) -
            Date.parse(`${props.filters.from}T00:00:00Z`)) /
            86400000 +
        1;
    return [7, 30, 90].includes(days) ? days : null;
});
const activeFilterCount = computed(
    () =>
        [props.filters.run, props.filters.segment, props.filters.branch, props.filters.gender].filter(
            (value) => value !== null && value !== '',
        ).length,
);

function percent(value: Metric, digits = 1): string {
    return value === null ? '—' : `${value.toLocaleString('es-PA', { minimumFractionDigits: digits, maximumFractionDigits: digits })}%`;
}
function rate(part: number, whole: number): Metric {
    return whole > 0 ? Math.round((part * 1000) / whole) / 10 : null;
}
function longDate(value: string): string {
    return new Intl.DateTimeFormat('es-PA', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(
        new Date(`${value}T00:00:00Z`),
    );
}
function shortDate(value: string): string {
    return new Intl.DateTimeFormat('es-PA', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(
        new Date(`${value}T00:00:00Z`),
    );
}
function dateTime(value: string): string {
    const date = new Date(`${value.replace(' ', 'T')}Z`);
    const day = new Intl.DateTimeFormat('es-PA', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'America/Panama' }).format(date);
    const time = new Intl.DateTimeFormat('es-PA', { hour: 'numeric', minute: '2-digit', timeZone: 'America/Panama' }).format(date);
    return `${day} · ${time}`;
}
function hourLabel(hour: number): string {
    const suffix = hour < 12 ? 'a. m.' : 'p. m.';
    const h = hour % 12 === 0 ? 12 : hour % 12;
    return `${h} ${suffix}`;
}
const weekdayNames = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

const statusStyles: Record<string, { label: string; tone: string }> = {
    scheduled: { label: 'Programada', tone: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200' },
    queued: { label: 'Enviando', tone: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' },
    paused: { label: 'Pausada', tone: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200' },
    completed: { label: 'Completada', tone: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' },
    cancelled: { label: 'Cancelada', tone: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200' },
    failed: { label: 'Fallida', tone: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200' },
    approved: { label: 'Aprobada', tone: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200' },
};
function status(value: string) {
    return statusStyles[value] ?? { label: value, tone: 'bg-muted text-foreground' };
}

const s = computed(() => props.summary);
const baseCount = computed(() =>
    s.value.rate_base === 'delivered' ? s.value.delivered_confirmed : s.value.accepted,
);
const baseLabel = computed(() =>
    s.value.rate_base === 'delivered' ? 'entregados' : 'enviados',
);
const hasActivity = computed(() => s.value.accepted > 0);

const kpis = computed(() => [
    {
        key: 'sent',
        title: 'Correos enviados',
        value: nf.format(s.value.accepted),
        detail: `${percent(rate(s.value.accepted, s.value.eligible))} de ${nf.format(s.value.eligible)} destinatarios`,
        bar: rate(s.value.accepted, s.value.eligible),
    },
    {
        key: 'open',
        title: 'Tasa de apertura',
        value: percent(s.value.open_rate),
        detail: people(s.value.unique_opens, 'open'),
        bar: s.value.open_rate,
    },
    {
        key: 'ctr',
        title: 'Tasa de clics (CTR)',
        value: percent(s.value.ctr),
        detail: people(s.value.unique_clicks, 'click'),
        bar: s.value.ctr,
    },
    {
        key: 'ctor',
        title: 'Clics sobre aperturas',
        value: percent(s.value.ctor),
        detail: 'De quienes abrieron, cuántos hicieron clic',
        bar: s.value.ctor,
    },
    {
        key: 'unsub',
        title: 'Bajas',
        value: nf.format(s.value.unsubscribes),
        detail: `${percent(s.value.unsubscribe_rate, 2)} de los ${baseLabel.value}`,
        bar: null,
    },
]);

const funnel = computed(() => {
    const steps = [
        { label: 'Destinatarios', value: s.value.eligible },
        { label: s.value.rate_base === 'delivered' ? 'Entregados' : 'Enviados', value: baseCount.value },
        { label: 'Abrieron', value: s.value.unique_opens },
        { label: 'Hicieron clic', value: s.value.unique_clicks },
    ];
    const top = Math.max(steps[0].value, 1);
    return steps.map((step, index) => ({
        ...step,
        width: Math.max((step.value / top) * 100, step.value > 0 ? 1.5 : 0),
        ofPrevious: index === 0 ? null : rate(step.value, steps[index - 1].value),
    }));
});

/* ---- Daily line chart ---- */
const chart = { w: 720, h: 220, padL: 36, padR: 16, padT: 14, padB: 26 };
const daily = computed(() => props.insights.daily);
const dailyMax = computed(() => niceMax(Math.max(1, ...daily.value.map((d) => Math.max(d.opens, d.clicks)))));
function niceMax(value: number): number {
    const raw = Math.max(1, value) / 4;
    const magnitude = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((m) => m >= raw && Number.isInteger(m)) ?? Math.ceil(raw);
    return Math.max(1, step) * 4;
}
const plotW = chart.w - chart.padL - chart.padR;
const plotH = chart.h - chart.padT - chart.padB;
function xAt(index: number): number {
    const n = daily.value.length;
    return chart.padL + (n <= 1 ? plotW / 2 : (index / (n - 1)) * plotW);
}
function yAt(value: number): number {
    return chart.padT + plotH - (value / dailyMax.value) * plotH;
}
function linePath(key: 'opens' | 'clicks'): string {
    return daily.value.map((d, i) => `${i === 0 ? 'M' : 'L'}${xAt(i).toFixed(1)},${yAt(d[key]).toFixed(1)}`).join(' ');
}
function areaPath(): string {
    if (!daily.value.length) return '';
    const base = chart.padT + plotH;
    return `${linePath('opens')} L${xAt(daily.value.length - 1).toFixed(1)},${base} L${xAt(0).toFixed(1)},${base} Z`;
}
const yTicks = computed(() => [0, 1, 2, 3, 4].map((i) => (dailyMax.value / 4) * i));
const xTicks = computed(() => {
    const n = daily.value.length;
    if (n === 0) return [];
    const every = Math.max(1, Math.ceil(n / 6));
    return daily.value
        .map((d, i) => ({ i, label: shortDate(d.date) }))
        .filter(({ i }) => i % every === 0 || i === n - 1)
        .filter((tick, index, list) => index === list.length - 1 || list[list.length - 1].i - tick.i >= every / 2 || tick.i === 0);
});
const dailyTotals = computed(() => ({
    opens: daily.value.reduce((sum, d) => sum + d.opens, 0),
    clicks: daily.value.reduce((sum, d) => sum + d.clicks, 0),
}));
const hoverDay = ref<number | null>(null);
const hoverDayData = computed(() => (hoverDay.value === null ? null : daily.value[hoverDay.value]));
function onChartMove(event: MouseEvent) {
    const svg = event.currentTarget as SVGSVGElement;
    const rect = svg.getBoundingClientRect();
    const x = ((event.clientX - rect.left) / rect.width) * chart.w;
    const n = daily.value.length;
    if (n === 0) return;
    const ratio = (x - chart.padL) / plotW;
    hoverDay.value = Math.min(n - 1, Math.max(0, Math.round(ratio * (n - 1))));
}
const showDailyTable = ref(false);

/* ---- Hours & weekdays ---- */
const hours = computed(() => props.insights.hours);
const hoursMax = computed(() => Math.max(1, ...hours.value.map((h) => h.opens)));
const bestHour = computed(() => {
    const top = [...hours.value].sort((a, b) => b.opens - a.opens)[0];
    return top && top.opens > 0 ? top : null;
});
const hoverHour = ref<number | null>(null);
const weekdays = computed(() => props.insights.weekdays);
const weekdaysMax = computed(() => Math.max(1, ...weekdays.value.map((d) => d.opens)));
const bestDay = computed(() => {
    const top = [...weekdays.value].sort((a, b) => b.opens - a.opens)[0];
    return top && top.opens > 0 ? top : null;
});

/* ---- Branches & links ---- */
const branches = computed(() =>
    props.insights.branches.map((b) => ({
        ...b,
        openRate: rate(b.opens, b.recipients),
        ctr: rate(b.clicks, b.recipients),
    })),
);
const branchMaxRate = computed(() => Math.max(1, ...branches.value.map((b) => b.openRate ?? 0)));
const links = computed(() => props.insights.links);
const linksMax = computed(() => Math.max(1, ...links.value.map((l) => l.clicks)));
const linksTotal = computed(() => links.value.reduce((sum, l) => sum + l.clicks, 0));

function printReport() {
    window.print();
}
</script>

<template>
    <Head title="Reportes" />
    <main class="report mx-auto w-full max-w-7xl px-5 py-8 sm:px-8">
        <!-- Encabezado -->
        <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="mb-1 text-xs font-semibold tracking-[0.14em] text-red-700 uppercase dark:text-red-400">
                    Email marketing · Super Carnes
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">Rendimiento de campañas</h1>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    {{ longDate(filters.from) }} – {{ longDate(filters.to) }}
                    <span aria-hidden="true">·</span>
                    {{ nf.format(summary.campaigns) }}
                    {{ summary.campaigns === 1 ? 'envío' : 'envíos' }}
                    <template v-if="activeFilterCount">
                        <span aria-hidden="true">·</span>
                        {{ activeFilterCount }} {{ activeFilterCount === 1 ? 'filtro activo' : 'filtros activos' }}
                    </template>
                </p>
            </div>
            <div class="no-print flex flex-wrap items-center gap-2">
                <a
                    :href="exportUrl"
                    class="inline-flex min-h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <svg aria-hidden="true" viewBox="0 0 16 16" class="size-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2v8m0 0 3-3m-3 3L5 7M3 12.5h10" /></svg>
                    Exportar CSV
                </a>
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="printReport"
                >
                    <svg aria-hidden="true" viewBox="0 0 16 16" class="size-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M4.5 6V2.5h7V6M4.5 11H3a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v3a1 1 0 0 1-1 1h-1.5M4.5 9.5h7v4h-7z" /></svg>
                    Imprimir / PDF
                </button>
            </div>
        </header>

        <!-- Filtros -->
        <section class="no-print mb-6 rounded-lg border bg-card" aria-label="Filtros del reporte">
            <div class="flex flex-wrap items-center gap-2 p-3">
                <div class="inline-flex rounded-md border p-0.5" role="group" aria-label="Período">
                    <button
                        v-for="days in [7, 30, 90]"
                        :key="days"
                        type="button"
                        class="rounded px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="activeRange === days ? 'bg-foreground text-background' : 'text-muted-foreground hover:bg-muted'"
                        :aria-pressed="activeRange === days"
                        @click="setRange(days)"
                    >
                        {{ days }} días
                    </button>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :aria-expanded="showFilters"
                    aria-controls="report-filters"
                    @click="showFilters = !showFilters"
                >
                    <svg aria-hidden="true" viewBox="0 0 16 16" class="size-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M2.5 4h11M4.5 8h7M6.5 12h3" /></svg>
                    Más filtros
                    <span v-if="activeFilterCount" class="rounded-full bg-red-700 px-1.5 text-xs text-white">{{ activeFilterCount }}</span>
                </button>
                <button
                    v-if="activeFilterCount || activeRange !== 30"
                    type="button"
                    class="ml-auto rounded-md px-3 py-1.5 text-sm text-muted-foreground underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="clearFilters"
                >
                    Restablecer
                </button>
            </div>
            <form
                v-show="showFilters || dateError"
                id="report-filters"
                class="grid gap-4 border-t p-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6"
                novalidate
                @submit.prevent="applyFilters"
            >
                <label :class="label">
                    Desde
                    <input v-model="draft.from" :class="input" type="date" :aria-invalid="dateError ? 'true' : undefined" :aria-describedby="dateError ? 'report-date-error' : undefined" />
                </label>
                <label :class="label">
                    Hasta
                    <input v-model="draft.to" :class="input" type="date" :aria-invalid="dateError ? 'true' : undefined" :aria-describedby="dateError ? 'report-date-error' : undefined" />
                </label>
                <label :class="label">
                    Campaña
                    <select v-model="draft.run" :class="input">
                        <option :value="null">Todas</option>
                        <option v-for="option in options.campaigns" :key="option.id" :value="Number(option.id)">{{ option.label }}</option>
                    </select>
                </label>
                <label :class="label">
                    Segmento
                    <select v-model="draft.segment" :class="input">
                        <option :value="null">Todos</option>
                        <option v-for="option in options.segments" :key="option.id" :value="Number(option.id)">{{ option.label }}</option>
                    </select>
                </label>
                <label :class="label">
                    Sucursal
                    <select v-model="draft.branch" :class="input">
                        <option :value="null">Todas</option>
                        <option v-for="option in options.branches" :key="option.id" :value="String(option.id)">{{ option.label }}</option>
                    </select>
                </label>
                <label :class="label">
                    Género declarado
                    <select v-model="draft.gender" :class="input">
                        <option :value="null">Todos</option>
                        <option v-for="option in options.genders" :key="option.id" :value="String(option.id)">{{ option.label }}</option>
                    </select>
                </label>
                <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-3 2xl:col-span-6">
                    <button type="submit" class="inline-flex min-h-9 items-center rounded-md bg-red-700 px-4 text-sm font-medium text-white transition-colors hover:bg-red-800 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                        Aplicar
                    </button>
                    <p class="ml-auto text-xs text-muted-foreground">Fechas en hora de Panamá · máximo 366 días</p>
                </div>
                <p v-if="dateError" id="report-date-error" class="text-sm text-destructive sm:col-span-2 lg:col-span-3 2xl:col-span-6" role="alert">
                    {{ dateError }}
                </p>
            </form>
        </section>

        <!-- Sin actividad -->
        <section v-if="!hasActivity" class="mb-6 rounded-lg border border-dashed bg-card px-6 py-14 text-center">
            <h2 class="text-lg font-semibold">Aún no hay envíos en este período</h2>
            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                Cuando una campaña se envíe, aquí verás aperturas, clics, horarios de lectura y resultados por sucursal.
            </p>
            <div class="mt-5 flex justify-center gap-2">
                <button type="button" class="rounded-md border px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" @click="setRange(90)">
                    Ver últimos 90 días
                </button>
                <Link href="/newsletters" class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                    Ir a newsletters
                </Link>
            </div>
        </section>

        <template v-else>
            <!-- KPIs -->
            <section aria-label="Indicadores principales" class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <article v-for="kpi in kpis" :key="kpi.key" class="rounded-lg border bg-card p-4">
                    <p class="text-sm text-muted-foreground">{{ kpi.title }}</p>
                    <p class="mt-1.5 text-3xl font-semibold tracking-tight tabular-nums">{{ kpi.value }}</p>
                    <div v-if="kpi.bar !== null" class="mt-3 h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                        <div class="h-full rounded-full bg-[var(--viz-1)]" :style="{ width: `${Math.min(100, kpi.bar)}%` }" />
                    </div>
                    <div v-else class="mt-3 h-1.5" aria-hidden="true" />
                    <p class="mt-2 text-xs text-muted-foreground">{{ kpi.detail }}</p>
                </article>
            </section>

            <!-- Embudo + evolución -->
            <div class="mb-6 grid gap-6 lg:grid-cols-3">
                <section class="rounded-lg border bg-card p-5" aria-labelledby="funnel-title">
                    <h2 id="funnel-title" class="font-semibold">Embudo de interacción</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Personas únicas en cada paso</p>
                    <ol class="mt-5 space-y-4">
                        <li v-for="step in funnel" :key="step.label">
                            <div class="mb-1.5 flex items-baseline justify-between gap-2 text-sm">
                                <span class="font-medium">{{ step.label }}</span>
                                <span class="tabular-nums">
                                    <span class="font-semibold">{{ nf.format(step.value) }}</span>
                                    <span v-if="step.ofPrevious !== null" class="ml-1.5 text-xs text-muted-foreground">{{ percent(step.ofPrevious) }}</span>
                                </span>
                            </div>
                            <div class="h-2.5 rounded-full bg-muted">
                                <div class="h-full rounded-full bg-[var(--viz-1)]" :style="{ width: `${step.width}%` }" />
                            </div>
                        </li>
                    </ol>
                    <p class="mt-5 text-xs leading-5 text-muted-foreground">
                        El porcentaje compara cada paso con el anterior.
                    </p>
                </section>

                <section class="rounded-lg border bg-card p-5 lg:col-span-2" aria-labelledby="daily-title">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="daily-title" class="font-semibold">Aperturas y clics por día</h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">Primera apertura y primer clic de cada persona</p>
                        </div>
                        <ul class="flex gap-4 text-sm" aria-label="Leyenda">
                            <li class="flex items-center gap-2"><span class="h-0.5 w-4 rounded bg-[var(--viz-1)]" aria-hidden="true" />Aperturas <span class="font-semibold tabular-nums">{{ nf.format(dailyTotals.opens) }}</span></li>
                            <li class="flex items-center gap-2"><span class="h-0.5 w-4 rounded bg-[var(--viz-2)]" aria-hidden="true" />Clics <span class="font-semibold tabular-nums">{{ nf.format(dailyTotals.clicks) }}</span></li>
                        </ul>
                    </div>
                    <div class="relative mt-4">
                        <svg
                            :viewBox="`0 0 ${chart.w} ${chart.h}`"
                            class="h-auto w-full overflow-visible"
                            role="img"
                            :aria-label="`Aperturas y clics por día entre ${longDate(filters.from)} y ${longDate(filters.to)}`"
                            @mousemove="onChartMove"
                            @mouseleave="hoverDay = null"
                        >
                            <g class="viz-grid">
                                <line v-for="tick in yTicks" :key="`g${tick}`" :x1="chart.padL" :x2="chart.w - chart.padR" :y1="yAt(tick)" :y2="yAt(tick)" />
                            </g>
                            <g class="viz-axis" font-size="11">
                                <text v-for="tick in yTicks" :key="`y${tick}`" :x="chart.padL - 8" :y="yAt(tick) + 4" text-anchor="end">{{ nf.format(Math.round(tick)) }}</text>
                                <text v-for="tick in xTicks" :key="`x${tick.i}`" :x="xAt(tick.i)" :y="chart.h - 6" :text-anchor="tick.i === 0 ? 'start' : tick.i === daily.length - 1 ? 'end' : 'middle'">{{ tick.label }}</text>
                            </g>
                            <path :d="areaPath()" class="viz-area" />
                            <path :d="linePath('opens')" class="viz-line" stroke="var(--viz-1)" />
                            <path :d="linePath('clicks')" class="viz-line" stroke="var(--viz-2)" />
                            <g v-if="hoverDayData && hoverDay !== null">
                                <line class="viz-crosshair" :x1="xAt(hoverDay)" :x2="xAt(hoverDay)" :y1="chart.padT" :y2="chart.padT + plotH" />
                                <circle :cx="xAt(hoverDay)" :cy="yAt(hoverDayData.opens)" r="4.5" fill="var(--viz-1)" class="viz-dot" />
                                <circle :cx="xAt(hoverDay)" :cy="yAt(hoverDayData.clicks)" r="4.5" fill="var(--viz-2)" class="viz-dot" />
                            </g>
                        </svg>
                        <div
                            v-if="hoverDayData && hoverDay !== null"
                            class="pointer-events-none absolute top-0 z-10 min-w-36 rounded-md border bg-popover px-3 py-2 text-xs shadow-md"
                            :style="{ left: `${(xAt(hoverDay) / chart.w) * 100}%`, transform: hoverDay > daily.length / 2 ? 'translateX(calc(-100% - 12px))' : 'translateX(12px)' }"
                            role="status"
                        >
                            <p class="mb-1 font-semibold">{{ longDate(hoverDayData.date) }}</p>
                            <p class="flex items-center justify-between gap-4"><span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-[var(--viz-1)]" />Aperturas</span><span class="font-semibold tabular-nums">{{ nf.format(hoverDayData.opens) }}</span></p>
                            <p class="flex items-center justify-between gap-4"><span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-[var(--viz-2)]" />Clics</span><span class="font-semibold tabular-nums">{{ nf.format(hoverDayData.clicks) }}</span></p>
                        </div>
                    </div>
                    <button type="button" class="no-print mt-2 text-xs text-muted-foreground underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" :aria-expanded="showDailyTable" @click="showDailyTable = !showDailyTable">
                        {{ showDailyTable ? 'Ocultar tabla' : 'Ver como tabla' }}
                    </button>
                    <div v-if="showDailyTable" class="mt-2 max-h-64 overflow-auto rounded-md border">
                        <table class="w-full text-sm">
                            <thead class="sticky top-0 bg-muted text-xs text-muted-foreground"><tr><th class="px-3 py-2 text-left font-medium">Día</th><th class="px-3 py-2 text-right font-medium">Aperturas</th><th class="px-3 py-2 text-right font-medium">Clics</th></tr></thead>
                            <tbody class="divide-y">
                                <tr v-for="d in daily.filter((row) => row.opens || row.clicks)" :key="d.date"><td class="px-3 py-1.5">{{ longDate(d.date) }}</td><td class="px-3 py-1.5 text-right tabular-nums">{{ nf.format(d.opens) }}</td><td class="px-3 py-1.5 text-right tabular-nums">{{ nf.format(d.clicks) }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <!-- Horarios -->
            <div class="mb-6 grid gap-6 lg:grid-cols-3">
                <section class="rounded-lg border bg-card p-5 lg:col-span-2" aria-labelledby="hours-title">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="hours-title" class="font-semibold">¿A qué hora abren?</h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">Aperturas por hora del día, hora de Panamá</p>
                        </div>
                        <p v-if="bestHour" class="rounded-md bg-muted px-3 py-1.5 text-sm">
                            Hora con más aperturas: <strong>{{ hourLabel(bestHour.hour) }}</strong>
                        </p>
                    </div>
                    <div class="relative mt-5">
                        <div class="flex h-40 items-end gap-[2px]" role="img" :aria-label="bestHour ? `La hora con más aperturas es ${hourLabel(bestHour.hour)}` : 'Sin aperturas registradas'">
                            <div
                                v-for="h in hours"
                                :key="h.hour"
                                class="group relative flex h-full flex-1 items-end"
                                @mouseenter="hoverHour = h.hour"
                                @mouseleave="hoverHour = null"
                            >
                                <div
                                    class="w-full rounded-t-[4px] transition-opacity"
                                    :class="[bestHour && h.hour === bestHour.hour ? 'bg-[var(--viz-1)]' : 'bg-[var(--viz-1-soft)]', hoverHour !== null && hoverHour !== h.hour ? 'opacity-60' : '']"
                                    :style="{ height: `${(h.opens / hoursMax) * 100}%`, minHeight: h.opens ? '3px' : '0' }"
                                />
                                <div v-if="hoverHour === h.hour" class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 -translate-x-1/2 rounded-md border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap shadow-md">
                                    <p class="font-semibold">{{ hourLabel(h.hour) }}</p>
                                    <p>{{ nf.format(h.opens) }} aperturas · {{ nf.format(h.clicks) }} clics</p>
                                </div>
                            </div>
                        </div>
                        <div class="mt-1.5 flex justify-between border-t pt-1.5 text-[11px] text-muted-foreground" aria-hidden="true">
                            <span>12 a. m.</span><span>6 a. m.</span><span>12 p. m.</span><span>6 p. m.</span><span>11 p. m.</span>
                        </div>
                    </div>
                </section>

                <section class="rounded-lg border bg-card p-5" aria-labelledby="days-title">
                    <h2 id="days-title" class="font-semibold">Por día de la semana</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        <template v-if="bestDay">Más aperturas el <strong class="text-foreground">{{ weekdayNames[bestDay.day - 1].toLowerCase() }}</strong></template>
                        <template v-else>Sin aperturas registradas</template>
                    </p>
                    <ul class="mt-4 space-y-2.5">
                        <li v-for="d in weekdays" :key="d.day" class="grid grid-cols-[5.5rem_1fr_2.5rem] items-center gap-3 text-sm">
                            <span class="text-muted-foreground">{{ weekdayNames[d.day - 1] }}</span>
                            <span class="h-2 rounded-full bg-muted"><span class="block h-full rounded-full" :class="bestDay && d.day === bestDay.day ? 'bg-[var(--viz-1)]' : 'bg-[var(--viz-1-soft)]'" :style="{ width: `${(d.opens / weekdaysMax) * 100}%` }" /></span>
                            <span class="text-right font-medium tabular-nums">{{ nf.format(d.opens) }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- Sucursales + enlaces -->
            <div class="mb-6 grid gap-6 lg:grid-cols-5">
                <section class="overflow-hidden rounded-lg border bg-card lg:col-span-3" aria-labelledby="branches-title">
                    <div class="px-5 pt-5 pb-3">
                        <h2 id="branches-title" class="font-semibold">Resultados por sucursal</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">Según la sucursal asociada a cada cliente; un cliente puede contar en varias</p>
                    </div>
                    <div v-if="branches.length" class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-sm">
                            <thead class="border-y bg-muted/50 text-xs text-muted-foreground">
                                <tr>
                                    <th scope="col" class="px-5 py-2.5 text-left font-medium">Sucursal</th>
                                    <th scope="col" class="px-3 py-2.5 text-right font-medium">Enviados</th>
                                    <th scope="col" class="px-3 py-2.5 text-left font-medium">Apertura</th>
                                    <th scope="col" class="px-3 py-2.5 text-right font-medium">Clics</th>
                                    <th scope="col" class="px-5 py-2.5 text-right font-medium">CTR</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="b in branches" :key="b.name" class="hover:bg-muted/30">
                                    <th scope="row" class="px-5 py-2.5 text-left font-medium">{{ b.name }}</th>
                                    <td class="px-3 py-2.5 text-right tabular-nums">{{ nf.format(b.recipients) }}</td>
                                    <td class="px-3 py-2.5">
                                        <div class="flex items-center gap-2">
                                            <span class="h-2 w-24 rounded-full bg-muted"><span class="block h-full rounded-full bg-[var(--viz-1)]" :style="{ width: `${((b.openRate ?? 0) / branchMaxRate) * 100}%` }" /></span>
                                            <span class="w-12 tabular-nums">{{ percent(b.openRate) }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums">{{ nf.format(b.clicks) }}</td>
                                    <td class="px-5 py-2.5 text-right tabular-nums">{{ percent(b.ctr) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="px-5 pb-5 text-sm text-muted-foreground">Los destinatarios de este período no tienen sucursal asignada.</p>
                </section>

                <section class="rounded-lg border bg-card p-5 lg:col-span-2" aria-labelledby="links-title">
                    <h2 id="links-title" class="font-semibold">Enlaces más pulsados</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Personas únicas por enlace</p>
                    <ol v-if="links.length" class="mt-4 space-y-3.5">
                        <li v-for="link in links" :key="link.url">
                            <div class="mb-1 flex items-baseline justify-between gap-3 text-sm">
                                <a :href="link.url" target="_blank" rel="noopener noreferrer" class="truncate font-medium hover:underline" :title="link.url">{{ link.label }}</a>
                                <span class="shrink-0 tabular-nums"><span class="font-semibold">{{ nf.format(link.clicks) }}</span><span class="ml-1.5 text-xs text-muted-foreground">{{ percent(rate(link.clicks, linksTotal), 0) }}</span></span>
                            </div>
                            <div class="h-2 rounded-full bg-muted"><div class="h-full rounded-full bg-[var(--viz-2)]" :style="{ width: `${(link.clicks / linksMax) * 100}%` }" /></div>
                        </li>
                    </ol>
                    <p v-else class="mt-4 text-sm text-muted-foreground">
                        Todavía no hay clics por enlace. Activa “Medir clics” en el newsletter antes de enviarlo.
                    </p>
                </section>
            </div>
        </template>

        <!-- Campañas -->
        <section aria-labelledby="campaigns-heading" class="overflow-hidden rounded-lg border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div>
                    <h2 id="campaigns-heading" class="font-semibold">Detalle por envío</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">{{ nf.format(runs.total) }} {{ runs.total === 1 ? 'envío' : 'envíos' }} en el período</p>
                </div>
            </div>
            <div v-if="runRows.length" class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-left text-sm">
                    <thead class="border-y bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 font-medium">Campaña</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Fecha</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Estado</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-medium">Enviados</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Apertura</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">CTR</th>
                            <th scope="col" class="px-5 py-2.5 text-right font-medium">Bajas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="run in runRows" :key="run.run_id" class="align-middle hover:bg-muted/30">
                            <td class="max-w-80 px-5 py-3">
                                <p class="font-medium">{{ run.campaign_name }}</p>
                                <p class="truncate text-xs text-muted-foreground" :title="run.subject">{{ run.subject }}</p>
                                <p class="mt-0.5 text-xs text-muted-foreground">{{ run.segment_name }} · envío #{{ run.run_id }}</p>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap text-muted-foreground">{{ dateTime(run.created_at) }}</td>
                            <td class="px-3 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="status(run.status).tone">{{ status(run.status).label }}</span></td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ nf.format(run.sent) }}
                                <span class="block text-xs text-muted-foreground">de {{ nf.format(run.eligible) }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="h-1.5 w-16 rounded-full bg-muted"><span class="block h-full rounded-full bg-[var(--viz-1)]" :style="{ width: `${Math.min(100, rate(run.unique_opens, run.sent) ?? 0)}%` }" /></span>
                                    <span class="tabular-nums">{{ percent(rate(run.unique_opens, run.sent)) }}</span>
                                </div>
                                <span class="text-xs text-muted-foreground">{{ people(run.unique_opens) }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="h-1.5 w-16 rounded-full bg-muted"><span class="block h-full rounded-full bg-[var(--viz-2)]" :style="{ width: `${Math.min(100, rate(run.unique_clicks, run.sent) ?? 0)}%` }" /></span>
                                    <span class="tabular-nums">{{ percent(rate(run.unique_clicks, run.sent)) }}</span>
                                </div>
                                <span class="text-xs text-muted-foreground">{{ people(run.unique_clicks) }}</span>
                            </td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ nf.format(run.unsubscribes) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="border-t px-6 py-10 text-center text-sm text-muted-foreground">No hay envíos con estos filtros.</div>
            <nav v-if="runs.last_page > 1" aria-label="Paginación de envíos" class="no-print flex items-center justify-between border-t px-5 py-3">
                <p class="text-sm text-muted-foreground">Página {{ runs.current_page }} de {{ runs.last_page }}</p>
                <div class="flex gap-2">
                    <Link
                        v-for="link in runs.links.slice(0, 1).concat(runs.links.slice(-1))"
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

        <!-- Metodología -->
        <details class="mt-6 rounded-lg border bg-card px-5 py-4 text-sm">
            <summary class="cursor-pointer font-medium">Cómo se calculan estas cifras</summary>
            <ul class="mt-3 list-disc space-y-1.5 pl-5 text-muted-foreground">
                <li>
                    <strong class="text-foreground">Tasas sobre {{ baseLabel }}.</strong>
                    <template v-if="summary.rate_base === 'accepted'">
                        El servidor SMTP no devuelve confirmación de entrega, así que la apertura y el CTR se calculan sobre los correos que el servidor aceptó.
                    </template>
                    <template v-else>Se usan las entregas confirmadas por el proveedor.</template>
                </li>
                <li><strong class="text-foreground">Aperturas</strong> se detectan con una imagen invisible. Apple Mail y algunos antivirus la cargan solos, y quien bloquea imágenes no cuenta: tómalas como estimación.</li>
                <li><strong class="text-foreground">Clics</strong> cuentan cada persona una vez por envío; en “Enlaces más pulsados” cuenta una vez por enlace.</li>
                <li>Rebotes y quejas requieren un proveedor que envíe esos avisos; con el SMTP actual no están disponibles.</li>
            </ul>
        </details>
    </main>
</template>

<style scoped>
.report {
    --viz-1: #257de0;
    --viz-1-soft: #a9cbf2;
    --viz-2: #f47230;
    --viz-grid: #e7e7e7;
    --viz-axis: #737373;
    --viz-surface: #ffffff;
}
.viz-grid line {
    stroke: var(--viz-grid);
    stroke-width: 1;
}
.viz-axis text {
    fill: var(--viz-axis);
}
.viz-line {
    fill: none;
    stroke-width: 2;
    stroke-linejoin: round;
    stroke-linecap: round;
    vector-effect: non-scaling-stroke;
}
.viz-area {
    fill: var(--viz-1);
    opacity: 0.08;
}
.viz-crosshair {
    stroke: var(--viz-axis);
    stroke-width: 1;
    stroke-dasharray: 3 3;
}
.viz-dot {
    stroke: var(--viz-surface);
    stroke-width: 2;
}
@media print {
    .no-print {
        display: none !important;
    }
    .report {
        max-width: none;
        padding: 0;
    }
    section,
    details {
        break-inside: avoid;
    }
    details {
        display: block;
    }
}
</style>

<style>
.dark .report {
    --viz-1: #338ced;
    --viz-1-soft: #24507f;
    --viz-2: #e76624;
    --viz-grid: #2e2e2e;
    --viz-axis: #9c9c9c;
    --viz-surface: #0a0a0a;
}
</style>
