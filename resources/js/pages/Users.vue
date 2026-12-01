<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type UserRow = {
    id: number;
    name: string;
    email: string;
    role: string;
    is_active: boolean;
    email_verified_at: string | null;
};
type RoleInfo = { label: string; permissions: string[] };
type Action = {
    user: UserRow;
    kind: 'suspend' | 'reactivate' | 'revoke';
} | null;

const props = defineProps<{
    users: {
        data: UserRow[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    filters: { q: string };
    roles: Record<string, RoleInfo>;
}>();

const page = usePage<{
    flash: { success?: string; warning?: string };
    auth: { user: UserRow };
}>();
const search = ref(props.filters.q);
const editing = ref<UserRow | null>(null);
const action = ref<Action>(null);
const rowProcessing = ref<number | null>(null);
const form = useForm({ name: '', email: '', role: 'analyst' });
const currentUserId = computed(() => page.props.auth.user?.id);
const roleOptions = computed(() => Object.entries(props.roles));
const selectedRoleInfo = computed(() => props.roles[form.role]);

function startCreate() {
    editing.value = null;
    form.reset();
    form.role = 'analyst';
    form.clearErrors();
}

function startEdit(user: UserRow) {
    editing.value = user;
    form.name = user.name;
    form.email = user.email;
    form.role = user.role;
    form.clearErrors();
}

function saveUser() {
    const id = editing.value?.id;
    const options = { preserveScroll: true, onSuccess: () => startCreate() };
    if (id) form.patch(`/users/${id}`, options);
    else form.post('/users', options);
}

function searchUsers() {
    router.get(
        '/users',
        { q: search.value || undefined },
        { preserveState: true, replace: true },
    );
}

function confirmAction(user: UserRow, kind: NonNullable<Action>['kind']) {
    action.value = { user, kind };
}

function performAction() {
    if (!action.value) return;
    const { user, kind } = action.value;
    rowProcessing.value = user.id;
    const done = () => {
        rowProcessing.value = null;
        action.value = null;
    };
    if (kind === 'suspend' || kind === 'reactivate') {
        router.patch(
            `/users/${user.id}/status`,
            { is_active: kind === 'reactivate' },
            { preserveScroll: true, onFinish: done },
        );
    } else {
        router.post(
            `/users/${user.id}/revoke-sessions`,
            {},
            { preserveScroll: true, onFinish: done },
        );
    }
}

function resendInvitation(user: UserRow) {
    rowProcessing.value = user.id;
    router.post(
        `/users/${user.id}/invitation`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                rowProcessing.value = null;
            },
        },
    );
}

const actionTitle = computed(() => {
    if (!action.value) return '';
    return action.value.kind === 'suspend'
        ? 'Suspender cuenta'
        : action.value.kind === 'reactivate'
          ? 'Reactivar cuenta'
          : 'Revocar sesiones';
});
const actionDescription = computed(() => {
    if (!action.value) return '';
    return action.value.kind === 'suspend'
        ? `Se cerrará el acceso de ${action.value.user.name} y se revocarán sus sesiones.`
        : action.value.kind === 'reactivate'
          ? `Se permitirá que ${action.value.user.name} vuelva a iniciar sesión.`
          : `Se cerrarán las sesiones actuales de ${action.value.user.name}.`;
});
</script>

