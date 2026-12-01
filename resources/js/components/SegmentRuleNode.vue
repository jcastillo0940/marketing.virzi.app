<script setup lang="ts">
export type SegmentRule = {
    type: 'rule';
    field:
        | 'gender'
        | 'branch'
        | 'preferred_branch'
        | 'province'
        | 'contact_type'
        | 'company'
        | 'origin'
        | 'created_at'
        | 'date_of_birth'
        | 'tag';
    operator:
        | 'is'
        | 'is_not'
        | 'on'
        | 'before'
        | 'after'
        | 'has_any'
        | 'has_all';
    value: string | number | number[] | null;
};
export type SegmentGroup = {
    type: 'group';
    operator: 'all' | 'any';
    children: SegmentNode[];
};
export type SegmentNode = SegmentRule | SegmentGroup;
export type Choice = { id: number; name: string };

const props = defineProps<{
    node: SegmentNode;
    depth: number;
    totalNodes: number;
    branches: Choice[];
    tags: Choice[];
    removable?: boolean;
}>();
const emit = defineEmits<{ remove: [] }>();

const input = 'block w-full rounded-md border bg-background px-3 py-2';

function addRule() {
    if (
        props.node.type !== 'group' ||
        props.totalNodes >= 40 ||
        props.node.children.length >= 12
    )
        return;
    props.node.children.push({
        type: 'rule',
        field: 'gender',
        operator: 'is',
        value: null,
    });
}

function addGroup() {
    if (
        props.node.type !== 'group' ||
        props.totalNodes >= 39 ||
        props.depth >= 4 ||
        props.node.children.length >= 12
    )
        return;
    props.node.children.push({
        type: 'group',
        operator: 'all',
        children: [
            { type: 'rule', field: 'gender', operator: 'is', value: null },
        ],
    });
}

function changeField(rule: SegmentRule) {
    rule.value = null;
    rule.operator = ['created_at', 'date_of_birth'].includes(rule.field)
        ? 'on'
        : 'is';
}

function changeOperator(rule: SegmentRule) {
    rule.value = ['has_any', 'has_all'].includes(rule.operator) ? [] : null;
}

function removeChild(index: number) {
    if (
        props.removable &&
        props.node.type === 'group' &&
        props.node.children.length <= 1
    )
        return;
    if (props.node.type === 'group') props.node.children.splice(index, 1);
}
</script>

