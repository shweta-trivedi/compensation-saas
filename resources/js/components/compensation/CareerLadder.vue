<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatMoney, formatMoneyShort } from '@/lib/format';
import type { Ladder, LadderRow } from '@/lib/ladder';
import { initialsOf, niceTicks } from '@/lib/ladder';

/**
 * Career ladder: one row per grade (senior at the top), the grade's salary range as a bar with
 * its middle marked, colleagues as small dots, and this person as the large dot. With a
 * `target` (a planned promotion or new salary) the large dot moves there and a dashed ring
 * stays where they are today.
 */
const props = defineProps<{
    ladder: Ladder;
    name: string;
    target?: { gradeId: number | null; salary: number | null } | null;
}>();

const WINDOW = 8;
const showAll = ref(false);
const showTable = ref(false);

const currentGrade = computed(() => props.ladder.grade_id);
const currentSalary = computed(() =>
    props.ladder.salary !== null ? Number(props.ladder.salary) : null,
);
const targetGrade = computed(() => props.target?.gradeId ?? currentGrade.value);
const targetSalary = computed(
    () => props.target?.salary ?? currentSalary.value,
);
const moved = computed(
    () =>
        props.target != null &&
        targetSalary.value !== null &&
        (targetGrade.value !== currentGrade.value ||
            targetSalary.value !== currentSalary.value),
);
const initials = computed(() => initialsOf(props.name));
const money = (v: number | string) => formatMoney(v, props.ladder.currency);

// Long ladders: show the grades around today's and the target grade, senior on top.
const visible = computed((): LadderRow[] => {
    const rows = props.ladder.rows;
    if (showAll.value || rows.length <= WINDOW) {
        return [...rows].reverse();
    }
    const marks = [currentGrade.value, targetGrade.value]
        .map((id) => rows.findIndex((r) => r.grade_id === id))
        .filter((i) => i >= 0);
    const from = Math.max(0, Math.min(...(marks.length ? marks : [0])) - 2);
    const to = Math.min(
        rows.length,
        Math.max(from + WINDOW, Math.max(...(marks.length ? marks : [0])) + 3),
    );

    return rows.slice(from, to).reverse();
});
const hidden = computed(() => props.ladder.rows.length - visible.value.length);

// Shared salary axis for every row.
const domain = computed(() => {
    const values: number[] = [];
    for (const r of visible.value) {
        values.push(Number(r.min), Number(r.max));
        r.peers.forEach((p) => values.push(Number(p.salary)));
    }
    for (const v of [currentSalary.value, targetSalary.value]) {
        if (v !== null) {
            values.push(v);
        }
    }
    const lo = Math.min(...values);
    const hi = Math.max(...values);
    const pad = (hi - lo) * 0.06 || hi * 0.1 || 1;

    return { lo: Math.max(0, lo - pad), hi: hi + pad };
});
const ticks = computed(() => niceTicks(domain.value.lo, domain.value.hi, 4));
const x = (v: number | string): number => {
    const { lo, hi } = domain.value;

    return Math.min(100, Math.max(0, ((Number(v) - lo) / (hi - lo)) * 100));
};

// Colleagues close together are nudged up and down so they stay readable.
function peerDots(row: LadderRow) {
    let last = -100;
    let up = false;

    return row.peers.map((p) => {
        const left = x(p.salary);
        const close = left - last < 3;
        up = close ? !up : false;
        last = left;

        return { ...p, left, offset: close ? (up ? -9 : 9) : 0 };
    });
}

type Tip = { grade: number; left: number; text: string };
const tip = ref<Tip | null>(null);
const show = (grade: number, left: number, text: string) =>
    (tip.value = { grade, left, text });
const hide = () => (tip.value = null);
</script>

