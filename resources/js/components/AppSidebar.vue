<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    CalendarRange,
    ClipboardList,
    ChartNoAxesColumn,
    Coins,
    FileUp,
    LayoutGrid,
    ShieldCheck,
    Star,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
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
import { useCan } from '@/composables/useCan';
import { dashboard } from '@/routes';
import { index as bandsIndex } from '@/routes/bands';
import { index as cyclesIndex } from '@/routes/cycles';
import { index as employeesIndex } from '@/routes/employees';
import { index as importsIndex } from '@/routes/imports';
import { index as organizationIndex } from '@/routes/organization';
import { index as ratesIndex } from '@/routes/rates';
import { index as ratingsIndex } from '@/routes/ratings';
import { index as usersIndex } from '@/routes/users';
import { index as worksheetIndex } from '@/routes/worksheet';
import type { NavGroup, NavItem } from '@/types';

const page = usePage();
const can = useCan();

const navGroups = computed<NavGroup[]>(() => {
    const groups: NavGroup[] = [
        {
            label: 'Overview',
            items: [
                { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
                ...(can('worksheets.edit-own-team') ||
                can('cycles.manage') ||
                can('cycles.approve-hr') ||
                can('cycles.approve-finance')
                    ? [
                          {
                              title: 'Worksheet',
                              href: worksheetIndex(),
                              icon: ClipboardList,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'People',
            items: [
                ...(can('employees.view')
                    ? [
                          {
                              title: 'Employees',
                              href: employeesIndex(),
                              icon: UserRound,
                          },
                          {
                              title: 'Organization',
                              href: organizationIndex(),
                              icon: Building2,
                          },
                      ]
                    : []),
                ...(can('employees.import')
                    ? [{ title: 'Imports', href: importsIndex(), icon: FileUp }]
                    : []),
            ],
        },
        {
            label: 'Compensation',
            items: [
                ...(can('cycles.manage')
                    ? [
                          {
                              title: 'Review cycles',
                              href: cyclesIndex(),
                              icon: CalendarRange,
                          },
                      ]
                    : []),
                ...(can('salaries.view')
                    ? [
                          {
                              title: 'Salary bands',
                              href: bandsIndex(),
                              icon: ChartNoAxesColumn,
                          },
                      ]
                    : []),
                ...(can('cycles.manage')
                    ? [
                          {
                              title: 'Rating scale',
                              href: ratingsIndex(),
                              icon: Star,
                          },
                      ]
                    : []),
                ...(can('salaries.view')
                    ? [
                          {
                              title: 'Exchange rates',
                              href: ratesIndex(),
                              icon: Coins,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Admin',
            items: can('users.view')
                ? [{ title: 'Users', href: usersIndex(), icon: Users }]
                : [],
        },
    ];

    return groups.filter((g) => g.items.length > 0);
});

// Link to the /admin back office, only for platform super admins.
const footerNavItems = computed<NavItem[]>(() =>
    page.props.auth.isSuperAdmin
        ? [{ title: 'Super Admin', href: '/admin', icon: ShieldCheck }]
        : [],
);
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
            <NavMain :groups="navGroups" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter v-if="footerNavItems.length" :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
