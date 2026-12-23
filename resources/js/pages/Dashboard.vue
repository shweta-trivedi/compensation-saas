<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatDate, formatMoney } from '@/lib/format';
import {
    ArrowRight,
    CheckCircle2,
    Circle,
    ClipboardCheck,
    ClipboardList,
    Gauge,
    TrendingDown,
    TrendingUp,
    UserPlus,
    UsersRound,
    CalendarRange,
    ChartNoAxesColumn,
} from '@lucide/vue';
import { computed } from 'vue';
import PositionChart from '@/components/PositionChart.vue';
import StatCard from '@/components/StatCard.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as bandsIndex } from '@/routes/bands';
import { index as cyclesIndex, show as cycleShow } from '@/routes/cycles';
import { create as newImport } from '@/routes/imports';
import { index as organizationIndex } from '@/routes/organization';
import { index as ratingsIndex } from '@/routes/ratings';
import {
    index as worksheetIndex,
    show as worksheetShow,
} from '@/routes/worksheet';
import { useAppNav } from '@/composables/useAppNav';

type Task = {
    kind: 'plan' | 'approve';
    cycle_id: number;
    cycle: string;
    count: number;
};
type Cycle = {
    id: number;
    name: string;
    effective_date: string;
    currency: string;
    counts: {
        not_started: number;
        draft: number;
        submitted: number;
        approved: number;
    };
    merit_budget: string;
    merit_spent: string;
};

const props = defineProps<{
    firstName: string;
    company: string | null;
    currency: string | null;
    tasks: Task[];
    setup: { key: string; done: boolean; count: number }[] | null;
    people: {
        active: number;
        onLeave: number;
        newHires: number;
        departments: number;
    } | null;
    pay: {
        inBands: number;
        noBand: number;
        averageCompaRatio: string | null;
        positions: Record<string, number>;
    } | null;
    cycles: Cycle[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});

const greeting = computed(() => {
    const h = new Date().getHours();

    return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
});

const setupSteps: Record<
    string,
    { title: string; text: string; href: ReturnType<typeof dashboard> }
> = {
    employees: {
        title: 'Import your employees',
        text: 'Upload a spreadsheet from your HR system.',
        href: newImport(),
    },
    grades: {
        title: 'Check grades',
        text: 'Grades come from the import; review them under Organization.',
        href: organizationIndex(),
    },
    bands: {
        title: 'Add salary bands',
        text: 'Pay ranges per grade and country, by hand or from a file.',
        href: bandsIndex(),
    },
    ratings: {
        title: 'Set up the rating scale',
        text: 'Your performance ratings, best first.',
        href: ratingsIndex(),
    },
    cycle: {
        title: 'Create a review cycle',
        text: 'Budget, eligibility and the merit grid.',
        href: cyclesIndex(),
    },
    launch: {
        title: 'Launch it to managers',
        text: 'Managers plan increases in their worksheet.',
        href: cyclesIndex(),
    },
};

const setupDone = computed(
    () => props.setup?.filter((s) => s.done).length ?? 0,
);
const nextStep = computed(() => props.setup?.find((s) => !s.done)?.key);

const share = (n: number, total: number) =>
    total > 0 ? Math.round((n / total) * 100) : 0;
const belowShare = computed(() =>
    props.pay ? share(props.pay.positions.below ?? 0, props.pay.inBands) : 0,
);
const aboveShare = computed(() =>
    props.pay ? share(props.pay.positions.above ?? 0, props.pay.inBands) : 0,
);

const cycleTotal = (c: Cycle) =>
    c.counts.not_started +
    c.counts.draft +
    c.counts.submitted +
    c.counts.approved;
// Distinct colours per status; each is also named in the legend with its count.
const progressSegments = [
    { key: 'approved', label: 'Approved', class: 'bg-emerald-600' },
    { key: 'submitted', label: 'Waiting for approval', class: 'bg-amber-500' },
    { key: 'draft', label: 'Draft', class: 'bg-indigo-500' },
] as const;

// Second key figure: review progress when a cycle is open, otherwise who still needs a band.
const openCycle = computed(() => props.cycles[0] ?? null);
const planned = computed(() =>
    openCycle.value
        ? cycleTotal(openCycle.value) - openCycle.value.counts.not_started
        : 0,
);
const outside = computed(() =>
    props.pay
        ? (props.pay.positions.below ?? 0) + (props.pay.positions.above ?? 0)
        : 0,
);

