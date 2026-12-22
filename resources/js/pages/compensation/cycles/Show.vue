<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { Pencil, RefreshCw, Rocket, Search, Trash2, Undo2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ScenarioSimulator from '@/components/compensation/ScenarioSimulator.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { positionClass } from '@/lib/bands';
import {
    budget as budgetRoute,
    close as closeRoute,
    destroy,
    grid as gridRoute,
    index,
    launch,
    refresh,
    show,
    update,
} from '@/routes/cycles';
import { index as ratingsIndex } from '@/routes/ratings';
import { show as worksheetShow } from '@/routes/worksheet';
import type { Paginated } from '@/types';

type Tab =
    | 'settings'
    | 'grid'
    | 'participants'
    | 'budget'
    | 'scenarios'
    | 'history';
type PoolKey = 'merit' | 'promotion';
type Option = { id: number; name: string };
type Cell = { guideline: string; min: string; max: string };
type Pool = {
    computed: string;
    budget: string;
    overridden: boolean;
    spent: string;
};
type BudgetRow = {
    manager_id: number | null;
    name: string;
    people: number;
    base: string;
    merit: Pool;
    promotion: Pool;
    rollup: {
        people: number;
        merit_budget: string;
        merit_spent: string;
        promotion_budget: string;
        promotion_spent: string;
    };
    depth: number;
};
type Participant = {
    id: number;
    employee_id: number;
    name: string;
    code: string;
    job_title: string | null;
    manager: string | null;
    grade: string | null;
    country: string | null;
    eligible: boolean;
    reason: string | null;
    salary: string | null;
    currency: string | null;
    compa_ratio: string | null;
    position: string | null;
    rating: string | null;
    rating_text: string | null;
    proration: string;
    guideline: Cell | null;
    status: string;
};
type Filters = {
    country_codes: string[];
    grade_ids: number[];
    department_ids: number[];
    business_unit_ids: number[];
};
type Cycle = {
    id: number;
    name: string;
    status: 'draft' | 'open' | 'closed';
    currency: string;
    effective_date: string;
    rating_period: string | null;
    eligibility_cutoff: string | null;
    filters: Filters;
    proration: boolean;
    proration_start: string | null;
    lump_sum_above_max: boolean;
    finance_approval: boolean;
    merit_budget_percent: string;
    promotion_budget_percent: string;
    launched_at: string | null;
};

const props = defineProps<{
    cycle: Cycle;
    tab: Tab;
    ratings: { id: number; label: string }[];
    summary: {
        eligible: number;
        ineligible: number;
        reasons: Record<string, number>;
        preview: boolean;
    };
    options?: {
        countries: { value: string; label: string }[];
        grades: Option[];
        departments: Option[];
        businessUnits: Option[];
        ratingPeriods: string[];
    };
    grid?: Record<string, Cell>;
    participants?: Paginated<Participant> | null;
    filters?: { show: string; search: string };
    budget?: {
        rows: BudgetRow[];
        totals: Record<string, string | number>;
        missingRates: number;
    };
    simulation?: InstanceType<typeof ScenarioSimulator>['$props']['simulation'];
    events?: {
        id: number;
        action: string;
        details: Record<string, unknown>;
        user: string | null;
        at: string;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Review cycles', href: index() }] },
});

const errors = computed(() => usePage().props.errors as Record<string, string>);
const closed = computed(() => props.cycle.status === 'closed');
const money = (amount: string | number) =>
    formatMoney(String(amount), props.cycle.currency);

const tabs: { key: Tab; label: string }[] = [
    { key: 'settings', label: 'Settings' },
    { key: 'grid', label: 'Merit grid' },
    { key: 'participants', label: 'Participants' },
    { key: 'budget', label: 'Budget' },
    { key: 'scenarios', label: 'Scenarios' },
    { key: 'history', label: 'History' },
];
const tabHref = (tab: Tab) => show.url(props.cycle.id, { query: { tab } });

const statusLabel = { draft: 'Draft', open: 'Open', closed: 'Closed' };

// ---- Actions ----------------------------------------------------------------
const busy = ref(false);
const withBusy = {
    preserveScroll: true,
    onStart: () => (busy.value = true),
    onFinish: () => (busy.value = false),
};

function doLaunch(): void {
    if (
        confirm(
            `Launch “${props.cycle.name}”? ${props.summary.eligible} eligible employees will be added and managers can start.`,
        )
    ) {
        router.post(launch.url(props.cycle.id), {}, withBusy);
    }
}

function doRefresh(): void {
    router.post(refresh.url(props.cycle.id), {}, withBusy);
}

function doClose(): void {
    if (
        confirm(
            `Close “${props.cycle.name}”? Approved increases become new salaries from ${formatDate(props.cycle.effective_date)}. This cannot be undone.`,
        )
    ) {
        router.post(closeRoute.url(props.cycle.id), {}, withBusy);
    }
}

const closeErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([k]) => k === 'close' || k.startsWith('close.'))
        .map(([, v]) => v),
);

function doDelete(): void {
    if (confirm(`Delete the draft “${props.cycle.name}”?`)) {
        router.delete(destroy.url(props.cycle.id));
    }
}

