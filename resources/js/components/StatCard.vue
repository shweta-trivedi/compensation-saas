<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';

defineProps<{
    label: string;
    value: string | number;
    hint?: string;
    icon?: LucideIcon;
}>();
</script>

<template>
    <div
        class="relative overflow-hidden rounded-2xl border border-border/70 bg-card p-5 shadow-card"
    >
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-medium text-muted-foreground">{{ label }}</p>
            <span
                v-if="icon"
                class="flex size-9 items-center justify-center rounded-xl bg-navy text-gold shadow-sm"
            >
                <component :is="icon" class="size-4" />
            </span>
        </div>
        <p
            class="mt-3 text-3xl font-bold tracking-tight text-navy tabular-nums dark:text-foreground"
        >
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-xs text-muted-foreground">
            <slot name="hint">{{ hint }}</slot>
        </p>
    </div>
</template>
