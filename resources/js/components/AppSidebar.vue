<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ContactRound,
    ChartColumnIncreasing,
    FileUp,
    FileText,
    LayoutGrid,
    ListChecks,
    Mail,
    SlidersHorizontal,
    Settings,
    Store,
    Tags,
    Users,
    Workflow,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Panel',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const role = usePage().props.auth.user?.role;
if (
    role === 'admin' ||
    role === 'marketing' ||
    role === 'approver' ||
    role === 'branch'
) {
    mainNavItems.push({
        title: 'Contactos',
        href: '/contacts',
        icon: ContactRound,
    });
}

if (
    role === 'admin' ||
    role === 'marketing' ||
    role === 'approver' ||
    role === 'analyst' ||
    role === 'branch'
) {
    mainNavItems.push({
        title: 'Reportes',
        href: '/reports',
        icon: ChartColumnIncreasing,
    });
}

if (role === 'admin' || role === 'marketing') {
    mainNavItems.push({
        title: 'Etiquetas',
        href: '/tags',
        icon: Tags,
    });
    mainNavItems.push({
        title: 'Listas y consentimiento',
        href: '/audience',
        icon: ListChecks,
    });
    mainNavItems.push({ title: 'Formularios', href: '/forms', icon: FileText });
}

if (role === 'admin' || role === 'marketing' || role === 'approver') {
    mainNavItems.push({
        title: 'Automatizaciones',
        href: '/automations',
        icon: Workflow,
    });
}

if (role === 'admin' || role === 'marketing') {
    mainNavItems.push({
        title: 'Importaciones',
        href: '/imports',
        icon: FileUp,
    });
    mainNavItems.push({
        title: 'Segmentos',
        href: '/segments',
        icon: SlidersHorizontal,
    });
}

if (role === 'admin' || role === 'marketing' || role === 'approver') {
    mainNavItems.push({
        title: 'Newsletters',
        href: '/newsletters',
        icon: Mail,
    });
}

if (role === 'admin') {
    mainNavItems.push({ title: 'Sucursales', href: '/branches', icon: Store });
    mainNavItems.push({
        title: 'Usuarios y permisos',
        href: '/users',
        icon: Users,
    });
    mainNavItems.push({
        title: 'Identidad de correo',
        href: '/settings/mail-identity',
        icon: Settings,
    });
}
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
