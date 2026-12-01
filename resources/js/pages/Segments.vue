<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SegmentRuleNode, {
    type Choice,
    type SegmentGroup,
    type SegmentNode,
} from '@/components/SegmentRuleNode.vue';

type Page<T> = {
    data: T[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    segments: Page<Choice> | null;
    lists: Choice[];
    branches: Choice[];
    tags: Choice[];
    selected:
        | (Choice & { version: number; list_id: number; rules: SegmentGroup })
        | null;
    recipients: Page<{
        id: number;
        email: string;
        first_name: string | null;
        last_name: string | null;
    }> | null;
}>();

const form = useForm({
    name: props.selected?.name ?? '',
    list_id: props.selected?.list_id ?? (null as number | null),
});
const rules = ref<SegmentGroup>({
    ...(props.selected?.rules ?? {
        type: 'group' as const,
        operator: 'all' as const,
        children: [],
    }),
});
const totalNodes = computed(() => countNodes(rules.value));
const errors = computed(() => form.errors as Record<string, string>);

function submit() {
    form.transform((data) => ({ ...data, rules: rules.value }));
    if (props.selected) {
        form.patch(`/segments/${props.selected.id}`);
    } else {
        form.post('/segments');
    }
}

function countNodes(node: SegmentNode): number {
    return node.type === 'group'
        ? 1 +
              node.children.reduce(
                  (total, child) => total + countNodes(child),
                  0,
              )
        : 1;
}
</script>

<template>
    <Head title="Segmentos" />
    <main class="mx-auto w-full max-w-7xl space-y-6 px-5 py-8 sm:px-8">
        <header>
            <p class="text-sm font-medium text-muted-foreground">Audiencias</p>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                Segmentos
            </h1>
            <p class="mt-2 max-w-3xl text-sm text-muted-foreground">
                Combina condiciones con grupos de todas o cualquiera para
                previsualizar contactos con consentimiento vigente.
            </p>
        </header>

        <div
            v-if="segments"
            class="grid items-start gap-6 xl:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.5fr)]"
        >
            <section class="rounded-lg border bg-card p-5">
                <h2 class="font-semibold">Segmentos guardados</h2>
                <ul v-if="segments.data.length" class="mt-3 divide-y text-sm">
                    <li
                        v-for="segment in segments.data"
                        :key="segment.id"
                        class="py-3"
                    >
                        <Link
                            :href="`/segments/${segment.id}`"
                            class="font-medium text-primary underline-offset-4 hover:underline"
                            >{{ segment.name }}</Link
                        >
                    </li>
                </ul>
                <p
                    v-else
                    class="mt-3 rounded-md bg-muted/60 px-3 py-4 text-sm text-muted-foreground"
                >
                    Todavía no hay segmentos. Crea uno para elegir la audiencia
                    de una newsletter.
                </p>
                <nav
                    class="mt-4 flex gap-4 text-sm"
                    aria-label="Paginación de segmentos"
                >
                    <Link
                        v-if="segments.prev_page_url"
                        :href="segments.prev_page_url"
                        class="underline underline-offset-4"
                        >Anterior</Link
                    >
                    <Link
                        v-if="segments.next_page_url"
                        :href="segments.next_page_url"
                        class="underline underline-offset-4"
                        >Siguiente</Link
                    >
                </nav>
            </section>

            <form
                class="space-y-5 rounded-lg border bg-card p-5"
                @submit.prevent="submit"
            >
                <div>
                    <h2 class="text-lg font-semibold">Nuevo segmento</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        La elegibilidad siempre requiere suscripción vigente y
                        excluye contactos archivados o suprimidos.
                    </p>
                </div>

                <p
                    v-if="!lists.length"
                    class="rounded-md border border-dashed p-4 text-sm"
                >
                    <Link
                        href="/audience"
                        class="font-medium text-primary underline underline-offset-4"
                        >Crea una lista</Link
                    >
                    antes de definir el segmento.
                </p>
                <label class="block space-y-1.5 text-sm"
                    ><span>Nombre del segmento</span
                    ><input
                        v-model="form.name"
                        class="block w-full rounded-md border bg-background px-3 py-2"
                        maxlength="120"
                        autocomplete="off"
                        required
                    /><span
                        v-if="form.errors.name"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.name }}</span
                    ></label
                >
                <label class="block max-w-xl space-y-1.5 text-sm"
                    ><span>Lista o tema de consentimiento</span>
                    <select
                        v-model="form.list_id"
                        class="block w-full rounded-md border bg-background px-3 py-2"
                        required
                    >
                        <option :value="null" disabled>
                            Selecciona una lista
                        </option>
                        <option
                            v-for="list in lists"
                            :key="list.id"
                            :value="list.id"
                        >
                            {{ list.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.list_id"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.list_id }}</span
                    >
                </label>

                <fieldset class="space-y-2">
                    <legend class="mb-2 text-sm font-semibold">
                        Condiciones de audiencia
                    </legend>
                    <SegmentRuleNode
                        :node="rules"
                        :depth="1"
                        :total-nodes="totalNodes"
                        :branches="branches"
                        :tags="tags"
                    />
                    <p
                        v-if="errors.rules"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ errors.rules }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Hasta 40 elementos y 4 niveles. Los valores y operadores
                        disponibles se validan en el servidor.
                    </p>
                </fieldset>

                <ul
                    v-if="
                        form.hasErrors &&
                        !errors.rules &&
                        !errors.name &&
                        !errors.list_id
                    "
                    class="text-sm text-destructive"
                    role="alert"
                >
                    <li v-for="(error, field) in errors" :key="field">
                        {{ error }}
                    </li>
                </ul>
                <div class="flex flex-wrap items-center gap-3 border-t pt-4">
                    <button
                        type="submit"
                        class="rounded-md bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="form.processing || !lists.length"
                    >
                        {{
                            form.processing
                                ? 'Guardando…'
                                : 'Guardar y revisar destinatarios'
                        }}
                    </button>
                    <span class="text-sm text-muted-foreground"
                        >{{ totalNodes - 1 }} condición(es) o grupo(s)</span
                    >
                </div>
            </form>
        </div>

        <section
            v-if="selected && recipients"
            class="space-y-4 rounded-lg border bg-card p-5"
        >
            <Link
                href="/segments"
                class="text-sm text-primary underline underline-offset-4"
                >Volver a segmentos</Link
            >
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-sm text-muted-foreground">
                        Vista previa de la versión {{ selected.version }}
                    </p>
                    <h2 class="mt-1 text-xl font-semibold">
                        {{ selected.name }}
                    </h2>
                </div>
                <p class="text-sm font-medium">
                    {{ recipients.total }} destinatarios elegibles
                </p>
            </div>
            <form
                class="space-y-5 rounded-lg border bg-background p-5"
                @submit.prevent="submit"
            >
                <div>
                    <h3 class="text-lg font-semibold">Editar segmento</h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Guardar crea la versión {{ selected.version + 1 }}. Las
                        newsletters que usan versiones anteriores conservan sus
                        reglas.
                    </p>
                </div>
                <label class="block max-w-xl space-y-1.5 text-sm">
                    <span>Nombre</span>
                    <input
                        v-model="form.name"
                        class="block w-full rounded-md border bg-card px-3 py-2"
                        maxlength="120"
                        required
                    />
                    <span
                        v-if="form.errors.name"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.name }}</span
                    >
                </label>
                <label class="block max-w-xl space-y-1.5 text-sm">
                    <span>Lista o tema de consentimiento</span>
                    <select
                        v-model="form.list_id"
                        class="block w-full rounded-md border bg-card px-3 py-2"
                        required
                    >
                        <option :value="null" disabled>
                            Selecciona una lista
                        </option>
                        <option
                            v-for="list in lists"
                            :key="list.id"
                            :value="list.id"
                        >
                            {{ list.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.list_id"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.list_id }}</span
                    >
                </label>
                <fieldset class="space-y-2">
                    <legend class="text-sm font-semibold">
                        Condiciones de audiencia
                    </legend>
                    <SegmentRuleNode
                        :node="rules"
                        :depth="1"
                        :total-nodes="totalNodes"
                        :branches="branches"
                        :tags="tags"
                    />
                    <p
                        v-if="errors.rules"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ errors.rules }}
                    </p>
                </fieldset>
                <ul
                    v-if="form.hasErrors && !errors.rules"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    <li v-for="(error, field) in errors" :key="field">
                        {{ error }}
                    </li>
                </ul>
                <button
                    type="submit"
                    class="rounded-md bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{
                        form.processing
                            ? 'Guardando…'
                            : `Guardar versión ${selected.version + 1}`
                    }}
                </button>
            </form>
            <div
                v-if="recipients.data.length"
                class="overflow-x-auto rounded-md border"
            >
                <table class="w-full min-w-[28rem] text-left text-sm">
                    <thead class="border-b bg-muted/60">
                        <tr>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Correo
                            </th>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Nombre
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="contact in recipients.data"
                            :key="contact.id"
                        >
                            <td class="max-w-sm px-3 py-2.5 break-all">
                                {{ contact.email }}
                            </td>
                            <td class="px-3 py-2.5">
                                {{
                                    [contact.first_name, contact.last_name]
                                        .filter(Boolean)
                                        .join(' ') || '—'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="rounded-md bg-muted/60 px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No hay contactos elegibles para estas reglas y esta lista.
            </p>
            <nav
                class="flex gap-4 text-sm"
                aria-label="Paginación de destinatarios"
            >
                <Link
                    v-if="recipients.prev_page_url"
                    :href="recipients.prev_page_url"
                    class="underline underline-offset-4"
                    >Anterior</Link
                >
                <Link
                    v-if="recipients.next_page_url"
                    :href="recipients.next_page_url"
                    class="underline underline-offset-4"
                    >Siguiente</Link
                >
            </nav>
        </section>
    </main>
</template>
