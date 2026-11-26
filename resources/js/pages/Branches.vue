<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Branch = { id: number; code: string; name: string; active: boolean };

defineProps<{
    branches: {
        data: Branch[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
}>();

const editing = ref<number | null>(null);
const status = ref('');
const form = useForm({ code: '', name: '', active: true });

function select(branch?: Branch) {
    editing.value = branch?.id ?? null;
    form.code = branch?.code ?? '';
    form.name = branch?.name ?? '';
    form.active = branch?.active ?? true;
    form.clearErrors();
    status.value = '';
}

function submit() {
    const id = editing.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            select();
            status.value = id ? 'Sucursal actualizada.' : 'Sucursal creada.';
        },
    };
    if (id) {
        form.patch(`/branches/${id}`, options);
    } else {
        form.post('/branches', options);
    }
}
</script>

<template>
    <Head title="Sucursales" />
    <main class="mx-auto w-full max-w-6xl px-5 py-10 sm:px-10">
        <h1 class="mb-7 text-3xl font-semibold tracking-tight">Sucursales</h1>
        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <section aria-label="Directorio de sucursales" class="min-w-0">
                <div class="overflow-x-auto rounded-lg border bg-card">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-muted">
                            <tr>
                                <th scope="col" class="p-3">Código</th>
                                <th scope="col" class="p-3">Sucursal</th>
                                <th scope="col" class="p-3">Estado</th>
                                <th scope="col" class="p-3">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="branch in branches.data"
                                :key="branch.id"
                            >
                                <td class="p-3 font-mono">{{ branch.code }}</td>
                                <td class="p-3 font-medium">
                                    {{ branch.name }}
                                </td>
                                <td class="p-3">
                                    {{ branch.active ? 'Activa' : 'Inactiva' }}
                                </td>
                                <td class="p-3">
                                    <button
                                        type="button"
                                        class="underline"
                                        :aria-label="`Editar ${branch.name}`"
                                        @click="select(branch)"
                                    >
                                        Editar
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="branches.data.length === 0">
                                <td colspan="4" class="p-4">
                                    Todavía no hay sucursales.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    class="mt-5 flex gap-4 text-sm"
                    aria-label="Paginación de sucursales"
                >
                    <Link
                        v-if="branches.prev_page_url"
                        :href="branches.prev_page_url"
                        class="underline"
                        >Anterior</Link
                    >
                    <span
                        >Página {{ branches.current_page }} de
                        {{ branches.last_page }}</span
                    >
                    <Link
                        v-if="branches.next_page_url"
                        :href="branches.next_page_url"
                        class="underline"
                        >Siguiente</Link
                    >
                </nav>
            </section>
            <form
                class="space-y-4 self-start rounded-lg border bg-card p-5"
                @submit.prevent="submit"
            >
                <h2 class="font-semibold">
                    {{ editing ? 'Editar sucursal' : 'Nueva sucursal' }}
                </h2>
                <p
                    v-if="status"
                    class="text-sm text-green-700 dark:text-green-300"
                    role="status"
                >
                    {{ status }}
                </p>
                <label class="block space-y-1 text-sm">
                    <span>Código</span>
                    <input
                        v-model="form.code"
                        class="block w-full rounded-md border bg-background px-3 py-2"
                        type="text"
                        required
                        maxlength="32"
                    />
                    <span
                        v-if="form.errors.code"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.code }}</span
                    >
                </label>
                <label class="block space-y-1 text-sm">
                    <span>Nombre</span>
                    <input
                        v-model="form.name"
                        class="block w-full rounded-md border bg-background px-3 py-2"
                        type="text"
                        required
                        maxlength="150"
                    />
                    <span
                        v-if="form.errors.name"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.name }}</span
                    >
                </label>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="form.active" type="checkbox" />
                    Activa</label
                >
                <div class="flex flex-wrap items-center gap-4">
                    <button
                        type="submit"
                        class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{
                            form.processing ? 'Guardando…' : 'Guardar sucursal'
                        }}
                    </button>
                    <button
                        v-if="editing"
                        type="button"
                        class="text-sm underline"
                        @click="select()"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </div>
    </main>
</template>
