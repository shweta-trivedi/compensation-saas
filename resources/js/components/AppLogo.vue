<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
const name = page.props.name;
// The company the user works in, shown under the product name.
const company = computed(
    () =>
        (page.props.auth as { tenant?: { name?: string } | null }).tenant?.name,
);
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground shadow-sm"
    >
        <AppLogoIcon class="size-4.5 fill-current" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="truncate leading-tight font-semibold">{{ name }}</span>
        <span
            v-if="company"
            class="truncate text-xs leading-tight text-sidebar-foreground/60"
            >{{ company }}</span
        >
    </div>
</template>
