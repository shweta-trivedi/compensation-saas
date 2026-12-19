<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { index } from '@/routes/organization';

type Item = {
    id: number;
    name: string;
    employees_count: number;
    code?: string;
    currency?: string | null;
    country_code?: string | null;
};

const props = defineProps<{
    departments: Item[];
    locations: Item[];
    jobFamilies: Item[];
    jobLevels: Item[];
    grades: Item[];
    businessUnits: Item[];
    divisions: Item[];
    costCenters: Item[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Organization', href: index() }] },
});

const sections = [
    { title: 'Business units', items: props.businessUnits },
    { title: 'Divisions', items: props.divisions },
    { title: 'Departments', items: props.departments },
    { title: 'Cost centers', items: props.costCenters },
    { title: 'Locations', items: props.locations },
    { title: 'Job families', items: props.jobFamilies },
    { title: 'Job levels', items: props.jobLevels },
    { title: 'Grades', items: props.grades },
];

const label = (item: Item): string =>
    item.code && item.code !== item.name
        ? `${item.code} · ${item.name}`
        : (item.code ?? item.name);
</script>

<template>
    <Head title="Organization" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            title="Organization"
            description="Business units, divisions, departments, cost centers, locations, job families, levels and grades. New ones are added automatically by employee imports."
        />

        <div class="grid gap-4 md:grid-cols-2">
            <div
                v-for="section in sections"
                :key="section.title"
                class="rounded-lg border"
            >
                <p class="border-b px-4 py-2 text-sm font-medium">
                    {{ section.title }}
                    <span class="text-muted-foreground"
                        >({{ section.items.length }})</span
                    >
                </p>
                <ul class="divide-y text-sm">
                    <li
                        v-for="item in section.items"
                        :key="item.id"
                        class="flex justify-between px-4 py-2"
                    >
                        <span>
                            {{ label(item) }}
                            <span
                                v-if="item.currency"
                                class="text-xs text-muted-foreground"
                                >· {{ item.currency }}</span
                            >
                        </span>
                        <span class="text-muted-foreground tabular-nums"
                            >{{ item.employees_count }} employees</span
                        >
                    </li>
                    <li
                        v-if="!section.items.length"
                        class="px-4 py-3 text-muted-foreground"
                    >
                        None yet
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
