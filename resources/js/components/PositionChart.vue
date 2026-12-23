<script setup lang="ts">
import { computed, ref } from 'vue';

/**
 * How many employees sit below, in each quartile of, or above their salary band.
 * One series, one hue; hover a bar for its numbers, or switch to the table.
 */
const props = defineProps<{
    positions: Record<string, number>;
}>();

const buckets = [
    { key: 'below', label: 'Below range' },
    { key: 'q1', label: 'Q1' },
    { key: 'q2', label: 'Q2' },
    { key: 'q3', label: 'Q3' },
    { key: 'q4', label: 'Q4' },
    { key: 'above', label: 'Above range' },
];

const total = computed(() =>
    buckets.reduce((sum, b) => sum + (props.positions[b.key] ?? 0), 0),
);
const max = computed(() =>
    Math.max(1, ...buckets.map((b) => props.positions[b.key] ?? 0)),
);
const share = (n: number) =>
    total.value ? Math.round((n / total.value) * 100) : 0;

const hovered = ref<string | null>(null);
const asTable = ref(false);

const summary = computed(() =>
    buckets.map((b) => `${b.label} ${props.positions[b.key] ?? 0}`).join(', '),
);
</script>

<template>
    <div>
        <div class="mb-2 flex justify-end">
            <button
                type="button"
                class="text-xs text-muted-foreground underline-offset-4 hover:underline"
                @click="asTable = !asTable"
            >
                {{ asTable ? 'Show chart' : 'Show as table' }}
            </button>
        </div>

        <table v-if="asTable" class="w-full text-sm">
            <thead class="text-left text-muted-foreground">
                <tr>
                    <th class="py-1 font-medium">Position in band</th>
                    <th class="py-1 text-right font-medium">Employees</th>
                    <th class="py-1 text-right font-medium">Share</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <tr v-for="b in buckets" :key="b.key">
                    <td class="py-1.5">{{ b.label }}</td>
                    <td class="py-1.5 text-right">
                        {{ positions[b.key] ?? 0 }}
                    </td>
                    <td class="py-1.5 text-right text-muted-foreground">
                        {{ share(positions[b.key] ?? 0) }}%
                    </td>
                </tr>
            </tbody>
        </table>

        <div
            v-else
            role="img"
            :aria-label="`Employees by position in band: ${summary}`"
        >
            <div
                class="relative flex h-44 items-end gap-[2px] border-b border-border"
            >
                <!-- Recessive gridline at half height -->
                <div
                    class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-border/70"
                ></div>
                <div
                    v-for="b in buckets"
                    :key="b.key"
                    class="group relative flex h-full flex-1 cursor-default items-end justify-center px-1.5"
                    @mouseenter="hovered = b.key"
                    @mouseleave="hovered = null"
                    @focus="hovered = b.key"
                    @blur="hovered = null"
                    tabindex="0"
                >
                    <div
                        class="flex h-full w-full max-w-14 flex-col items-center justify-end"
                    >
                        <!-- every bar is labelled, so a zero reads as zero -->
                        <span
                            class="mb-1 text-xs font-semibold tabular-nums"
                            :class="
                                (positions[b.key] ?? 0) > 0
                                    ? 'text-foreground'
                                    : 'text-muted-foreground'
                            "
                            >{{ positions[b.key] ?? 0 }}</span
                        >
                        <div
                            v-if="(positions[b.key] ?? 0) > 0"
                            class="w-full rounded-t-[4px] bg-brand-v transition-opacity"
                            :class="
                                hovered && hovered !== b.key ? 'opacity-50' : ''
                            "
                            :style="{
                                height: `calc(${((positions[b.key] ?? 0) / max) * 100}% - 1.25rem)`,
                                minHeight: '2px',
                            }"
                        ></div>
                        <div
                            v-else
                            class="h-[2px] w-full rounded-full bg-muted-foreground/40"
                        ></div>
                    </div>
                    <div
                        v-if="hovered === b.key"
                        class="absolute bottom-full z-10 mb-1 rounded-md border bg-popover px-2 py-1 text-xs whitespace-nowrap text-popover-foreground shadow-md"
                    >
                        <span class="font-medium">{{ b.label }}</span> ·
                        {{ positions[b.key] ?? 0 }} employees ({{
                            share(positions[b.key] ?? 0)
                        }}%)
                    </div>
                </div>
            </div>
            <div
                class="mt-1.5 flex gap-[2px] text-center text-xs text-muted-foreground"
            >
                <span v-for="b in buckets" :key="b.key" class="flex-1">{{
                    b.label
                }}</span>
            </div>
        </div>
    </div>
</template>