// ---- Settings ---------------------------------------------------------------
const settings = reactive({
    name: props.cycle.name,
    effective_date: props.cycle.effective_date,
    rating_period: props.cycle.rating_period ?? '',
    eligibility_cutoff: props.cycle.eligibility_cutoff ?? '',
    proration: props.cycle.proration,
    proration_start: props.cycle.proration_start ?? '',
    lump_sum_above_max: props.cycle.lump_sum_above_max,
    finance_approval: props.cycle.finance_approval,
    merit_budget_percent: props.cycle.merit_budget_percent,
    promotion_budget_percent: props.cycle.promotion_budget_percent,
});

// Filter selections, kept as strings so one checkbox helper fits every list.
const picked = reactive<Record<keyof Filters, string[]>>({
    country_codes: [...props.cycle.filters.country_codes],
    grade_ids: props.cycle.filters.grade_ids.map(String),
    department_ids: props.cycle.filters.department_ids.map(String),
    business_unit_ids: props.cycle.filters.business_unit_ids.map(String),
});

function saveSettings(): void {
    router.put(
        update.url(props.cycle.id),
        {
            ...settings,
            rating_period: settings.rating_period || null,
            eligibility_cutoff: settings.eligibility_cutoff || null,
            proration_start: settings.proration_start || null,
            filters: {
                country_codes: picked.country_codes,
                grade_ids: picked.grade_ids.map(Number),
                department_ids: picked.department_ids.map(Number),
                business_unit_ids: picked.business_unit_ids.map(Number),
            },
        },
        withBusy,
    );
}

const filterGroups = computed(() => {
    const o = props.options;
    if (!o) {
        return [];
    }

    const ids = (list: Option[]) =>
        list.map((x) => ({ value: String(x.id), label: x.name }));

    return [
        {
            key: 'country_codes' as const,
            title: 'Countries',
            items: o.countries,
        },
        { key: 'grade_ids' as const, title: 'Grades', items: ids(o.grades) },
        {
            key: 'department_ids' as const,
            title: 'Departments',
            items: ids(o.departments),
        },
        {
            key: 'business_unit_ids' as const,
            title: 'Business units',
            items: ids(o.businessUnits),
        },
    ];
});

function toggle(key: keyof Filters, value: string): void {
    const list = picked[key];
    const i = list.indexOf(value);
    if (i === -1) {
        list.push(value);
    } else {
        list.splice(i, 1);
    }
}

// ---- Merit grid -------------------------------------------------------------
const positions = [
    { key: 'below', label: 'Below range', hint: 'Under the minimum' },
    { key: 'q1', label: 'Q1', hint: 'Lowest quarter' },
    { key: 'q2', label: 'Q2', hint: 'Up to midpoint' },
    { key: 'q3', label: 'Q3', hint: 'Past midpoint' },
    { key: 'q4', label: 'Q4', hint: 'Top quarter' },
    { key: 'above', label: 'Above range', hint: 'Over the maximum' },
];
const cellKey = (ratingId: number, position: string) =>
    `${ratingId}|${position}`;
const cells = reactive<Record<string, Cell>>({});
for (const r of props.ratings) {
    for (const p of positions) {
        const key = cellKey(r.id, p.key);
        cells[key] = {
            ...(props.grid?.[key] ?? { guideline: '', min: '', max: '' }),
        };
    }
}
const spread = ref('1');

// View mode by default; editing starts with "Edit grid" (or straight away if empty).
const gridEditing = ref(Object.keys(props.grid ?? {}).length === 0);
const hovered = ref<{ rating: number; position: string } | null>(null);

function resetCells(): void {
    for (const r of props.ratings) {
        for (const p of positions) {
            const key = cellKey(r.id, p.key);
            cells[key] = {
                ...(props.grid?.[key] ?? { guideline: '', min: '', max: '' }),
            };
        }
    }
}

function cancelGrid(): void {
    resetCells();
    gridEditing.value = false;
}

/** "Meets, in Q1 (lowest quarter): suggest 5%, anything from 4% to 6% without a reason." */
function explainCell(ratingId: number, position: string): string {
    const rating = props.ratings.find((r) => r.id === ratingId)?.label ?? '';
    const pos = positions.find((x) => x.key === position);
    const c = cells[cellKey(ratingId, position)];
    const where = `${rating}, ${pos?.label} (${pos?.hint.toLowerCase()})`;
    if (!c || c.guideline === '') {
        return `${where}: no suggestion. Managers decide and write a reason.`;
    }
    const min = c.min === '' ? c.guideline : c.min;
    const max = c.max === '' ? c.guideline : c.max;

    return `${where}: suggest ${c.guideline}% raise. Anything from ${min}% to ${max}% needs no reason.`;
}

const gridExample = computed(() => {
    for (const r of props.ratings) {
        for (const p of positions) {
            if (cells[cellKey(r.id, p.key)].guideline !== '') {
                return explainCell(r.id, p.key);
            }
        }
    }

    return null;
});

