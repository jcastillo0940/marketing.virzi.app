<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineProps<{ canResetPassword: boolean; status?: string }>();

defineOptions({
    layout: {
        title: 'Iniciar sesión',
        description: 'Accede al panel de SC Marketing con tu cuenta.',
    },
});

const form = useForm({ email: '', password: '' });

function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Iniciar sesión" />
    <p v-if="status" role="status" class="mb-4 text-sm text-green-700">
        {{ status }}
    </p>
    <form class="space-y-5" @submit.prevent="submit">
        <div class="space-y-2">
            <Label for="email">Correo electrónico</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="username"
                required
            />
            <InputError :message="form.errors.email" />
        </div>
        <div class="space-y-2">
            <Label for="password">Contraseña</Label>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                required
            />
            <InputError :message="form.errors.password" />
        </div>
        <Button
            type="submit"
            class="w-full bg-red-700 text-white hover:bg-red-800"
            :disabled="form.processing"
        >
            {{ form.processing ? 'Ingresando…' : 'Ingresar' }}
        </Button>
        <Link
            v-if="canResetPassword"
            href="/forgot-password"
            class="block text-center text-sm underline"
        >
            Recuperar contraseña
        </Link>
    </form>
</template>