<template>
    <section
        v-if="node.type === 'group'"
        class="space-y-3 rounded-lg border border-border bg-background/60 p-3 sm:p-4"
        :aria-label="`Grupo ${depth}`"
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <label class="flex min-w-0 items-center gap-2 text-sm font-medium">
                <span class="shrink-0">Coinciden</span>
                <select
                    v-model="node.operator"
                    class="rounded-md border bg-background px-2.5 py-2"
                    :aria-label="`Operador del grupo ${depth}`"
                >
                    <option value="all">Todas</option>
                    <option value="any">Cualquiera</option>
                </select>
                <span>las siguientes condiciones</span>
            </label>
            <button
                v-if="removable"
                type="button"
                class="text-sm text-destructive underline underline-offset-4"
                @click="emit('remove')"
            >
                Quitar grupo
            </button>
        </header>

        <div
            v-if="node.children.length"
            class="space-y-3 border-l-2 border-border pl-3 sm:pl-4"
        >
            <div
                v-for="(child, index) in node.children"
                :key="index"
                class="relative"
            >
                <SegmentRuleNode
                    :node="child"
                    :depth="depth + (child.type === 'group' ? 1 : 0)"
                    :total-nodes="totalNodes"
                    :branches="branches"
                    :tags="tags"
                    removable
                    @remove="removeChild(index)"
                />
            </div>
        </div>
        <p
            v-else
            class="rounded-md border border-dashed px-3 py-4 text-sm text-muted-foreground"
        >
            Agrega una condición o un subgrupo. Un grupo vacío no cambia el
            segmento.
        </p>

        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                class="rounded-md border px-3 py-2 text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="totalNodes >= 40 || node.children.length >= 12"
                @click="addRule"
            >
                Agregar condición
            </button>
            <button
                type="button"
                class="rounded-md border px-3 py-2 text-sm hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="
                    totalNodes >= 39 || depth >= 4 || node.children.length >= 12
                "
                @click="addGroup"
            >
                Agregar subgrupo
            </button>
        </div>
    </section>

    <section
        v-else
        class="grid gap-3 rounded-md border bg-card p-3 sm:grid-cols-[minmax(0,1fr)_10rem_minmax(0,1fr)_auto] sm:items-end"
    >
        <label class="block space-y-1.5 text-sm"
            ><span>Campo</span>
            <select
                v-model="node.field"
                :class="input"
                @change="changeField(node)"
            >
                <option value="gender">Género declarado</option>
                <option value="branch">Sucursal asignada</option>
                <option value="preferred_branch">Sucursal preferida</option>
                <option value="province">Provincia</option>
                <option value="contact_type">Tipo de contacto</option>
                <option value="company">Empresa</option>
                <option value="origin">Origen</option>
                <option value="created_at">Fecha de alta</option>
                <option value="date_of_birth">Fecha de nacimiento</option>
                <option value="tag">Etiqueta</option>
            </select>
        </label>
        <label class="block space-y-1.5 text-sm"
            ><span>Operador</span>
            <select
                v-model="node.operator"
                :class="input"
                @change="changeOperator(node)"
            >
                <template
                    v-if="['created_at', 'date_of_birth'].includes(node.field)"
                >
                    <option value="on">Es el día</option>
                    <option value="before">Antes de</option>
                    <option value="after">Después de</option>
                </template>
                <template v-else>
                    <option value="is">Es</option>
                    <option value="is_not">No es</option>
                    <template v-if="node.field === 'tag'">
                        <option value="has_any">Tiene cualquiera</option>
                        <option value="has_all">Tiene todas</option>
                    </template>
                </template>
                <option
                    v-if="['created_at', 'date_of_birth'].includes(node.field)"
                    value="on"
                >
                    Es el día
                </option>
                <option
                    v-if="['created_at', 'date_of_birth'].includes(node.field)"
                    value="before"
                >
                    Antes de
                </option>
                <option
                    v-if="['created_at', 'date_of_birth'].includes(node.field)"
                    value="after"
                >
                    Después de
                </option>
            </select>
        </label>
        <label class="block space-y-1.5 text-sm"
            ><span>Valor</span>
            <select
                v-if="node.field === 'gender'"
                v-model="node.value"
                :class="input"
                required
            >
                <option :value="null" disabled>Selecciona un valor</option>
                <option value="female">Femenino</option>
                <option value="male">Masculino</option>
                <option value="other">Otro</option>
                <option value="unspecified">Sin especificar</option>
            </select>
            <select
                v-else-if="node.field === 'contact_type'"
                v-model="node.value"
                :class="input"
                required
            >
                <option :value="null" disabled>Selecciona un tipo</option>
                <option value="individual">Persona</option>
                <option value="company">Empresa</option>
            </select>
            <input
                v-else-if="
                    ['province', 'company', 'origin'].includes(node.field)
                "
                v-model="node.value"
                :class="input"
                maxlength="120"
                required
            />
            <input
                v-else-if="['created_at', 'date_of_birth'].includes(node.field)"
                v-model="node.value"
                :class="input"
                type="date"
                required
            />
            <template v-else-if="node.field === 'tag'">
                <select
                    v-if="!['has_any', 'has_all'].includes(node.operator)"
                    v-model="node.value"
                    :class="input"
                    required
                    aria-label="Etiqueta"
                >
                    <option :value="null" disabled>
                        Selecciona una etiqueta
                    </option>
                    <option v-for="tag in tags" :key="tag.id" :value="tag.id">
                        {{ tag.name }}
                    </option>
                </select>
                <select
                    v-else
                    v-model="node.value"
                    :class="input"
                    multiple
                    required
                    aria-label="Etiquetas requeridas"
                >
                    <option v-for="tag in tags" :key="tag.id" :value="tag.id">
                        {{ tag.name }}
                    </option>
                </select>
            </template>
            <select v-else v-model="node.value" :class="input" required>
                <option :value="null" disabled>Selecciona una sucursal</option>
                <option
                    v-for="branch in branches"
                    :key="branch.id"
                    :value="branch.id"
                >
                    {{ branch.name }}
                </option>
            </select>
        </label>
        <button
            type="button"
            class="justify-self-start rounded-md px-3 py-2 text-sm text-destructive underline underline-offset-4 hover:bg-muted sm:mb-0.5"
            @click="emit('remove')"
        >
            Quitar
        </button>
    </section>
</template>
