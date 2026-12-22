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
    <div class="rounded-xl border bg-card p-4 shadow-xs">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm text-muted-foreground">{{ label }}</p>
            <span
                v-if="icon"
                class="flex size-8 items-center justify-center rounded-lg bg-accent text-accent-foreground"
            >
                <component :is="icon" class="size-4" />
            </span>
        </div>
        <p class="mt-2 text-2xl font-semibold tracking-tight tabular-nums">
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-xs text-muted-foreground">
            <slot name="hint">{{ hint }}</slot>
        </p>
    </div>
</template>
