<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types/pagination';

defineProps<{ page: Paginated<unknown>; noun?: string }>();

// Laravel labels the arrows with HTML entities.
const clean = (label: string): string =>
    label.replace('&laquo;', '‹').replace('&raquo;', '›');
</script>

<template>
    <div
        v-if="page.total > 0"
        class="flex flex-col items-center justify-between gap-3 text-sm sm:flex-row"
    >
        <p class="text-muted-foreground">
            {{ page.from }}–{{ page.to }} of {{ page.total }}
            {{ noun ?? 'results' }}
        </p>
        <nav v-if="page.last_page > 1" class="flex flex-wrap gap-1">
            <template v-for="(link, i) in page.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                    class="rounded-md border px-3 py-1"
                    :class="
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-accent'
                    "
                    >{{ clean(link.label) }}</Link
                >
                <span
                    v-else
                    class="rounded-md border px-3 py-1 text-muted-foreground opacity-50"
                    >{{ clean(link.label) }}</span
                >
            </template>
        </nav>
    </div>
</template>