// Heat map: one hue, light to deep, by the size of the guideline.
const topGuideline = computed(() =>
    Math.max(1, ...Object.values(cells).map((c) => Number(c.guideline) || 0)),
);

function cellShade(ratingId: number, position: string): number {
    const g = Number(cells[cellKey(ratingId, position)].guideline);

    return Number.isFinite(g) && g > 0 ? g / topGuideline.value : 0;
}

function cellStyle(ratingId: number, position: string) {
    const t = cellShade(ratingId, position);
    if (t === 0) {
        return {};
    }

    return {
        background: `color-mix(in oklab, var(--primary) ${Math.round(6 + t * 36)}%, var(--card))`,
    };
}

function applySpread(): void {
    const s = Number(spread.value);
    if (Number.isNaN(s)) {
        return;
    }
    for (const cell of Object.values(cells)) {
        if (cell.guideline !== '') {
            const g = Number(cell.guideline);
            cell.min = String(Math.max(0, +(g - s).toFixed(3)));
            cell.max = String(Math.min(100, +(g + s).toFixed(3)));
        }
    }
}

function saveGrid(): void {
    const list = Object.entries(cells)
        .filter(([, c]) => c.guideline !== '')
        .map(([key, c]) => {
            const [ratingId, position] = key.split('|');

            return {
                rating_id: Number(ratingId),
                position,
                guideline: c.guideline,
                min: c.min === '' ? null : c.min,
                max: c.max === '' ? null : c.max,
            };
        });
    router.put(
        gridRoute.url(props.cycle.id),
        { cells: list },
        { ...withBusy, onSuccess: () => (gridEditing.value = false) },
    );
}

const gridErrors = computed(() =>
    Object.entries(errors.value).filter(([k]) => k.startsWith('cells')),
);

