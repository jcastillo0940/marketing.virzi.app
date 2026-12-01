<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Branch = { id: number; name: string };
type Tag = {
    id: number;
    name: string;
    tag_key: string;
    archived_at?: string | null;
};
type Contact = {
    id: number;
    email: string;
    first_name: string | null;
    last_name: string | null;
    phone: string | null;
    date_of_birth: string | null;
    province: string | null;
    contact_type: string | null;
    company: string | null;
    origin: string | null;
    gender: string;
    archived: boolean;
    preferred_branch_id: number | null;
    tags?: Tag[];
    branches?: Branch[];
};

const props = defineProps<{
    contacts: {
        data: Contact[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    branches: Branch[];
    tagOptions: Tag[];
    canManage: boolean;
    search: string;
}>();

const search = ref(props.search);
const editing = ref<number | null>(null);
const status = ref('');
const form = useForm({
    email: '',
    first_name: '',
    last_name: '',
    phone: '',
    date_of_birth: '',
    province: '',
    contact_type: '',
    company: '',
    origin: '',
    tags: [] as string[],
    gender: 'unspecified',
    archived: false,
    branch_ids: [] as number[],
    preferred_branch_id: null as number | null,
});

function select(contact?: Contact) {
    editing.value = contact?.id ?? null;
    form.email = contact?.email ?? '';
    form.first_name = contact?.first_name ?? '';
    form.last_name = contact?.last_name ?? '';
    form.phone = contact?.phone ?? '';
    form.date_of_birth = contact?.date_of_birth?.slice(0, 10) ?? '';
    form.province = contact?.province ?? '';
    form.contact_type = contact?.contact_type ?? '';
    form.company = contact?.company ?? '';
    form.origin = contact?.origin ?? '';
    form.tags = contact?.tags?.map(({ name }) => name) ?? [];
    form.gender = contact?.gender ?? 'unspecified';
    form.archived = contact?.archived ?? false;
    form.branch_ids = contact?.branches?.map(({ id }) => id) ?? [];
    form.preferred_branch_id = contact?.preferred_branch_id ?? null;
    status.value = '';
    form.clearErrors();
}

function submit() {
    if (!form.branch_ids.includes(form.preferred_branch_id ?? 0)) {
        form.preferred_branch_id = null;
    }
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            select();
            status.value = 'Contacto guardado.';
        },
    };
    if (editing.value) {
        form.patch(`/contacts/${editing.value}`, options);
    } else {
        form.post('/contacts', options);
    }
}

function updateTags(event: Event) {
    if (event.target instanceof HTMLInputElement) {
        form.tags = event.target.value
            .split(',')
            .map((tag) => tag.trim())
            .filter(Boolean)
            .slice(0, 20);
    }
}
</script>

