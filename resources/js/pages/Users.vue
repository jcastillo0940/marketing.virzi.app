<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    users: {
        data: { id: number; name: string; email: string; role: string }[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
}>();

const roles: Record<string, string> = {
    admin: 'Administrador',
    marketing: 'Marketing',
    approver: 'Aprobador',
    analyst: 'Analista',
    branch: 'Sucursal',
};
</script>

<template>
    <Head title="Usuarios y permisos" />
    <main class="mx-auto w-full max-w-6xl px-5 py-10 sm:px-10">
        <h1 class="mb-7 text-3xl font-semibold tracking-tight">
            Usuarios y permisos
        </h1>
        <div class="overflow-x-auto rounded-lg border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted">
                    <tr>
                        <th scope="col" class="px-4 py-3">Nombre</th>
                        <th scope="col" class="px-4 py-3">Correo</th>
                        <th scope="col" class="px-4 py-3">Rol</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="user in users.data" :key="user.id">
                        <td class="px-4 py-3 font-medium">{{ user.name }}</td>
                        <td class="px-4 py-3">{{ user.email }}</td>
                        <td class="px-4 py-3">
                            {{ roles[user.role] ?? user.role }}
                        </td>
                    </tr>
                    <tr v-if="users.data.length === 0">
                        <td colspan="3" class="px-4 py-5">
                            Todavía no hay usuarios.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav
            class="mt-5 flex flex-wrap gap-4 text-sm"
            aria-label="Paginación de usuarios"
        >
            <Link
                v-if="users.prev_page_url"
                :href="users.prev_page_url"
                class="underline"
                >Anterior</Link
            >
            <span
                >Página {{ users.current_page }} de {{ users.last_page }}</span
            >
            <Link
                v-if="users.next_page_url"
                :href="users.next_page_url"
                class="underline"
                >Siguiente</Link
            >
        </nav>
    </main>
</template>
