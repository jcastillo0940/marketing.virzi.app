<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Tag = {
    id: number;
    name: string;
    tag_key: string;
    archived_at: string | null;
    contacts_count: number;
    segment_versions_count: number;
};
const props = defineProps<{
    tags: {
        data: Tag[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    filter: 'active' | 'archived';
}>();

const editing = ref<number | null>(null);
const archiving = ref<Tag | null>(null);
const status = ref('');
const form = useForm({ name: '' });

function select(tag?: Tag) {
    editing.value = tag?.id ?? null;
    form.name = tag?.name ?? '';
    form.clearErrors();
    status.value = '';
}

function submit() {
    const id = editing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            select();
            status.value = id ? 'Etiqueta actualizada.' : 'Etiqueta creada.';
        },
    };
    if (id) form.patch(`/tags/${id}`, options);
    else form.post('/tags', options);
}

function archive() {
    if (!archiving.value) return;
    const tag = archiving.value;
    form.transform(() => ({})).post(`/tags/${tag.id}/archive`, {
        preserveScroll: true,
        onSuccess: () => {
            archiving.value = null;
            form.reset();
        },
    });
}

function restore(tag: Tag) {
    form.transform(() => ({})).post(`/tags/${tag.id}/restore`, {
        preserveScroll: true,
        onSuccess: () => (status.value = 'Etiqueta restaurada.'),
    });
}
</script>

<template>
    <Head title="Etiquetas" />
    <main class="mx-auto w-full max-w-7xl space-y-6 px-5 py-8 sm:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-muted-foreground">
                    Audiencias
                </p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                    Etiquetas
                </h1>
                <p class="mt-2 max-w-2xl text-sm text-muted-foreground">
                    Administra una taxonomía compartida. Archivar una etiqueta
                    conserva el historial y permite restaurarla.
                </p>
            </div>
            <nav class="flex gap-2 text-sm" aria-label="Filtro de etiquetas">
                <Link
                    href="/tags?filter=active"
                    :aria-current="filter === 'active' ? 'page' : undefined"
                    class="rounded-md border px-3 py-2"
                    >Activas</Link
                >
                <Link
                    href="/tags?filter=archived"
                    :aria-current="filter === 'archived' ? 'page' : undefined"
                    class="rounded-md border px-3 py-2"
                    >Archivadas</Link
                >
            </nav>
        </header>

        <p
            v-if="status"
            role="status"
            class="rounded-md border bg-card px-4 py-3 text-sm"
        >
            {{ status }}
        </p>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <section
                class="overflow-x-auto rounded-lg border bg-card"
                aria-label="Catálogo de etiquetas"
            >
                <table class="w-full min-w-[42rem] text-left text-sm">
                    <thead class="border-b bg-muted/60">
                        <tr>
                            <th scope="col" class="p-3 font-medium">Nombre</th>
                            <th scope="col" class="p-3 font-medium">
                                Contactos
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                Versiones de segmento
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                Estado y acciones
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="tag in tags.data" :key="tag.id">
                            <td class="p-3">
                                <span class="font-medium">{{ tag.name }}</span>
                                <span
                                    class="mt-0.5 block text-xs text-muted-foreground"
                                    >{{ tag.tag_key }}</span
                                >
                            </td>
                            <td class="p-3">{{ tag.contacts_count }}</td>
                            <td class="p-3">
                                {{ tag.segment_versions_count }}
                            </td>
                            <td class="p-3">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="text-muted-foreground">{{
                                        tag.archived_at ? 'Archivada' : 'Activa'
                                    }}</span>
                                    <button
                                        v-if="!tag.archived_at"
                                        type="button"
                                        class="underline underline-offset-4"
                                        @click="select(tag)"
                                    >
                                        Renombrar
                                    </button>
                                    <button
                                        v-if="!tag.archived_at"
                                        type="button"
                                        class="text-destructive underline underline-offset-4"
                                        @click="archiving = tag"
                                    >
                                        Archivar
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="underline underline-offset-4"
                                        :disabled="form.processing"
                                        @click="restore(tag)"
                                    >
                                        Restaurar
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="tags.data.length === 0">
                            <td
                                colspan="4"
                                class="p-8 text-center text-muted-foreground"
                            >
                                {{
                                    filter === 'active'
                                        ? 'No hay etiquetas activas.'
                                        : 'No hay etiquetas archivadas.'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <nav
                    class="flex items-center gap-4 border-t p-3 text-sm"
                    aria-label="Paginación de etiquetas"
                >
                    <Link
                        v-if="tags.prev_page_url"
                        :href="tags.prev_page_url"
                        class="underline"
                        >Anterior</Link
                    >
                    <span
                        >Página {{ tags.current_page }} de
                        {{ tags.last_page }}</span
                    >
                    <Link
                        v-if="tags.next_page_url"
                        :href="tags.next_page_url"
                        class="underline"
                        >Siguiente</Link
                    >
                </nav>
            </section>

            <form
                class="space-y-4 rounded-lg border bg-card p-5"
                @submit.prevent="submit"
            >
                <div>
                    <h2 class="font-semibold">
                        {{ editing ? 'Renombrar etiqueta' : 'Nueva etiqueta' }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        El nombre normalizado debe ser único.
                    </p>
                </div>
                <label class="block space-y-1.5 text-sm">
                    <span>Nombre</span>
                    <input
                        v-model="form.name"
                        required
                        maxlength="80"
                        autocomplete="off"
                        class="block w-full rounded-md border bg-background px-3 py-2"
                    />
                    <span
                        v-if="form.errors.name"
                        role="alert"
                        class="block text-destructive"
                        >{{ form.errors.name }}</span
                    >
                </label>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="rounded-md bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{
                            form.processing
                                ? 'Guardando…'
                                : editing
                                  ? 'Guardar nombre'
                                  : 'Crear etiqueta'
                        }}
                    </button>
                    <button
                        v-if="editing"
                        type="button"
                        class="rounded-md border px-4 py-2.5 text-sm"
                        @click="select()"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </div>
    </main>

    <Dialog
        :open="archiving !== null"
        @update:open="
            (open) => {
                if (!open) archiving = null;
            }
        "
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Archivar «{{ archiving?.name }}»</DialogTitle>
                <DialogDescription>
                    Dejará de estar disponible para nuevas asignaciones y
                    reglas. Sus asignaciones y versiones guardadas se
                    conservarán. Puedes restaurarla más adelante.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <button
                    type="button"
                    class="rounded-md border px-4 py-2"
                    @click="archiving = null"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    class="rounded-md bg-destructive px-4 py-2 font-medium text-destructive-foreground disabled:opacity-50"
                    :disabled="form.processing"
                    @click="archive"
                >
                    {{ form.processing ? 'Archivando…' : 'Archivar etiqueta' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
