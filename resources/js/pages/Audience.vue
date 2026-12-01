<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    lists: { id: number; name: string }[];
    suppressions: {
        data: { email_key: string; reason: string }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const list = useForm({ name: '' });
const consent = useForm({
    list_id: null as number | null,
    email: '',
    status: 'subscribed',
    source: '',
    evidence: '',
    notice_version: '',
});
const suppression = useForm({ email: '', reason: 'unsubscribe' });
const status = ref('');
const reasons: Record<string, string> = {
    unsubscribe: 'Baja',
    complaint: 'Queja',
    bounce: 'Rebote permanente',
    manual: 'Bloqueo manual',
};
const input = 'mt-1 block w-full rounded-md border bg-background px-3 py-2';
const button =
    'rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50';
const section = 'space-y-3 rounded-lg border bg-card p-5 text-sm';
</script>

<template>
    <Head title="Listas y consentimiento" />
    <main class="mx-auto w-full max-w-7xl px-5 py-10 sm:px-10">
        <h1 class="mb-6 text-3xl font-semibold tracking-tight">
            Listas y consentimiento
        </h1>
        <p v-if="status" class="mb-4 text-sm font-medium" role="status">
            {{ status }}
        </p>
        <div class="grid items-start gap-5 lg:grid-cols-3">
            <section :class="section">
                <h2 class="text-base font-semibold">Listas</h2>
                <ul v-if="lists.length" class="divide-y">
                    <li v-for="item in lists" :key="item.id" class="py-2">
                        {{ item.name }}
                    </li>
                </ul>
                <p v-else>No hay listas creadas.</p>
                <form
                    class="space-y-3"
                    @submit.prevent="
                        list.post('/audience/lists', {
                            onSuccess: () => {
                                list.reset();
                                status = 'Lista creada.';
                            },
                        })
                    "
                >
                    <label class="block"
                        >Nombre de la lista
                        <input
                            v-model="list.name"
                            :class="input"
                            required
                            maxlength="120"
                    /></label>
                    <p
                        v-if="list.errors.name"
                        class="text-destructive"
                        role="alert"
                    >
                        {{ list.errors.name }}
                    </p>
                    <button
                        type="submit"
                        :class="button"
                        :disabled="list.processing"
                    >
                        Crear lista
                    </button>
                </form>
            </section>
            <form
                :class="section"
                @submit.prevent="
                    consent.post('/audience/consents', {
                        onSuccess: () => {
                            consent.reset('email', 'evidence');
                            status = 'Consentimiento registrado.';
                        },
                    })
                "
            >
                <h2 class="text-base font-semibold">
                    Registrar consentimiento
                </h2>
                <label class="block"
                    >Lista
                    <select v-model="consent.list_id" :class="input" required>
                        <option :value="null" disabled>
                            Selecciona una lista
                        </option>
                        <option
                            v-for="item in lists"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                </label>
                <label class="block"
                    >Correo del contacto
                    <input
                        v-model="consent.email"
                        type="email"
                        :class="input"
                        required
                        maxlength="254"
                /></label>
                <label class="block"
                    >Estado
                    <select v-model="consent.status" :class="input">
                        <option value="subscribed">Suscrito</option>
                        <option value="pending">Pendiente</option>
                        <option value="unsubscribed">Desuscrito</option>
                    </select>
                </label>
                <label class="block"
                    >Fuente
                    <input
                        v-model="consent.source"
                        :class="input"
                        required
                        maxlength="120"
                /></label>
                <label class="block"
                    >Versión del aviso
                    <input
                        v-model="consent.notice_version"
                        :class="input"
                        required
                        maxlength="40"
                /></label>
                <label class="block"
                    >Referencia de la evidencia
                    <textarea
                        v-model="consent.evidence"
                        :class="input"
                        required
                        maxlength="2000"
                        rows="3"
                    />
                </label>
                <ul
                    v-if="consent.hasErrors"
                    class="text-destructive"
                    role="alert"
                >
                    <li v-for="(error, field) in consent.errors" :key="field">
                        {{ error }}
                    </li>
                </ul>
                <button
                    type="submit"
                    :class="button"
                    :disabled="consent.processing || !lists.length"
                >
                    Registrar
                </button>
            </form>
            <section :class="section">
                <h2 class="text-base font-semibold">Supresión global</h2>
                <form
                    class="space-y-3"
                    @submit.prevent="
                        suppression.post('/audience/suppressions', {
                            onSuccess: () => {
                                suppression.reset();
                                status = 'Dirección suprimida.';
                            },
                        })
                    "
                >
                    <label class="block"
                        >Correo
                        <input
                            v-model="suppression.email"
                            type="email"
                            :class="input"
                            required
                            maxlength="254"
                    /></label>
                    <label class="block"
                        >Motivo
                        <select v-model="suppression.reason" :class="input">
                            <option
                                v-for="(label, value) in reasons"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>
                    <ul
                        v-if="suppression.hasErrors"
                        class="text-destructive"
                        role="alert"
                    >
                        <li
                            v-for="(error, field) in suppression.errors"
                            :key="field"
                        >
                            {{ error }}
                        </li>
                    </ul>
                    <button
                        type="submit"
                        :class="button"
                        :disabled="suppression.processing"
                    >
                        Suprimir dirección
                    </button>
                </form>
                <ul v-if="suppressions.data.length" class="divide-y">
                    <li
                        v-for="entry in suppressions.data"
                        :key="entry.email_key"
                        class="py-2"
                    >
                        <span class="break-all">{{ entry.email_key }}</span>
                        <span class="block text-muted-foreground">{{
                            reasons[entry.reason]
                        }}</span>
                    </li>
                </ul>
                <p v-else>No hay direcciones suprimidas.</p>
                <nav class="flex gap-4" aria-label="Paginación de supresiones">
                    <Link
                        v-if="suppressions.prev_page_url"
                        :href="suppressions.prev_page_url"
                        class="underline"
                        >Anterior</Link
                    >
                    <Link
                        v-if="suppressions.next_page_url"
                        :href="suppressions.next_page_url"
                        class="underline"
                        >Siguiente</Link
                    >
                </nav>
            </section>
        </div>
    </main>
</template>