<template>
    <div class="text-sm">
        <p
            v-if="ladder.reason || !ladder.rows.length"
            class="rounded-xl border border-dashed p-4 text-muted-foreground"
        >
            {{ ladder.reason ?? 'No salary bands to show.' }}
        </p>

        <template v-else>
            <div class="relative" @mouseleave="hide">
                <div
                    v-for="row in visible"
                    :key="row.grade_id"
                    class="grid grid-cols-[6.5rem_1fr] items-stretch border-t border-border/70 sm:grid-cols-[10rem_1fr]"
                    :class="
                        row.grade_id === targetGrade
                            ? 'bg-gold-soft/60'
                            : row.grade_id === currentGrade
                              ? 'bg-muted/50'
                              : ''
                    "
                >
                    <div class="py-3 pr-3 pl-2">
                        <p
                            class="leading-tight font-semibold text-navy dark:text-foreground"
                        >
                            {{ row.code }}
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ row.name }}
                        </p>
                        <p
                            v-if="row.grade_id === targetGrade && moved"
                            class="mt-0.5 text-[0.7rem] font-semibold text-gold-ink"
                        >
                            {{
                                targetGrade !== currentGrade
                                    ? 'New grade'
                                    : 'New salary'
                            }}
                        </p>
                        <p
                            v-else-if="row.grade_id === currentGrade"
                            class="mt-0.5 text-[0.7rem] font-semibold text-primary"
                        >
                            Today
                        </p>
                    </div>

                    <div class="relative h-16">
                        <!-- grid lines -->
                        <span
                            v-for="t in ticks"
                            :key="t"
                            class="absolute inset-y-0 w-px bg-border/60"
                            :style="{ left: `${x(t)}%` }"
                        ></span>
                        <!-- salary line through every grade -->
                        <span
                            v-if="targetSalary !== null"
                            class="absolute inset-y-0 w-px bg-navy/35 dark:bg-foreground/40"
                            :style="{ left: `${x(targetSalary)}%` }"
                        ></span>
                        <!-- range bar and its middle -->
                        <button
                            type="button"
                            class="absolute top-1/2 h-2.5 -translate-y-1/2 rounded-full bg-primary/25 outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            :style="{
                                left: `${x(row.min)}%`,
                                width: `${Math.max(0.5, x(row.max) - x(row.min))}%`,
                            }"
                            :aria-label="`${row.code} range ${money(row.min)} to ${money(row.max)}, middle ${money(row.mid)}`"
                            @mouseenter="
                                show(
                                    row.grade_id,
                                    x(row.mid),
                                    `${row.code}: ${money(row.min)} – ${money(row.max)} · middle ${money(row.mid)}`,
                                )
                            "
                            @focus="
                                show(
                                    row.grade_id,
                                    x(row.mid),
                                    `${row.code}: ${money(row.min)} – ${money(row.max)} · middle ${money(row.mid)}`,
                                )
                            "
                            @blur="hide"
                        ></button>
                        <span
                            class="pointer-events-none absolute top-1/2 h-4 w-0.5 -translate-x-1/2 -translate-y-1/2 rounded bg-primary/80"
                            :style="{ left: `${x(row.mid)}%` }"
                        ></span>

                        <!-- others: median only, when pay is private -->
                        <button
                            v-if="!ladder.show_people && row.peer_median"
                            type="button"
                            class="absolute top-1/2 size-3 -translate-x-1/2 -translate-y-1/2 rotate-45 rounded-[2px] border-2 border-card bg-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            :style="{ left: `${x(row.peer_median)}%` }"
                            :aria-label="`Median of ${row.peer_count} others in ${row.code}: ${money(row.peer_median)}`"
                            @mouseenter="
                                show(
                                    row.grade_id,
                                    x(row.peer_median),
                                    `Median of ${row.peer_count} others: ${money(row.peer_median)}`,
                                )
                            "
                            @focus="
                                show(
                                    row.grade_id,
                                    x(row.peer_median),
                                    `Median of ${row.peer_count} others: ${money(row.peer_median)}`,
                                )
                            "
                            @blur="hide"
                        ></button>
                        <!-- others: one dot each -->
                        <button
                            v-for="(p, i) in peerDots(row)"
                            :key="i"
                            type="button"
                            class="absolute top-1/2 flex size-6 items-center justify-center rounded-full border border-border bg-card text-[0.6rem] font-semibold text-muted-foreground shadow-sm outline-none hover:z-10 hover:border-primary focus-visible:ring-2 focus-visible:ring-primary"
                            :style="{
                                left: `${p.left}%`,
                                transform: `translate(-50%, calc(-50% + ${p.offset}px))`,
                            }"
                            :aria-label="`${p.initials}: ${money(p.salary)}`"
                            @mouseenter="
                                show(
                                    row.grade_id,
                                    p.left,
                                    `${p.initials} · ${money(p.salary)}`,
                                )
                            "
                            @focus="
                                show(
                                    row.grade_id,
                                    p.left,
                                    `${p.initials} · ${money(p.salary)}`,
                                )
                            "
                            @blur="hide"
                        >
                            {{ p.initials }}
                        </button>

                        <!-- where they are today, when the plan moves them -->
                        <span
                            v-if="
                                moved &&
                                row.grade_id === currentGrade &&
                                currentSalary !== null
                            "
                            class="absolute top-1/2 z-10 flex size-8 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-dashed border-navy/60 bg-card/80 text-[0.65rem] font-semibold text-navy/80 dark:border-foreground/60 dark:text-foreground/80"
                            :style="{ left: `${x(currentSalary)}%` }"
                            :title="`Today: ${money(currentSalary)}`"
                            >{{ initials }}</span
                        >
                        <!-- this person -->
                        <button
                            v-if="
                                row.grade_id === targetGrade &&
                                targetSalary !== null
                            "
                            type="button"
                            class="absolute top-1/2 z-20 flex size-10 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full text-xs font-bold shadow-brand ring-[3px] ring-card outline-none focus-visible:ring-primary"
                            :class="
                                moved
                                    ? 'bg-gold-sheen text-navy'
                                    : 'bg-navy text-gold'
                            "
                            :style="{ left: `${x(targetSalary)}%` }"
                            :aria-label="`${name}: ${money(targetSalary)}${moved ? ' after the change' : ' today'}`"
                            @mouseenter="
                                show(
                                    row.grade_id,
                                    x(targetSalary),
                                    `${name} · ${money(targetSalary)}${moved ? ' after the change' : ''}`,
                                )
                            "
                            @focus="
                                show(
                                    row.grade_id,
                                    x(targetSalary),
                                    `${name} · ${money(targetSalary)}${moved ? ' after the change' : ''}`,
                                )
                            "
                            @blur="hide"
                        >
                            {{ initials }}
                        </button>

                        <!-- tooltip -->
                        <span
                            v-if="tip && tip.grade === row.grade_id"
                            role="tooltip"
                            class="pointer-events-none absolute -top-2 z-30 rounded-md bg-navy px-2 py-1 text-xs whitespace-nowrap text-white shadow-lg"
                            :style="{
                                left: `${Math.min(80, Math.max(20, tip.left))}%`,
                                transform: `translate(-50%, -100%)`,
                            }"
                            >{{ tip.text }}</span
                        >
                    </div>
                </div>

                <!-- axis -->
                <div
                    class="grid grid-cols-[6.5rem_1fr] border-t border-border sm:grid-cols-[10rem_1fr]"
                >
                    <span></span>
                    <div class="relative h-7">
                        <span
                            v-for="t in ticks"
                            :key="t"
                            class="absolute top-1.5 -translate-x-1/2 text-xs text-muted-foreground tabular-nums"
                            :style="{ left: `${x(t)}%` }"
                            >{{ formatMoneyShort(t, ladder.currency) }}</span
                        >
                    </div>
                </div>
            </div>

            <!-- legend and options -->
            <div
                class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted-foreground"
            >
                <span class="flex items-center gap-1.5"
                    ><span class="h-2 w-6 rounded-full bg-primary/25"></span>
                    Salary range (min–max)</span
                >
                <span class="flex items-center gap-1.5"
                    ><span class="h-3 w-0.5 rounded bg-primary/80"></span>
                    Middle of range</span
                >
                <span class="flex items-center gap-1.5"
                    ><span class="size-3 rounded-full bg-navy"></span> {{ name
                    }}{{ moved ? ' after the change' : '' }}</span
                >
                <span v-if="moved" class="flex items-center gap-1.5"
                    ><span
                        class="size-3 rounded-full border-2 border-dashed border-navy/60"
                    ></span>
                    Today</span
                >
                <span
                    v-if="ladder.show_people"
                    class="flex items-center gap-1.5"
                    ><span
                        class="size-3 rounded-full border border-border bg-card"
                    ></span>
                    Others in the grade</span
                >
                <span v-else class="flex items-center gap-1.5"
                    ><span
                        class="size-2.5 rotate-45 rounded-[2px] bg-muted-foreground"
                    ></span>
                    Median of others ({{ ladder.min_peers }}+ people)</span
                >
                <span class="ml-auto flex gap-3">
                    <button
                        v-if="hidden > 0 || showAll"
                        type="button"
                        class="font-medium text-primary hover:underline"
                        @click="showAll = !showAll"
                    >
                        {{
                            showAll
                                ? 'Show nearby grades'
                                : `Show all ${ladder.rows.length} grades`
                        }}
                    </button>
                    <button
                        type="button"
                        class="font-medium text-primary hover:underline"
                        @click="showTable = !showTable"
                    >
                        {{ showTable ? 'Hide table' : 'Show as table' }}
                    </button>
                </span>
            </div>

            <div
                v-if="showTable"
                class="mt-3 overflow-x-auto rounded-xl border"
            >
                <table class="w-full text-xs">
                    <thead class="bg-muted/60 text-left text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Grade</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Min
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Middle
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Max
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Others
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Their median
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y tabular-nums">
                        <tr
                            v-for="row in [...ladder.rows].reverse()"
                            :key="row.grade_id"
                        >
                            <td class="px-3 py-1.5">
                                <span class="font-medium">{{ row.code }}</span>
                                {{ row.name }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{ money(row.min) }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{ money(row.mid) }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{ money(row.max) }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{ row.peer_count }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{
                                    row.peer_median
                                        ? money(row.peer_median)
                                        : '—'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