// The few things this kind of user does most, one click from home.
const { persona } = useAppNav();
const quickActions = computed(() => {
    switch (persona.value) {
        case 'manager':
            return [
                {
                    title: "Plan my team's raises",
                    href: worksheetIndex(),
                    icon: ClipboardList,
                },
            ];
        case 'finance':
            return [
                {
                    title: 'Review approvals',
                    href: worksheetIndex(),
                    icon: ClipboardCheck,
                },
            ];
        case 'viewer':
            return [];
        default:
            return [
                {
                    title: 'Review cycles',
                    href: cyclesIndex(),
                    icon: CalendarRange,
                },
                {
                    title: 'Worksheets',
                    href: worksheetIndex(),
                    icon: ClipboardList,
                },
            ];
    }
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
        <div
            class="relative overflow-hidden rounded-2xl border border-border/70 bg-card px-6 py-7 shadow-card md:px-8"
        >
            <div
                class="pointer-events-none absolute inset-y-0 right-0 w-1/2 bg-[radial-gradient(120%_120%_at_100%_0%,var(--gold-soft)_0%,transparent_60%)]"
                aria-hidden="true"
            ></div>
            <p
                class="relative text-xs font-semibold tracking-[0.18em] text-gold-ink uppercase"
            >
                {{ company ?? 'Your company' }}
            </p>
            <h1
                class="relative mt-2 text-3xl font-bold tracking-tight text-navy dark:text-foreground"
            >
                {{ greeting }}, {{ firstName }}
            </h1>
            <p class="relative mt-1 text-sm text-muted-foreground">
                Here is what needs your attention today.
            </p>
            <nav
                v-if="quickActions.length"
                class="relative z-10 mt-5 flex flex-wrap gap-2"
                aria-label="Quick actions"
            >
                <Button
                    v-for="(a, i) in quickActions"
                    :key="a.title"
                    as-child
                    :variant="i === 0 ? 'default' : 'outline'"
                    size="lg"
                >
                    <Link :href="a.href">
                        <component :is="a.icon" class="size-4" />
                        {{ a.title }}
                    </Link>
                </Button>
            </nav>
        </div>

        <!-- To do -->
        <section v-if="tasks.length" class="grid gap-3 md:grid-cols-2">
            <Link
                v-for="t in tasks"
                :key="`${t.kind}-${t.cycle_id}`"
                :href="
                    worksheetShow.url(t.cycle_id, {
                        query: {
                            view: t.kind === 'plan' ? 'team' : 'approvals',
                        },
                    })
                "
                class="group flex items-center gap-4 rounded-2xl border border-border/70 bg-card p-4 shadow-card transition hover:-translate-y-0.5 hover:border-gold/60"
            >
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-navy text-gold shadow-sm"
                >
                    <ClipboardList v-if="t.kind === 'plan'" class="size-5" />
                    <ClipboardCheck v-else class="size-5" />
                </span>
                <span class="flex-1">
                    <span class="block font-medium">
                        {{
                            t.kind === 'plan'
                                ? `Plan increases for ${t.count} ${t.count === 1 ? 'person' : 'people'}`
                                : `${t.count} ${t.count === 1 ? 'increase' : 'increases'} waiting for your approval`
                        }}
                    </span>
                    <span class="text-sm text-muted-foreground">{{
                        t.cycle
                    }}</span>
                </span>
                <ArrowRight
                    class="size-4 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-primary"
                />
            </Link>
        </section>

        <!-- Setup checklist -->
        <section
            v-if="setup && setupDone < setup.length"
            class="rounded-2xl border border-border/70 bg-card p-5 shadow-card"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">
                        Get ready for your first review
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ setupDone }} of {{ setup.length }} steps done
                    </p>
                </div>
                <div class="h-2 w-48 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-2 rounded-full bg-brand"
                        :style="{
                            width: `${(setupDone / setup.length) * 100}%`,
                        }"
                    ></div>
                </div>
            </div>
            <ol class="mt-4 grid gap-2 md:grid-cols-2 lg:grid-cols-3">
                <li v-for="s in setup" :key="s.key">
                    <Link
                        :href="setupSteps[s.key].href"
                        class="flex h-full gap-3 rounded-lg border p-3 transition hover:bg-accent/60"
                        :class="
                            nextStep === s.key
                                ? 'border-primary/50 bg-accent/40'
                                : ''
                        "
                    >
                        <CheckCircle2
                            v-if="s.done"
                            class="mt-0.5 size-5 shrink-0 text-success"
                        />
                        <Circle
                            v-else
                            class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                        />
                        <span>
                            <span
                                class="block text-sm font-medium"
                                :class="
                                    s.done
                                        ? 'text-muted-foreground line-through'
                                        : ''
                                "
                                >{{ setupSteps[s.key].title }}</span
                            >
                            <span class="text-xs text-muted-foreground">{{
                                setupSteps[s.key].text
                            }}</span>
                        </span>
                    </Link>
                </li>
            </ol>
        </section>

        <!-- Key figures -->
        <section
            v-if="people || pay"
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <template v-if="people">
                <StatCard
                    label="Active employees"
                    :value="people.active"
                    :hint="`${people.onLeave} on leave · ${people.departments} departments`"
                    :icon="UsersRound"
                />
                <StatCard
                    v-if="openCycle"
                    label="Increases planned"
                    :value="`${planned} of ${cycleTotal(openCycle)}`"
                    :hint="`${openCycle.counts.not_started} not started · ${openCycle.counts.submitted} waiting for approval`"
                    :icon="ClipboardList"
                />
                <StatCard
                    v-else-if="pay && pay.noBand > 0"
                    label="Need a salary band"
                    :value="pay.noBand"
                    hint="Add bands so they can be reviewed"
                    :icon="ChartNoAxesColumn"
                />
                <StatCard
                    v-else
                    label="New hires"
                    :value="people.newHires"
                    hint="Joined in the last 90 days"
                    :icon="UserPlus"
                />
            </template>
            <template v-if="pay">
                <StatCard
                    label="Average compa-ratio"
                    :value="pay.averageCompaRatio ?? '—'"
                    :hint="
                        pay.inBands
                            ? `Across ${pay.inBands} people with a band · 1.00 = midpoint`
                            : 'Add salary bands to see this'
                    "
                    :icon="Gauge"
                />
                <StatCard
                    label="Outside their band"
                    :value="outside"
                    :hint="
                        outside === 0
                            ? 'Everyone is inside their range'
                            : `${belowShare}% below · ${aboveShare}% above`
                    "
                    :icon="
                        outside === 0
                            ? CheckCircle2
                            : belowShare >= aboveShare
                              ? TrendingDown
                              : TrendingUp
                    "
                />
            </template>
        </section>

        <div class="grid gap-6 lg:grid-cols-5">
            <!-- Band positions -->
            <section
                v-if="pay"
                class="rounded-2xl border border-border/70 bg-card p-5 shadow-card lg:col-span-3"
            >
                <h2 class="font-semibold">Where salaries sit in their band</h2>
                <p class="text-sm text-muted-foreground">
                    Active employees by position between band minimum and
                    maximum.
                    <template v-if="pay.noBand"
                        >{{ pay.noBand }} have no matching band.</template
                    >
                </p>
                <div v-if="pay.inBands" class="mt-4">
                    <PositionChart :positions="pay.positions" />
                </div>
                <div
                    v-else
                    class="mt-4 rounded-lg border border-dashed p-8 text-center text-sm"
                >
                    <p class="text-muted-foreground">
                        No employee matches a salary band yet.
                    </p>
                    <Button as-child variant="outline" size="sm" class="mt-3">
                        <Link :href="bandsIndex()">Add salary bands</Link>
                    </Button>
                </div>
            </section>

            <!-- Open cycles -->
            <section
                v-if="cycles.length || setup"
                class="rounded-2xl border border-border/70 bg-card p-5 shadow-card"
                :class="pay ? 'lg:col-span-2' : 'lg:col-span-5'"
            >
                <h2 class="font-semibold">Review cycles</h2>
                <p
                    v-if="!cycles.length"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    No cycle is open.
                    <Link
                        :href="cyclesIndex()"
                        class="text-primary underline-offset-4 hover:underline"
                        >Create one</Link
                    >
                    when you're ready.
                </p>
                <div
                    v-for="c in cycles"
                    :key="c.id"
                    class="mt-4 border-t pt-4 first-of-type:border-0 first-of-type:pt-0"
                >
                    <div class="flex items-baseline justify-between gap-2">
                        <Link
                            :href="cycleShow(c.id)"
                            class="font-medium underline-offset-4 hover:underline"
                            >{{ c.name }}</Link
                        >
                        <span class="text-xs text-muted-foreground"
                            >Effective {{ formatDate(c.effective_date) }}</span
                        >
                    </div>
                    <div
                        class="mt-3 flex h-2.5 gap-[2px] overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
                        role="img"
                        :aria-label="`${c.counts.approved} approved, ${c.counts.submitted} waiting, ${c.counts.draft} draft, ${c.counts.not_started} not started`"
                    >
                        <div
                            v-for="seg in progressSegments"
                            :key="seg.key"
                            :class="seg.class"
                            :style="{
                                width: `${share(c.counts[seg.key], cycleTotal(c))}%`,
                            }"
                        ></div>
                    </div>
                    <ul
                        class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-foreground"
                    >
                        <li
                            v-for="seg in progressSegments"
                            :key="seg.key"
                            class="flex items-center gap-1.5"
                        >
                            <span
                                class="size-2.5 rounded-full"
                                :class="seg.class"
                            ></span>
                            {{ seg.label }}
                            <b class="tabular-nums">{{ c.counts[seg.key] }}</b>
                        </li>
                        <li class="flex items-center gap-1.5">
                            <span
                                class="size-2.5 rounded-full bg-slate-200 ring-1 ring-slate-400"
                            ></span>
                            Not started
                            <b class="tabular-nums">{{
                                c.counts.not_started
                            }}</b>
                        </li>
                    </ul>
                    <p class="mt-3 text-sm">
                        Merit budget used:
                        <span class="font-medium tabular-nums">{{
                            formatMoney(c.merit_spent, c.currency)
                        }}</span>
                        of
                        <span class="tabular-nums">{{
                            formatMoney(c.merit_budget, c.currency)
                        }}</span>
                    </p>
                </div>
            </section>
        </div>

        <div
            v-if="!tasks.length && !setup && !people && !pay && !cycles.length"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <p class="font-medium">You're all caught up</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Nothing needs your attention right now.
            </p>
        </div>
    </div>
</template>