// ---- Participants -----------------------------------------------------------
const pFilter = reactive({
    show: props.filters?.show ?? 'eligible',
    search: props.filters?.search ?? '',
});
let timer: ReturnType<typeof setTimeout> | undefined;
watch(pFilter, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        router.get(
            show.url(props.cycle.id, {
                query: { tab: 'participants', ...pFilter },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
});

const positionLabel: Record<string, string> = {
    below: 'Below',
    q1: 'Q1',
    q2: 'Q2',
    q3: 'Q3',
    q4: 'Q4',
    above: 'Above',
};

// ---- Budget -----------------------------------------------------------------
const pools: { key: PoolKey; label: string }[] = [
    { key: 'merit', label: 'Merit budget' },
    { key: 'promotion', label: 'Promotion budget' },
];
const editingBudget = ref<string | null>(null);
const budgetDraft = ref('');
const budgetKey = (row: BudgetRow, pool: PoolKey) =>
    `${row.manager_id ?? 'none'}|${pool}`;

function editBudget(row: BudgetRow, pool: PoolKey): void {
    editingBudget.value = budgetKey(row, pool);
    budgetDraft.value = row[pool].budget;
}

function saveBudget(
    row: BudgetRow,
    pool: PoolKey,
    amount: string | null,
): void {
    router.put(
        budgetRoute.url(props.cycle.id),
        { manager_id: row.manager_id, pool, amount },
        { ...withBusy, onSuccess: () => (editingBudget.value = null) },
    );
}

function usage(pool: Pool): number | null {
    const b = Number(pool.budget);

    return b > 0 ? Math.round((Number(pool.spent) / b) * 100) : null;
}

const actionLabel: Record<string, string> = {
    created: 'Created the cycle',
    settings: 'Changed settings',
    grid: 'Saved the merit grid',
    launched: 'Launched the cycle',
    refreshed: 'Refreshed participants',
    budget: 'Changed a budget',
};
</script>

<template>
    <Head :title="cycle.name" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <Heading
                    :title="cycle.name"
                    :description="`Increases effective from ${formatDate(cycle.effective_date)} · budgets in ${cycle.currency}`"
                />
                <Badge
                    :variant="cycle.status === 'open' ? 'default' : 'outline'"
                    class="mt-1"
                    >{{ statusLabel[cycle.status] }}</Badge
                >
            </div>
            <div class="flex gap-2">
                <template v-if="cycle.status === 'draft'">
                    <Button
                        variant="outline"
                        :disabled="busy"
                        @click="doDelete"
                    >
                        <Trash2 class="size-4" /> Delete draft
                    </Button>
                    <Button
                        :disabled="busy || summary.eligible === 0"
                        @click="doLaunch"
                    >
                        <Spinner v-if="busy" /><Rocket v-else class="size-4" />
                        Launch
                    </Button>
                </template>
                <Button
                    v-if="cycle.status === 'open'"
                    variant="outline"
                    :disabled="busy"
                    @click="doRefresh"
                >
                    <Spinner v-if="busy" /><RefreshCw v-else class="size-4" />
                    Refresh participants
                </Button>
                <Button
                    v-if="cycle.status !== 'draft'"
                    variant="outline"
                    as-child
                >
                    <Link
                        :href="
                            worksheetShow.url(cycle.id, {
                                query: { view: 'all' },
                            })
                        "
                        >Open worksheet</Link
                    >
                </Button>
                <Button
                    v-if="cycle.status === 'open'"
                    :disabled="busy"
                    @click="doClose"
                >
                    Close cycle
                </Button>
            </div>
        </div>
        <InputError :message="errors.launch" />
        <ul
            v-if="closeErrors.length"
            class="list-disc rounded-lg border border-destructive/40 p-3 pl-8 text-sm text-destructive"
        >
            <li v-for="(m, i) in closeErrors" :key="i">{{ m }}</li>
        </ul>

        <div
            class="flex flex-wrap items-baseline gap-x-6 gap-y-2 rounded-lg border p-4 text-sm"
        >
            <div>
                <span class="text-2xl font-semibold tabular-nums">{{
                    summary.eligible
                }}</span>
                <span class="ml-1 text-muted-foreground"
                    >eligible{{ summary.preview ? ' (preview)' : '' }}</span
                >
            </div>
            <div v-if="summary.ineligible" class="text-muted-foreground">
                {{ summary.ineligible }} not eligible:
                <span
                    v-for="(count, reason, i) in summary.reasons"
                    :key="reason"
                    >{{ i ? ' · ' : '' }}{{ reason }} {{ count }}</span
                >
            </div>
        </div>

        <nav class="flex gap-1 overflow-x-auto border-b">
            <Link
                v-for="t in tabs"
                :key="t.key"
                :href="tabHref(t.key)"
                preserve-scroll
                class="-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap"
                :class="
                    tab === t.key
                        ? 'border-primary font-medium'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                >{{ t.label }}</Link
            >
        </nav>

        <!-- Settings -->
        <form
            v-if="tab === 'settings' && options"
            class="flex max-w-5xl flex-col gap-6"
            @submit.prevent="saveSettings"
        >
            <fieldset :disabled="closed" class="grid gap-4 md:grid-cols-2">
                <div class="grid gap-1">
                    <Label>Name</Label>
                    <Input v-model="settings.name" required />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-1">
                    <Label>Increases effective from</Label>
                    <Input
                        v-model="settings.effective_date"
                        type="date"
                        required
                    />
                    <InputError :message="errors.effective_date" />
                </div>
                <div class="grid gap-1">
                    <Label>Performance ratings from period</Label>
                    <NativeSelect v-model="settings.rating_period">
                        <option value="">Each employee's latest rating</option>
                        <option
                            v-for="p in options.ratingPeriods"
                            :key="p"
                            :value="p"
                        >
                            {{ p }}
                        </option>
                    </NativeSelect>
                </div>
                <div class="grid gap-1">
                    <Label>Hired on or before (cut-off)</Label>
                    <Input v-model="settings.eligibility_cutoff" type="date" />
                    <p class="text-xs text-muted-foreground">
                        Leave empty to include everyone.
                    </p>
                </div>
            </fieldset>

            <fieldset :disabled="closed" class="rounded-lg border p-4">
                <legend class="px-1 text-sm font-medium">Budget</legend>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-1">
                        <Label>Merit budget (% of eligible base salary)</Label>
                        <Input
                            v-model="settings.merit_budget_percent"
                            inputmode="decimal"
                            required
                        />
                        <InputError :message="errors.merit_budget_percent" />
                    </div>
                    <div class="grid gap-1">
                        <Label>Promotion & adjustment budget (%)</Label>
                        <Input
                            v-model="settings.promotion_budget_percent"
                            inputmode="decimal"
                            required
                        />
                        <InputError
                            :message="errors.promotion_budget_percent"
                        />
                    </div>
                </div>
            </fieldset>

            <fieldset
                :disabled="closed"
                class="flex flex-col gap-3 rounded-lg border p-4 text-sm"
            >
                <legend class="px-1 text-sm font-medium">Rules</legend>
                <label class="flex items-start gap-2">
                    <input
                        v-model="settings.proration"
                        type="checkbox"
                        class="mt-1"
                    />
                    <span>
                        Prorate for people who joined during the review period
                        <span class="block text-muted-foreground"
                            >Their guideline is scaled by the share of the
                            period they worked.</span
                        >
                    </span>
                </label>
                <div v-if="settings.proration" class="ml-6 grid max-w-xs gap-1">
                    <Label>Review period starts</Label>
                    <Input v-model="settings.proration_start" type="date" />
                    <InputError :message="errors.proration_start" />
                </div>
                <label class="flex items-start gap-2">
                    <input
                        v-model="settings.lump_sum_above_max"
                        type="checkbox"
                        class="mt-1"
                    />
                    <span>
                        Pay the part above band maximum as a one-time lump sum
                        <span class="block text-muted-foreground"
                            >Base salary stops at the maximum; the rest of the
                            merit increase is paid once.</span
                        >
                    </span>
                </label>
                <label class="flex items-start gap-2">
                    <input
                        v-model="settings.finance_approval"
                        type="checkbox"
                        class="mt-1"
                    />
                    <span>Finance approves before HR's final approval</span>
                </label>
            </fieldset>

            <fieldset :disabled="closed" class="rounded-lg border p-4">
                <legend class="px-1 text-sm font-medium">
                    Who is included
                </legend>
                <p class="mb-3 text-sm text-muted-foreground">
                    Nothing ticked in a list means everyone. Terminated
                    employees are never included.
                </p>
                <div class="grid gap-4 md:grid-cols-4">
                    <div v-for="g in filterGroups" :key="g.key">
                        <p class="mb-1 text-sm font-medium">{{ g.title }}</p>
                        <div
                            class="max-h-48 overflow-y-auto rounded border p-2 text-sm"
                        >
                            <p
                                v-if="!g.items.length"
                                class="text-muted-foreground"
                            >
                                None
                            </p>
                            <label
                                v-for="item in g.items"
                                :key="item.value"
                                class="flex items-center gap-2 py-0.5"
                            >
                                <input
                                    type="checkbox"
                                    :checked="
                                        picked[g.key].includes(item.value)
                                    "
                                    @change="toggle(g.key, item.value)"
                                />
                                {{ item.label }}
                            </label>
                        </div>
                    </div>
                </div>
            </fieldset>

            <div v-if="!closed">
                <Button :disabled="busy">
                    <Spinner v-if="busy" /> Save settings
                </Button>
            </div>
        </form>

        <!-- Merit grid -->
        <div v-if="tab === 'grid'" class="flex flex-col gap-4">
            <div
                v-if="!ratings.length"
                class="rounded-lg border border-dashed p-6 text-center text-sm"
            >
                Add your
                <Link :href="ratingsIndex()" class="font-medium underline"
                    >rating scale</Link
                >
                first.
            </div>
            <template v-else>
                <section
                    class="grid gap-4 rounded-2xl border border-border/70 bg-card p-5 shadow-card md:grid-cols-[1fr_auto]"
                    aria-label="How to read the merit grid"
                >
                    <div>
                        <h2 class="font-semibold">How to read this grid</h2>
                        <ol class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
                            <li class="flex gap-2.5">
                                <span
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-navy text-xs font-bold text-gold"
                                    >1</span
                                >
                                <span
                                    ><strong>Rows</strong> are the performance
                                    rating, best at the top.</span
                                >
                            </li>
                            <li class="flex gap-2.5">
                                <span
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-navy text-xs font-bold text-gold"
                                    >2</span
                                >
                                <span
                                    ><strong>Columns</strong> show where the
                                    salary sits in its pay range: low (left) to
                                    high (right).</span
                                >
                            </li>
                            <li class="flex gap-2.5">
                                <span
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-navy text-xs font-bold text-gold"
                                    >3</span
                                >
                                <span
                                    >Each box is the
                                    <strong>suggested raise</strong>. The small
                                    range below it is what a manager can give
                                    without writing a reason.</span
                                >
                            </li>
                        </ol>
                        <p
                            v-if="gridExample"
                            class="mt-4 rounded-lg bg-gold-soft px-3 py-2 text-sm text-gold-ink"
                        >
                            <strong>Example:</strong> {{ gridExample }}
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Usually people low in their range with a good rating
                            get the most, so they catch up; people already near
                            the top get less.
                        </p>
                    </div>
                    <div
                        class="flex items-center gap-2 self-end text-xs text-muted-foreground"
                        aria-hidden="true"
                    >
                        Smaller raise
                        <span
                            class="h-2.5 w-28 rounded-full"
                            style="
                                background: linear-gradient(
                                    90deg,
                                    color-mix(
                                        in oklab,
                                        var(--primary) 10%,
                                        var(--card)
                                    ),
                                    color-mix(
                                        in oklab,
                                        var(--primary) 42%,
                                        var(--card)
                                    )
                                );
                            "
                        ></span>
                        Bigger raise
                    </div>
                </section>
                <div
                    class="overflow-x-auto rounded-2xl border border-border/70 bg-card shadow-card"
                >
                    <table
                        class="w-full border-separate border-spacing-1.5 text-sm"
                    >
                        <thead>
                            <tr>
                                <th
                                    class="min-w-44 px-3 pb-1 text-left align-bottom text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Rating ↓ · Position in pay range →
                                </th>
                                <th
                                    v-for="p in positions"
                                    :key="p.key"
                                    class="min-w-28 rounded-lg bg-navy px-2 py-2 text-center transition"
                                    :class="
                                        hovered?.position === p.key
                                            ? 'ring-2 ring-gold'
                                            : ''
                                    "
                                >
                                    <span
                                        class="block text-sm font-semibold text-white"
                                        >{{ p.label }}</span
                                    >
                                    <span
                                        class="block text-[0.7rem] font-normal text-white/70"
                                        >{{ p.hint }}</span
                                    >
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, i) in ratings" :key="r.id">
                                <th
                                    class="rounded-lg px-3 py-2 text-left font-semibold transition"
                                    :class="
                                        hovered?.rating === r.id
                                            ? 'bg-gold-soft ring-2 ring-gold'
                                            : 'bg-muted/60'
                                    "
                                >
                                    <span class="flex items-center gap-2">
                                        <span
                                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-gold-sheen text-xs font-bold text-navy"
                                            >{{ i + 1 }}</span
                                        >
                                        {{ r.label }}
                                    </span>
                                </th>
                                <td
                                    v-for="p in positions"
                                    :key="p.key"
                                    class="rounded-lg px-1.5 py-2 text-center transition"
                                    :class="[
                                        cellShade(r.id, p.key) === 0
                                            ? 'border border-dashed border-border'
                                            : '',
                                        hovered?.rating === r.id &&
                                        hovered?.position === p.key
                                            ? 'ring-2 ring-gold'
                                            : '',
                                        !gridEditing && !closed
                                            ? 'cursor-pointer'
                                            : '',
                                    ]"
                                    :style="cellStyle(r.id, p.key)"
                                    :title="explainCell(r.id, p.key)"
                                    @mouseenter="
                                        hovered = {
                                            rating: r.id,
                                            position: p.key,
                                        }
                                    "
                                    @mouseleave="hovered = null"
                                    @click="!closed && (gridEditing = true)"
                                >
                                    <template v-if="!gridEditing">
                                        <span
                                            v-if="
                                                cells[cellKey(r.id, p.key)]
                                                    .guideline !== ''
                                            "
                                            class="block text-xl font-bold text-navy dark:text-foreground"
                                            >{{
                                                cells[cellKey(r.id, p.key)]
                                                    .guideline
                                            }}%</span
                                        >
                                        <span
                                            v-else
                                            class="block text-xl text-muted-foreground"
                                            >—</span
                                        >
                                        <span
                                            v-if="
                                                cells[cellKey(r.id, p.key)]
                                                    .guideline !== ''
                                            "
                                            class="mt-0.5 block text-xs text-navy/75 dark:text-muted-foreground"
                                            >{{
                                                cells[cellKey(r.id, p.key)]
                                                    .min ||
                                                cells[cellKey(r.id, p.key)]
                                                    .guideline
                                            }}–{{
                                                cells[cellKey(r.id, p.key)]
                                                    .max ||
                                                cells[cellKey(r.id, p.key)]
                                                    .guideline
                                            }}%</span
                                        >
                                    </template>
                                    <template v-else>
                                        <div
                                            class="relative mx-auto w-20 text-navy dark:text-foreground"
                                        >
                                            <Input
                                                v-model="
                                                    cells[cellKey(r.id, p.key)]
                                                        .guideline
                                                "
                                                inputmode="decimal"
                                                class="h-9 border-0 bg-transparent pr-5 text-center text-lg font-bold text-inherit shadow-none placeholder:text-muted-foreground/60 focus-visible:bg-card/20 dark:bg-transparent"
                                                placeholder="–"
                                                :disabled="closed"
                                                :aria-label="`${r.label} ${p.label} guideline %`"
                                            />
                                            <span
                                                class="pointer-events-none absolute top-2 right-1 text-xs font-semibold opacity-80"
                                                >%</span
                                            >
                                        </div>
                                        <div
                                            class="mt-1 flex items-center justify-center gap-1"
                                        >
                                            <Input
                                                v-model="
                                                    cells[cellKey(r.id, p.key)]
                                                        .min
                                                "
                                                inputmode="decimal"
                                                class="h-6 w-11 rounded-md border-0 bg-card/85 px-1 text-center text-xs text-foreground shadow-none"
                                                placeholder="min"
                                                :disabled="closed"
                                                :aria-label="`${r.label} ${p.label} minimum %`"
                                            />
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >to</span
                                            >
                                            <Input
                                                v-model="
                                                    cells[cellKey(r.id, p.key)]
                                                        .max
                                                "
                                                inputmode="decimal"
                                                class="h-6 w-11 rounded-md border-0 bg-card/85 px-1 text-center text-xs text-foreground shadow-none"
                                                placeholder="max"
                                                :disabled="closed"
                                                :aria-label="`${r.label} ${p.label} maximum %`"
                                            />
                                        </div>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    class="min-h-5 text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    <template v-if="hovered">{{
                        explainCell(hovered.rating, hovered.position)
                    }}</template>
                    <template v-else
                        >Point at a box to read it in plain words.</template
                    >
                </p>
                <ul
                    v-if="gridErrors.length"
                    class="list-disc pl-5 text-sm text-destructive"
                >
                    <li v-for="[k, m] in gridErrors" :key="k">{{ m }}</li>
                </ul>
                <div
                    v-if="!closed && !gridEditing"
                    class="flex flex-wrap items-center gap-2"
                >
                    <Button @click="gridEditing = true">
                        <Pencil class="size-4" /> Edit grid
                    </Button>
                    <span class="text-sm text-muted-foreground"
                        >or try ideas first in the
                        <Link
                            :href="tabHref('scenarios')"
                            class="font-medium text-primary underline-offset-4 hover:underline"
                            >Scenarios</Link
                        >
                        tab.</span
                    >
                </div>
                <div
                    v-if="!closed && gridEditing"
                    class="flex flex-wrap items-center gap-2"
                >
                    <Button :disabled="busy" @click="saveGrid">
                        <Spinner v-if="busy" /> Save grid
                    </Button>
                    <Button
                        v-if="Object.keys(grid ?? {}).length"
                        variant="outline"
                        :disabled="busy"
                        @click="cancelGrid"
                    >
                        Cancel
                    </Button>
                    <span class="ml-4 text-sm text-muted-foreground"
                        >Set min and max to guideline ±</span
                    >
                    <Input
                        v-model="spread"
                        inputmode="decimal"
                        class="h-8 w-16"
                    />
                    <Button variant="outline" size="sm" @click="applySpread">
                        Apply
                    </Button>
                </div>
            </template>
        </div>

        <!-- Participants -->
        <div v-if="tab === 'participants'" class="flex flex-col gap-4">
            <div
                v-if="!participants"
                class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Participants are added when the cycle is launched. The summary
                above is a preview.
            </div>
            <template v-else>
                <div class="grid gap-2 md:grid-cols-[2fr_1fr]">
                    <div class="relative">
                        <Search
                            class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                        />
                        <Input
                            v-model="pFilter.search"
                            placeholder="Search name or ID"
                            class="pl-8"
                        />
                    </div>
                    <NativeSelect v-model="pFilter.show">
                        <option value="eligible">Eligible</option>
                        <option value="ineligible">Not eligible</option>
                        <option value="all">Everyone</option>
                    </NativeSelect>
                </div>
                <div class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-muted/50 text-left text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 font-medium">Employee</th>
                                <th class="px-4 py-2 font-medium">Manager</th>
                                <th class="px-4 py-2 font-medium">Grade</th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Salary
                                </th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Compa-ratio
                                </th>
                                <th class="px-4 py-2 font-medium">Rating</th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Guideline
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-if="participants.data.length === 0">
                                <td
                                    colspan="7"
                                    class="px-4 py-6 text-center text-muted-foreground"
                                >
                                    Nobody matches.
                                </td>
                            </tr>
                            <tr
                                v-for="p in participants.data"
                                :key="p.id"
                                :class="p.eligible ? '' : 'opacity-60'"
                            >
                                <td class="px-4 py-2">
                                    <span class="font-medium">{{
                                        p.name
                                    }}</span>
                                    <div class="text-xs text-muted-foreground">
                                        {{ p.code }}
                                        <template v-if="p.job_title"
                                            >· {{ p.job_title }}</template
                                        >
                                    </div>
                                    <div
                                        v-if="p.reason"
                                        class="text-xs text-warning"
                                    >
                                        {{ p.reason }}
                                    </div>
                                </td>
                                <td class="px-4 py-2">
                                    {{ p.manager ?? '—' }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ p.grade ?? '—' }}
                                    <span
                                        v-if="p.country"
                                        class="text-xs text-muted-foreground"
                                        >· {{ p.country }}</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        p.salary && p.currency
                                            ? formatMoney(p.salary, p.currency)
                                            : '—'
                                    }}
                                </td>
                                <td
                                    class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                >
                                    <span :class="positionClass(p.position)">{{
                                        p.compa_ratio ?? '—'
                                    }}</span>
                                    <span
                                        v-if="p.position"
                                        class="text-xs text-muted-foreground"
                                    >
                                        · {{ positionLabel[p.position] }}</span
                                    >
                                </td>
                                <td class="px-4 py-2">
                                    <template v-if="p.rating">{{
                                        p.rating
                                    }}</template>
                                    <span
                                        v-else-if="p.rating_text"
                                        class="text-warning"
                                        title="Not on the rating scale"
                                        >“{{ p.rating_text }}”?</span
                                    >
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                >
                                    <template v-if="p.guideline">
                                        {{ p.guideline.guideline }}%
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >({{ p.guideline.min }}–{{
                                                p.guideline.max
                                            }})</span
                                        >
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                    <div
                                        v-if="Number(p.proration) < 1"
                                        class="text-xs text-muted-foreground"
                                    >
                                        prorated ×{{ Number(p.proration) }}
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :page="participants" noun="participants" />
            </template>
        </div>

        <!-- Budget -->
        <div v-if="tab === 'budget' && budget" class="flex flex-col gap-4">
            <div
                v-if="cycle.status === 'draft'"
                class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Budgets per manager are worked out when the cycle is launched.
            </div>
            <template v-else>
                <div class="grid gap-3 md:grid-cols-3">
                    <div class="rounded-lg border p-4 text-sm">
                        <p class="text-muted-foreground">
                            Eligible base salary
                        </p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ money(budget.totals.base) }}
                        </p>
                        <p class="text-muted-foreground">
                            {{ budget.totals.people }} people
                        </p>
                    </div>
                    <div class="rounded-lg border p-4 text-sm">
                        <p class="text-muted-foreground">
                            Merit budget ({{ cycle.merit_budget_percent }}%)
                        </p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ money(budget.totals.merit_budget) }}
                        </p>
                        <p class="text-muted-foreground">
                            Used {{ money(budget.totals.merit_spent) }}
                        </p>
                    </div>
                    <div class="rounded-lg border p-4 text-sm">
                        <p class="text-muted-foreground">
                            Promotion & adjustment ({{
                                cycle.promotion_budget_percent
                            }}%)
                        </p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ money(budget.totals.promotion_budget) }}
                        </p>
                        <p class="text-muted-foreground">
                            Used {{ money(budget.totals.promotion_spent) }}
                        </p>
                    </div>
                </div>
                <p v-if="budget.missingRates" class="text-sm text-warning">
                    {{ budget.missingRates }} salaries have no exchange rate to
                    {{ cycle.currency }} and are not counted. Add the rates,
                    then refresh participants.
                </p>
                <div class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-sm">
                        <thead
                            class="bg-muted/50 text-left text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 font-medium">Manager</th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Team
                                </th>
                                <th
                                    v-for="pool in pools"
                                    :key="pool.key"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    {{ pool.label }}
                                </th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Merit incl. teams below
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="row in budget.rows"
                                :key="row.manager_id ?? 'none'"
                            >
                                <td class="px-4 py-2">
                                    <span
                                        :style="{
                                            paddingLeft: `${row.depth * 1.25}rem`,
                                        }"
                                        :class="
                                            row.people
                                                ? 'font-medium'
                                                : 'text-muted-foreground'
                                        "
                                        >{{ row.name }}</span
                                    >
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ row.people || '—' }}
                                </td>
                                <td
                                    v-for="pool in pools"
                                    :key="pool.key"
                                    class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                >
                                    <template v-if="!row.people">—</template>
                                    <div
                                        v-else-if="
                                            editingBudget ===
                                            budgetKey(row, pool.key)
                                        "
                                        class="flex items-center justify-end gap-1"
                                    >
                                        <Input
                                            v-model="budgetDraft"
                                            inputmode="decimal"
                                            class="h-8 w-32 text-right"
                                            @keyup.enter="
                                                saveBudget(
                                                    row,
                                                    pool.key,
                                                    budgetDraft,
                                                )
                                            "
                                        />
                                        <Button
                                            size="sm"
                                            :disabled="busy"
                                            @click="
                                                saveBudget(
                                                    row,
                                                    pool.key,
                                                    budgetDraft,
                                                )
                                            "
                                            >Save</Button
                                        >
                                    </div>
                                    <template v-else>
                                        {{ money(row[pool.key].budget) }}
                                        <Button
                                            v-if="!closed"
                                            variant="ghost"
                                            size="icon"
                                            class="size-7"
                                            title="Change"
                                            @click="editBudget(row, pool.key)"
                                        >
                                            <Pencil class="size-3" />
                                        </Button>
                                        <Button
                                            v-if="
                                                row[pool.key].overridden &&
                                                !closed
                                            "
                                            variant="ghost"
                                            size="icon"
                                            class="size-7"
                                            :title="`Back to ${money(row[pool.key].computed)}`"
                                            @click="
                                                saveBudget(row, pool.key, null)
                                            "
                                        >
                                            <Undo2 class="size-3" />
                                        </Button>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            used
                                            {{ money(row[pool.key].spent) }}
                                            <span
                                                v-if="
                                                    usage(row[pool.key]) !==
                                                    null
                                                "
                                                :class="
                                                    (usage(row[pool.key]) ??
                                                        0) > 100
                                                        ? 'font-medium text-destructive'
                                                        : ''
                                                "
                                                >({{
                                                    usage(row[pool.key])
                                                }}%)</span
                                            >
                                            <template
                                                v-if="row[pool.key].overridden"
                                            >
                                                · set by HR</template
                                            >
                                        </div>
                                    </template>
                                </td>
                                <td
                                    class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                >
                                    <template
                                        v-if="row.rollup.people !== row.people"
                                    >
                                        {{ money(row.rollup.merit_budget) }}
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ row.rollup.people }} people ·
                                            used
                                            {{ money(row.rollup.merit_spent) }}
                                        </div>
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <InputError :message="errors.amount" />
            </template>
        </div>

        <!-- History -->
        <ScenarioSimulator
            v-if="tab === 'scenarios' && simulation"
            :cycle="cycle"
            :ratings="ratings"
            :simulation="simulation"
        />

        <div v-if="tab === 'history' && events" class="rounded-lg border">
            <p
                v-if="!events.length"
                class="p-6 text-center text-sm text-muted-foreground"
            >
                Nothing yet.
            </p>
            <ul class="divide-y text-sm">
                <li
                    v-for="e in events"
                    :key="e.id"
                    class="flex justify-between gap-4 px-4 py-2"
                >
                    <span>
                        {{ actionLabel[e.action] ?? e.action }}
                        <span
                            v-if="
                                e.action === 'launched' ||
                                e.action === 'refreshed'
                            "
                            class="text-muted-foreground"
                            >— {{ e.details.eligible }} eligible,
                            {{ e.details.added }} added,
                            {{ e.details.removed }} removed</span
                        >
                    </span>
                    <span class="whitespace-nowrap text-muted-foreground"
                        >{{ e.user ?? 'System' }} ·
                        {{ formatDateTime(e.at) }}</span
                    >
                </li>
            </ul>
        </div>
    </div>
</template>
