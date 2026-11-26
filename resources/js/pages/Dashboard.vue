<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';

const page = usePage();
</script>

<template>
    <Head title="Panel" />
    <main class="mx-auto w-full max-w-6xl px-5 py-10 sm:px-10">
        <header class="border-b pb-7">
            <h1 class="text-3xl font-semibold tracking-tight">
                Panel administrativo
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Sesión iniciada como {{ page.props.auth.user.name }}.
            </p>
        </header>
        <section
            class="mt-8 flex items-start gap-4 rounded-lg border bg-card p-5"
        >
            <div
                class="rounded-md bg-red-50 p-2 text-red-700 dark:bg-red-950 dark:text-red-200"
            >
                <ShieldCheck class="size-5" aria-hidden="true" />
            </div>
            <div>
                <h2 class="font-semibold">Seguridad de la cuenta</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Administra tu contraseña y la autenticación de dos factores.
                </p>
                <Link
                    href="/settings/security"
                    class="mt-3 inline-flex text-sm font-medium underline"
                >
                    Abrir configuración de seguridad
                </Link>
            </div>
        </section>
    </main>
</template>
