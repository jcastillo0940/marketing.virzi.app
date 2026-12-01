<script setup lang="ts">
import grapesjs, { type Component, type Editor } from 'grapesjs';
import grapesJSMJML from 'grapesjs-mjml';
import grapesJSMjmlEs from 'grapesjs-mjml/locale/es';
import grapesEs from 'grapesjs/locale/es';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import 'grapesjs/dist/css/grapes.min.css';

const props = defineProps<{ modelValue: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const host = ref<HTMLDivElement | null>(null);
const editor = shallowRef<Editor | null>(null);
const loadError = ref('');
const previewHtml = ref('');
const previewSize = ref<'desktop' | 'mobile'>('desktop');
const selectedName = ref('Ningún bloque seleccionado');
const selectedIndex = ref(-1);
const siblingCount = ref(0);
let debounceTimer: ReturnType<typeof setTimeout> | undefined;

const iframeDocument = computed(() => {
    if (!previewHtml.value) return '';
    const policy =
        '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'; font-src data:;">';
    return previewHtml.value.replace(
        /<head\b[^>]*>/i,
        (head) => `${head}${policy}`,
    );
});

function selectedComponent(): Component | null {
    return editor.value?.getSelected() ?? null;
}

function updateSelection(): void {
    const component = selectedComponent();
    if (!component) {
        selectedName.value = 'Ningún bloque seleccionado';
        selectedIndex.value = -1;
        siblingCount.value = 0;
        return;
    }

    const collection = component.parent()?.components();
    selectedIndex.value = collection?.indexOf(component) ?? -1;
    siblingCount.value = collection?.length ?? 0;
    selectedName.value = component.getName() || 'Bloque seleccionado';
}

function moveSelected(delta: -1 | 1): void {
    const component = selectedComponent();
    const collection = component?.parent()?.components();
    const index = component && collection ? collection.indexOf(component) : -1;
    const target = index + delta;
    if (
        !component ||
        !collection ||
        index < 0 ||
        target < 0 ||
        target >= collection.length
    )
        return;

    collection.remove(component);
    collection.add(component, { at: target });
    editor.value?.select(component);
    updateSelection();
    saveSource();
}

function saveSource(): void {
    if (!editor.value) return;
    try {
        const source = String(editor.value.Commands.run('mjml-code'));
        const rendered = editor.value.Commands.run('mjml-code-to-html') as {
            html?: string;
            errors?: { formattedMessage?: string }[];
        };
        const errors = rendered?.errors ?? [];
        if (errors.length) {
            loadError.value = errors
                .map(
                    (error) =>
                        error.formattedMessage ?? 'Error de validación MJML',
                )
                .join('\n');
        } else {
            loadError.value = '';
            previewHtml.value = rendered?.html ?? '';
        }
        emit('update:modelValue', source);
    } catch {
        loadError.value =
            'No se pudo actualizar la vista previa. Revisa la estructura de los bloques.';
    }
}

function scheduleSave(): void {
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(saveSource, 350);
}

onMounted(() => {
    if (!host.value) return;

    editor.value = grapesjs.init({
        container: host.value,
        fromElement: false,
        components: props.modelValue,
        height: '620px',
        width: 'auto',
        storageManager: false,
        selectorManager: { componentFirst: true },
        plugins: [grapesJSMJML],
        pluginsOpts: {
            [grapesJSMJML as unknown as string]: {
                blocks: [
                    'mj-1-column',
                    'mj-2-columns',
                    'mj-3-columns',
                    'mj-text',
                    'mj-button',
                    'mj-image',
                    'mj-divider',
                    'mj-social-group',
                    'mj-social-element',
                    'mj-spacer',
                    'mj-navbar',
                    'mj-navbar-link',
                    'mj-hero',
                    'mj-wrapper',
                ],
                imagePlaceholderSrc: '',
                fonts: {},
                i18n: { es: grapesJSMjmlEs },
            },
        },
        i18n: { locale: 'es', detectLocale: false, messages: { es: grapesEs } },
        assetManager: { upload: false, assets: [] },
        canvas: {
            styles: [],
            scripts: [],
        },
    });

    editor.value.Panels.removeButton('options', 'mjml-import');
    editor.value.on('component:update', scheduleSave);
    editor.value.on('component:add', scheduleSave);
    editor.value.on('component:remove', scheduleSave);
    editor.value.on('component:selected', updateSelection);
    editor.value.on('component:deselected', updateSelection);
    editor.value.on('load', saveSource);
    updateSelection();
    saveSource();
});

onBeforeUnmount(() => {
    if (debounceTimer) clearTimeout(debounceTimer);
    editor.value?.destroy();
    editor.value = null;
});
</script>

<template>
    <section class="space-y-3" aria-label="Editor visual de newsletter">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted-foreground">
                Arrastra secciones y bloques. Usa también estos controles para
                reordenar con teclado.
            </p>
            <div class="flex items-center gap-2">
                <span class="text-sm">{{ selectedName }}</span>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                    aria-label="Mover bloque seleccionado arriba"
                    :disabled="selectedIndex <= 0"
                    @click="moveSelected(-1)"
                >
                    ↑ Subir
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 text-sm disabled:opacity-50"
                    aria-label="Mover bloque seleccionado abajo"
                    :disabled="
                        selectedIndex < 0 || selectedIndex >= siblingCount - 1
                    "
                    @click="moveSelected(1)"
                >
                    ↓ Bajar
                </button>
            </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="min-w-0 overflow-hidden rounded-md border bg-white">
                <div ref="host" class="min-h-[620px] w-full" />
            </div>

            <aside
                class="space-y-3 rounded-md border bg-card p-3"
                aria-label="Vista previa del correo"
            >
                <div class="flex items-center justify-between gap-2">
                    <h4 class="font-medium">Vista previa</h4>
                    <div class="flex gap-1">
                        <button
                            type="button"
                            class="rounded border px-2 py-1 text-sm"
                            :aria-pressed="previewSize === 'desktop'"
                            @click="previewSize = 'desktop'"
                        >
                            Escritorio
                        </button>
                        <button
                            type="button"
                            class="rounded border px-2 py-1 text-sm"
                            :aria-pressed="previewSize === 'mobile'"
                            @click="previewSize = 'mobile'"
                        >
                            Móvil
                        </button>
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    La vista previa bloquea imágenes externas. Los correos de
                    prueba se capturan en Mailpit.
                </p>
                <div class="overflow-x-auto rounded border bg-stone-100 p-2">
                    <iframe
                        v-if="iframeDocument"
                        :srcdoc="iframeDocument"
                        :title="`Vista previa ${previewSize === 'desktop' ? 'de escritorio' : 'móvil'}`"
                        sandbox=""
                        class="pointer-events-none mx-auto h-[560px] border bg-white"
                        :style="{
                            width:
                                previewSize === 'desktop' ? '600px' : '375px',
                            maxWidth: '100%',
                        }"
                    />
                    <div
                        v-else
                        class="grid h-[560px] place-items-center text-sm text-muted-foreground"
                    >
                        La vista previa aparecerá cuando haya contenido válido.
                    </div>
                </div>
                <p
                    v-if="loadError"
                    class="text-sm whitespace-pre-line text-destructive"
                    role="alert"
                >
                    {{ loadError }}
                </p>
                <p
                    v-else
                    class="text-sm text-emerald-700"
                    role="status"
                    aria-live="polite"
                >
                    El contenido visual se sincroniza con el borrador.
                </p>
            </aside>
        </div>
    </section>
</template>

<style>
.gjs-one-bg {
    background-color: #fff !important;
}
.gjs-two-color {
    color: #292524 !important;
}
.gjs-four-color {
    color: #b91c1c !important;
}
.gjs-four-color-h:hover {
    color: #991b1b !important;
}
.gjs-cv-canvas {
    background: #f5f5f4 !important;
}
.gjs-block {
    min-height: 56px;
}
</style>
