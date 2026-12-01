<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type PublicForm = {
    id: number;
    name: string;
    slug: string;
    list_ids: number[];
    privacy_notice: string;
    notice_version: string;
    double_opt_in: boolean;
    active: boolean;
};

const props = defineProps<{
    forms: PublicForm[];
    lists: { id: number; name: string }[];
}>();

const editingId = ref<number | null>(null);
const status = ref('');
const form = useForm({
    name: '',
    list_ids: [] as number[],
    privacy_notice: '',
    notice_version: '1',
    double_opt_in: true,
    active: true,
});
const input = 'mt-1 block w-full rounded-md border bg-background px-3 py-2';
const button =
    'rounded-md bg-red-700 px-4 py-2 font-medium text-white disabled:opacity-50';

function edit(item?: PublicForm) {
    editingId.value = item?.id ?? null;
    form.name = item?.name ?? '';
    form.list_ids = item?.list_ids ?? [];
    form.privacy_notice = item?.privacy_notice ?? '';
    form.notice_version = item?.notice_version ?? '1';
    form.double_opt_in = item?.double_opt_in ?? true;
    form.active = item?.active ?? true;
    status.value = '';
    form.clearErrors();
}

function save() {
    status.value = '';
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            status.value = editingId.value
                ? 'Formulario actualizado.'
                : 'Formulario creado.';
            edit();
        },
    };
    if (editingId.value) form.patch(`/forms/${editingId.value}`, options);
    else form.post('/forms', options);
}

function publicUrl(slug: string): string {
    return `${window.location.origin}/subscribe/${slug}`;
}

async function copyUrl(slug: string) {
    await navigator.clipboard.writeText(publicUrl(slug));
    status.value = 'Enlace copiado.';
}
</script>

<template>
    <Head title="Formularios de suscripción" />
    <main class="mx-auto max-w-6xl space-y-6 p-6">
        <header>
            <h1 class="text-3xl font-semibold tracking-tight">
                Formularios de suscripción
            </h1>
            <p class="mt-2 text-muted-foreground">
                Publica formularios para recoger consentimiento explícito. La
                doble confirmación está activa por defecto.
            </p>
        </header>

        <p v-if="status" role="status" class="rounded-md border p-3">
            {{ status }}
        </p>

        <section
            class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]"
        >
            <form
                class="space-y-4 rounded-lg border bg-card p-5"
                @submit.prevent="save"
            >
                <h2 class="text-lg font-semibold">
                    {{ editingId ? 'Editar formulario' : 'Nuevo formulario' }}
                </h2>
                <label class="block"
                    >Nombre interno<input
                        v-model="form.name"
                        :class="input"
                        maxlength="120"
                        required
                /></label>
                <fieldset class="space-y-2">
                    <legend class="font-medium">Boletines disponibles</legend>
                    <p
                        v-if="!lists.length"
                        class="text-sm text-muted-foreground"
                    >
                        Crea una lista antes de publicar un formulario.
                    </p>
                    <label
                        v-for="list in lists"
                        :key="list.id"
                        class="flex items-center gap-2"
                    >
                        <input
                            v-model="form.list_ids"
                            type="checkbox"
                            :value="list.id"
                        />{{ list.name }}
                    </label>
                </fieldset>
                <label class="block"
                    >Aviso de privacidad<textarea
                        v-model="form.privacy_notice"
                        :class="input"
                        rows="4"
                        maxlength="2000"
                        required
                    />
                </label>
                <label class="block"
                    >Versión del aviso<input
                        v-model="form.notice_version"
                        :class="input"
                        maxlength="40"
                        required
                /></label>
                <label class="flex items-start gap-2"
                    ><input
                        v-model="form.double_opt_in"
                        type="checkbox"
                        class="mt-1"
                    /><span
                        ><strong>Doble confirmación</strong><br /><span
                            class="text-sm text-muted-foreground"
                            >No activa la suscripción hasta que la persona
                            confirma desde su correo.</span
                        ></span
                    ></label
                >
                <label class="flex items-center gap-2"
                    ><input v-model="form.active" type="checkbox" />Formulario
                    publicado</label
                >
                <div class="flex gap-2">
                    <button
                        type="submit"
                        :class="button"
                        :disabled="form.processing || !lists.length"
                    >
                        {{
                            form.processing
                                ? 'Guardando…'
                                : editingId
                                  ? 'Guardar cambios'
                                  : 'Crear formulario'
                        }}
                    </button>
                    <button
                        v-if="editingId"
                        type="button"
                        class="rounded-md border px-4 py-2"
                        @click="edit()"
                    >
                        Cancelar edición
                    </button>
                </div>
                <ul
                    v-if="form.hasErrors"
                    class="space-y-1 text-sm text-destructive"
                    role="alert"
                >
                    <li v-for="(message, field) in form.errors" :key="field">
                        {{ message }}
                    </li>
                </ul>
            </form>

            <section class="space-y-3 rounded-lg border bg-card p-5">
                <h2 class="text-lg font-semibold">Formularios existentes</h2>
                <p v-if="!forms.length" class="text-sm text-muted-foreground">
                    Todavía no hay formularios publicados.
                </p>
                <article
                    v-for="item in forms"
                    :key="item.id"
                    class="space-y-2 rounded-md border p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-medium">{{ item.name }}</h3>
                            <p class="text-sm text-muted-foreground">
                                {{ item.active ? 'Activo' : 'Pausado' }} ·
                                {{
                                    item.double_opt_in
                                        ? 'doble confirmación'
                                        : 'confirmación simple'
                                }}
                                · aviso {{ item.notice_version }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-md border px-3 py-1.5"
                            @click="edit(item)"
                        >
                            Editar
                        </button>
                    </div>
                    <a
                        :href="publicUrl(item.slug)"
                        target="_blank"
                        rel="noreferrer"
                        class="text-sm break-all underline"
                        >{{ publicUrl(item.slug) }}</a
                    >
                    <div>
                        <button
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-sm"
                            @click="copyUrl(item.slug)"
                        >
                            Copiar enlace
                        </button>
                    </div>
                </article>
            </section>
        </section>
    </main>
</template>
