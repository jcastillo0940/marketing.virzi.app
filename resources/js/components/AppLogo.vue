<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';

const name = usePage().props.name;
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-md bg-red-700 text-white"
    >
        <Mail class="size-5" aria-hidden="true" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>