<template>
    <Head title="Usuarios y acceso" />
    <main class="mx-auto w-full max-w-7xl space-y-6 px-5 py-8 sm:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-muted-foreground">
                    Administración
                </p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                    Usuarios y acceso
                </h1>
                <p class="mt-2 max-w-2xl text-sm text-muted-foreground">
                    Invita al equipo, asigna un rol y administra el estado de
                    acceso.
                </p>
            </div>
            <button
                type="button"
                class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90"
                @click="startCreate"
            >
                Invitar usuario
            </button>
        </header>

        <p
            v-if="page.props.flash?.success"
            class="rounded-md border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900 dark:bg-green-950 dark:text-green-100"
            role="status"
        >
            {{ page.props.flash.success }}
        </p>
        <p
            v-if="page.props.flash?.warning"
            class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100"
            role="alert"
        >
            {{ page.props.flash.warning }}
        </p>

        <section class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-4">
                <form
                    class="flex flex-wrap gap-2"
                    role="search"
                    @submit.prevent="searchUsers"
                >
                    <label class="sr-only" for="user-search"
                        >Buscar por nombre o correo</label
                    >
                    <input
                        id="user-search"
                        v-model="search"
                        class="min-w-0 flex-1 rounded-md border bg-background px-3 py-2 text-sm sm:max-w-md"
                        type="search"
                        placeholder="Buscar nombre o correo"
                    />
                    <button
                        class="rounded-md border px-4 py-2 text-sm font-medium hover:bg-muted"
                        type="submit"
                    >
                        Buscar
                    </button>
                </form>

                <div class="overflow-x-auto rounded-lg border bg-card">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead
                            class="border-b bg-muted/60 text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Usuario
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Rol
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Correo
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Acceso
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="user in users.data"
                                :key="user.id"
                                class="align-top"
                            >
                                <td class="px-4 py-3">
                                    <div class="font-medium">
                                        {{ user.name }}
                                    </div>
                                    <div
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ user.email }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    {{ roles[user.role]?.label ?? user.role }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        v-if="user.email_verified_at"
                                        class="text-green-700 dark:text-green-300"
                                        >Verificado</span
                                    ><span
                                        v-else
                                        class="text-amber-700 dark:text-amber-300"
                                        >Invitación pendiente</span
                                    >
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-medium"
                                        :class="
                                            user.is_active
                                                ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'
                                                : 'bg-muted text-muted-foreground'
                                        "
                                        >{{
                                            user.is_active
                                                ? 'Activo'
                                                : 'Suspendido'
                                        }}</span
                                    >
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-x-3 gap-y-2">
                                        <button
                                            class="text-primary underline-offset-4 hover:underline"
                                            type="button"
                                            @click="startEdit(user)"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            v-if="!user.email_verified_at"
                                            class="text-primary underline-offset-4 hover:underline disabled:opacity-50"
                                            type="button"
                                            :disabled="
                                                rowProcessing === user.id
                                            "
                                            @click="resendInvitation(user)"
                                        >
                                            Reenviar
                                        </button>
                                        <button
                                            v-if="user.id !== currentUserId"
                                            class="text-primary underline-offset-4 hover:underline"
                                            type="button"
                                            @click="
                                                confirmAction(
                                                    user,
                                                    user.is_active
                                                        ? 'suspend'
                                                        : 'reactivate',
                                                )
                                            "
                                        >
                                            {{
                                                user.is_active
                                                    ? 'Suspender'
                                                    : 'Reactivar'
                                            }}
                                        </button>
                                        <button
                                            v-if="user.id !== currentUserId"
                                            class="text-primary underline-offset-4 hover:underline"
                                            type="button"
                                            @click="
                                                confirmAction(user, 'revoke')
                                            "
                                        >
                                            Revocar sesiones
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="users.data.length === 0">
                                <td
                                    colspan="5"
                                    class="px-4 py-10 text-center text-muted-foreground"
                                >
                                    {{
                                        filters.q
                                            ? 'No se encontraron usuarios.'
                                            : 'Aún no hay usuarios.'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    class="flex items-center justify-between text-sm"
                    aria-label="Paginación de usuarios"
                >
                    <Link
                        v-if="users.prev_page_url"
                        :href="users.prev_page_url"
                        class="underline underline-offset-4"
                        >Anterior</Link
                    ><span class="text-muted-foreground"
                        >Página {{ users.current_page }} de
                        {{ users.last_page }}</span
                    ><Link
                        v-if="users.next_page_url"
                        :href="users.next_page_url"
                        class="underline underline-offset-4"
                        >Siguiente</Link
                    >
                </nav>
            </div>

            <form
                class="h-fit space-y-4 rounded-lg border bg-card p-5"
                @submit.prevent="saveUser"
            >
                <div>
                    <h2 class="font-semibold">
                        {{ editing ? 'Editar usuario' : 'Invitar usuario' }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            editing
                                ? 'Actualiza el nombre, correo o rol asignado.'
                                : 'Enviaremos enlaces para verificar el correo y crear una contraseña.'
                        }}
                    </p>
                </div>
                <label class="block space-y-1.5 text-sm"
                    ><span>Nombre completo</span
                    ><input
                        v-model="form.name"
                        class="w-full rounded-md border bg-background px-3 py-2"
                        required
                        maxlength="120"
                        autocomplete="name"
                    /><span
                        v-if="form.errors.name"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.name }}</span
                    ></label
                >
                <label class="block space-y-1.5 text-sm"
                    ><span>Correo de trabajo</span
                    ><input
                        v-model="form.email"
                        class="w-full rounded-md border bg-background px-3 py-2"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="email"
                    /><span
                        v-if="form.errors.email"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.email }}</span
                    ><span class="block text-xs text-muted-foreground"
                        >En el entorno local, usa una dirección de demostración
                        terminada en .test.</span
                    ></label
                >
                <label class="block space-y-1.5 text-sm"
                    ><span>Rol</span
                    ><select
                        v-model="form.role"
                        class="w-full rounded-md border bg-background px-3 py-2"
                        required
                    >
                        <option
                            v-for="[key, info] in roleOptions"
                            :key="key"
                            :value="key"
                        >
                            {{ info.label }}
                        </option></select
                    ><span
                        v-if="form.errors.role"
                        class="block text-destructive"
                        role="alert"
                        >{{ form.errors.role }}</span
                    ></label
                >
                <div
                    v-if="selectedRoleInfo"
                    class="rounded-md bg-muted/60 p-3 text-xs"
                >
                    <p class="font-medium">Capacidades incluidas</p>
                    <p class="mt-1 text-muted-foreground">
                        {{
                            selectedRoleInfo.permissions.length
                                ? selectedRoleInfo.permissions.join(' · ')
                                : 'Sin permisos operativos asignados'
                        }}
                    </p>
                </div>
                <p
                    v-if="form.errors.role"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ form.errors.role }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="submit"
                        class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{
                            form.processing
                                ? 'Guardando…'
                                : editing
                                  ? 'Guardar cambios'
                                  : 'Enviar invitación'
                        }}</button
                    ><button
                        v-if="editing"
                        type="button"
                        class="rounded-md border px-4 py-2 text-sm"
                        @click="startCreate"
                    >
                        Cancelar
                    </button>
                </div>
            </form>
        </section>
    </main>

    <Dialog
        :open="action !== null"
        @update:open="
            (open) => {
                if (!open) action = null;
            }
        "
    >
        <DialogContent>
            <DialogHeader
                ><DialogTitle>{{ actionTitle }}</DialogTitle
                ><DialogDescription>{{
                    actionDescription
                }}</DialogDescription></DialogHeader
            >
            <DialogFooter
                ><button
                    type="button"
                    class="rounded-md border px-4 py-2 text-sm"
                    @click="action = null"
                >
                    Cancelar</button
                ><button
                    type="button"
                    class="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                    :disabled="rowProcessing !== null"
                    @click="performAction"
                >
                    {{ rowProcessing !== null ? 'Procesando…' : 'Confirmar' }}
                </button></DialogFooter
            >
        </DialogContent>
    </Dialog>
</template>
