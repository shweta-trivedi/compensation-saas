<script setup lang="ts">
import { AlertTriangle, CircleCheck, Users } from '@lucide/vue';
import { computed } from 'vue';
import { formatMoney } from '@/lib/format';
import type { Ladder } from '@/lib/ladder';
import { compaRatio, initialsOf, rangeFit, vsPeers } from '@/lib/ladder';

/**
 * The headline for a planned change: new salary, which grade, and how it compares with that
 * grade's range and with the others in it. Without a promotion it describes today.
 */
const props = defineProps<{
    ladder: Ladder;
    name: string;
    newSalary: number | null;
    newGradeId: number | null;
}>();

const current = computed(() =>
    props.ladder.salary !== null ? Number(props.ladder.salary) : null,
);
const salary = computed(() => props.newSalary ?? current.value);
const gradeId = computed(() => props.newGradeId ?? props.ladder.grade_id);
const row = computed(
    () => props.ladder.rows.find((r) => r.grade_id === gradeId.value) ?? null,
);
const promoted = computed(
    () =>
        props.newGradeId !== null && props.newGradeId !== props.ladder.grade_id,
);
const changed = computed(
    () =>
        promoted.value ||
        (props.newSalary !== null && props.newSalary !== current.value),
);
const increase = computed(() =>
    changed.value && current.value && salary.value !== null
        ? ((salary.value - current.value) / current.value) * 100
        : null,
);

const fit = computed(() =>
    row.value && salary.value !== null
        ? rangeFit(salary.value, row.value)
        : null,
);
const compa = computed(() =>
    row.value && salary.value !== null
        ? compaRatio(salary.value, row.value)
        : null,
);
const peers = computed(() =>
    row.value && salary.value !== null
        ? vsPeers(salary.value, row.value)
        : null,
);

const money = (v: number | string) => formatMoney(v, props.ladder.currency);
const pct = (v: number) => `${Math.abs(v).toFixed(Math.abs(v) < 10 ? 1 : 0)}%`;

const status = computed(() => {
    switch (fit.value) {
        case 'inside':
            return {
                text: 'Within range',
                class: 'bg-success-soft text-success',
            };
        case 'below':
            return { text: 'Below range', class: 'bg-warning/15 text-warning' };
        case 'above':
            return {
                text: 'Above range',
                class: 'bg-danger-soft text-destructive',
            };
        default:
            return null;
    }
});
</script>

<template>
    <div
        class="grid gap-4 rounded-2xl border border-border/70 bg-card p-5 shadow-card md:grid-cols-[1fr_1.1fr]"
    >
        <div class="flex items-start gap-4">
            <span
                class="flex size-14 shrink-0 items-center justify-center rounded-full text-lg font-bold ring-4 ring-gold-soft"
                :class="
                    changed ? 'bg-gold-sheen text-navy' : 'bg-navy text-gold'
                "
                aria-hidden="true"
                >{{ initialsOf(name) }}</span
            >
            <div class="min-w-0">
                <p class="text-sm text-muted-foreground">
                    {{
                        promoted
                            ? 'Promotion'
                            : changed
                              ? 'New salary'
                              : 'Today'
                    }}
                    <span
                        v-if="status"
                        class="ml-1 rounded-full px-2 py-0.5 text-xs font-semibold"
                        :class="status.class"
                        >{{ status.text }}</span
                    >
                </p>
                <p
                    class="mt-1 text-3xl font-bold tracking-tight text-navy tabular-nums dark:text-foreground"
                >
                    {{ salary !== null ? money(salary) : '—' }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground tabular-nums">
                    <template v-if="increase !== null && current !== null">
                        <span class="font-semibold text-success"
                            >+{{ increase.toFixed(1) }}%</span
                        >
                        from {{ money(current) }}
                    </template>
                    <template v-else-if="current === null"
                        >No current salary on file.</template
                    >
                    <template v-else
                        >Enter a promotion to see the effect.</template
                    >
                </p>
            </div>
        </div>

        <div class="rounded-xl bg-gold-soft/70 p-4 dark:bg-gold-soft">
            <p class="font-semibold text-navy dark:text-foreground" v-if="row">
                {{ row.code }} · {{ row.name }}
            </p>
            <p v-else class="text-sm text-muted-foreground">
                No salary band for this grade in
                {{ ladder.country ?? 'this country' }}.
            </p>

            <ul v-if="row && salary !== null" class="mt-2 space-y-1.5 text-sm">
                <li class="flex items-start gap-2">
                    <CircleCheck
                        v-if="fit === 'inside'"
                        class="mt-0.5 size-4 shrink-0 text-success"
                    />
                    <AlertTriangle
                        v-else
                        class="mt-0.5 size-4 shrink-0"
                        :class="
                            fit === 'above'
                                ? 'text-destructive'
                                : 'text-warning'
                        "
                    />
                    <span v-if="fit === 'inside'"
                        >Inside the {{ row.code }} range ({{ money(row.min) }} –
                        {{ money(row.max) }})</span
                    >
                    <span v-else-if="fit === 'below'"
                        >{{ money(Number(row.min) - salary) }} below the
                        {{ row.code }} minimum of {{ money(row.min) }}</span
                    >
                    <span v-else
                        >{{ money(salary - Number(row.max)) }} above the
                        {{ row.code }} maximum of {{ money(row.max) }}</span
                    >
                </li>
                <li v-if="compa !== null" class="flex items-start gap-2">
                    <span
                        class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full bg-primary text-[0.55rem] font-bold text-white"
                        aria-hidden="true"
                        >÷</span
                    >
                    <span
                        >Compa-ratio
                        <b class="tabular-nums">{{ compa.toFixed(2) }}</b>
                        <span class="text-muted-foreground">
                            (1.00 = middle of the range)</span
                        ></span
                    >
                </li>
                <li class="flex items-start gap-2">
                    <Users class="mt-0.5 size-4 shrink-0 text-primary" />
                    <span v-if="peers !== null"
                        ><b class="tabular-nums">{{ pct(peers) }}</b>
                        {{ peers >= 0 ? 'above' : 'below' }} the median of the
                        {{ row.peer_count }}
                        {{ row.peer_count === 1 ? 'other' : 'others' }} in
                        {{ row.code }}</span
                    >
                    <span v-else-if="row.peer_count === 0"
                        >Nobody else is in {{ row.code }} here yet</span
                    >
                    <span v-else
                        >Fewer than {{ ladder.min_peers }} others in
                        {{ row.code }}, so no comparison is shown</span
                    >
                </li>
            </ul>
        </div>
    </div>
</template>