<template>
    <Head title="Contactos" />
    <main class="mx-auto w-full max-w-7xl px-5 py-10 sm:px-10">
        <h1 class="mb-6 text-3xl font-semibold tracking-tight">Contactos</h1>
        <div
            class="grid gap-6"
            :class="{ 'lg:grid-cols-[minmax(0,1fr)_20rem]': canManage }"
        >
            <section class="min-w-0" aria-label="Directorio de contactos">
                <form
                    class="mb-4 flex gap-2"
                    @submit.prevent="
                        router.get('/contacts', search ? { q: search } : {})
                    "
                >
                    <input
                        v-model="search"
                        aria-label="Nombre o correo"
                        placeholder="Nombre o correo"
                        maxlength="120"
                        class="min-w-0 rounded-md border px-3 py-2"
                    />
                    <button class="rounded-md border px-4 py-2" type="submit">
                        Buscar
                    </button>
                </form>
                <div class="overflow-x-auto rounded-lg border bg-card">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-muted">
                            <tr>
                                <th scope="col" class="p-3">Contacto</th>
                                <th scope="col" class="p-3">Estado</th>
                                <th v-if="canManage" scope="col" class="p-3">
                                    Acción
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="contact in contacts.data"
                                :key="contact.id"
                            >
                                <td class="p-3">
                                    <span
                                        v-if="
                                            contact.first_name ||
                                            contact.last_name
                                        "
                                        class="block font-medium"
                                        >{{ contact.first_name }}
                                        {{ contact.last_name }}</span
                                    >
                                    {{ contact.email }}
                                    <span
                                        v-if="contact.tags?.length"
                                        class="mt-1 flex flex-wrap gap-1"
                                    >
                                        <span
                                            v-for="tag in contact.tags"
                                            :key="tag.id"
                                            class="rounded-full bg-muted px-2 py-0.5 text-xs"
                                            :class="
                                                tag.archived_at
                                                    ? 'line-through opacity-70'
                                                    : ''
                                            "
                                            >{{ tag.name
                                            }}{{
                                                tag.archived_at
                                                    ? ' · Archivada'
                                                    : ''
                                            }}</span
                                        >
                                    </span>
                                </td>
                                <td class="p-3">
                                    {{
                                        contact.archived
                                            ? 'Archivado'
                                            : 'Activo'
                                    }}
                                </td>
                                <td v-if="canManage" class="p-3">
                                    <button
                                        type="button"
                                        class="underline"
                                        @click="select(contact)"
                                    >
                                        Editar
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="contacts.data.length === 0">
                                <td :colspan="canManage ? 3 : 2" class="p-4">
                                    No hay contactos para mostrar.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    v-if="contacts.prev_page_url || contacts.next_page_url"
                    class="mt-4 flex gap-4 text-sm"
                    aria-label="Paginación de contactos"
                >
                    <Link
                        v-if="contacts.prev_page_url"
                        :href="contacts.prev_page_url"
                        class="underline"
                        >Anterior</Link
                    >
                    <Link
                        v-if="contacts.next_page_url"
                        :href="contacts.next_page_url"
                        class="underline"
                        >Siguiente</Link
                    >
                </nav>
            </section>
            <form
                v-if="canManage"
                class="space-y-3 self-start rounded-lg border bg-card p-5 text-sm"
                @submit.prevent="submit"
            >
                <h2 class="text-base font-semibold">
                    {{ editing ? 'Editar contacto' : 'Nuevo contacto' }}
                </h2>
                <p v-if="status" role="status">{{ status }}</p>
                <label class="block"
                    >Correo
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        maxlength="254"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Nombre
                    <input
                        v-model="form.first_name"
                        maxlength="120"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Apellido
                    <input
                        v-model="form.last_name"
                        maxlength="120"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Teléfono<input
                        v-model="form.phone"
                        maxlength="40"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Fecha de nacimiento<input
                        v-model="form.date_of_birth"
                        type="date"
                        :max="new Date().toISOString().slice(0, 10)"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Provincia<input
                        v-model="form.province"
                        maxlength="120"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Tipo de contacto<select
                        v-model="form.contact_type"
                        class="mt-1 block w-full rounded border bg-background px-3 py-2"
                    >
                        <option value="">Sin especificar</option>
                        <option value="individual">Persona</option>
                        <option value="company">Empresa</option>
                    </select></label
                >
                <label class="block"
                    >Empresa<input
                        v-model="form.company"
                        maxlength="120"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Origen<input
                        v-model="form.origin"
                        maxlength="120"
                        class="mt-1 block w-full rounded border px-3 py-2"
                /></label>
                <label class="block"
                    >Etiquetas
                    <input
                        :value="form.tags.join(', ')"
                        list="contact-tag-options"
                        maxlength="1700"
                        autocomplete="off"
                        class="mt-1 block w-full rounded border px-3 py-2"
                        placeholder="VIP, Clientes frecuentes"
                        @input="updateTags"
                    />
                    <datalist id="contact-tag-options">
                        <option
                            v-for="tag in tagOptions"
                            :key="tag.id"
                            :value="tag.name"
                        />
                    </datalist>
                    <span class="mt-1 block text-xs text-muted-foreground"
                        >Separa las etiquetas con comas. Las etiquetas
                        archivadas existentes se conservan; para asignarlas de
                        nuevo, restáuralas desde Etiquetas.</span
                    >
                </label>
                <label class="block"
                    >Género declarado
                    <select
                        v-model="form.gender"
                        class="mt-1 block w-full rounded border bg-background px-3 py-2"
                    >
                        <option value="unspecified">Sin especificar</option>
                        <option value="female">Femenino</option>
                        <option value="male">Masculino</option>
                        <option value="other">Otro</option>
                    </select>
                </label>
                <label class="block"
                    >Sucursales
                    <select
                        v-model="form.branch_ids"
                        multiple
                        class="mt-1 block w-full rounded border bg-background px-3 py-2"
                    >
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name }}
                        </option>
                    </select>
                </label>
                <label class="block"
                    >Sucursal preferida
                    <select
                        v-model="form.preferred_branch_id"
                        class="mt-1 block w-full rounded border bg-background px-3 py-2"
                    >
                        <option :value="null">Ninguna</option>
                        <option
                            v-for="branch in branches.filter(({ id }) =>
                                form.branch_ids.includes(id),
                            )"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.name }}
                        </option>
                    </select>
                </label>
                <label v-if="editing" class="flex gap-2"
                    ><input v-model="form.archived" type="checkbox" /> Archivar
                    contacto</label
                >
                <ul v-if="form.hasErrors" class="text-destructive" role="alert">
                    <li v-for="(error, field) in form.errors" :key="field">
                        {{ error }}
                    </li>
                </ul>
                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        class="rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? 'Guardando…' : 'Guardar' }}
                    </button>
                    <button
                        v-if="editing"
                        type="button"
                        class="underline"
                        @click="select()"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </div>
    </main>
</template>
