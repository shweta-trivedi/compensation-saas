<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronDown,
    Grid3x3,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, formatNumber } from '@/lib/format';
import {
    apply as applyRoute,
    destroy as destroyRoute,
    store as storeRoute,
    update as updateRoute,
} from '@/routes/cycles/scenarios';

type Settings = {
    merit_mode: 'flat' | 'by_rating' | 'grid';
    merit_percent?: string;
    by_rating?: Record<string, string>;
    grid_factor?: string;
    promotion_mode: 'none' | 'planned' | 'model';
    promotion_rate?: string;
    promotion_increase?: string;
};
type Result = {
    people: number;
    missing_rates: number;
    payroll: string;
    merit: string;
    lump_sum: string;
    promotion: string;
    total: string;
    total_percent: string | null;
    payroll_after: string;
    budget: {
        merit: string;
        promotion: string;
        total: string;
        difference: string;
    };
    promoted: number;
    above_max: number;
    compa_before: string | null;
    compa_after: string | null;
    departments: {
        name: string;
        people: number;
        payroll: string;
        cost: string;
        percent: string | null;
    }[];
};
type Scenario = {
    id: number;
    name: string;
    settings: Settings;
    result: Result;
};

const props = defineProps<{
    cycle: { id: number; currency: string; status: string };
    ratings: { id: number; label: string }[];
    simulation: {
        current: Result;
        scenarios: Scenario[];
        max: number;
        gridSpread: string;
    };
}>();

const errors = computed(() => usePage().props.errors as Record<string, string>);
const closed = computed(() => props.cycle.status === 'closed');
const money = (v: string | number) => formatMoney(v, props.cycle.currency);
const full = computed(
    () => props.simulation.scenarios.length >= props.simulation.max,
);

// ---- What a scenario means, in words ----------------------------------------
const ratingName = (id: string) =>
    props.ratings.find((r) => String(r.id) === id)?.label ?? 'Rating';

function describe(s: Settings): string {
    const merit =
        s.merit_mode === 'flat'
            ? `${formatNumber(s.merit_percent)}% for everyone`
            : s.merit_mode === 'grid'
              ? `Merit grid × ${formatNumber(s.grid_factor)}`
              : Object.entries(s.by_rating ?? {})
                    .map(([id, p]) => `${ratingName(id)} ${formatNumber(p)}%`)
                    .join(', ');
    const promotion =
        s.promotion_mode === 'model'
            ? `${formatNumber(s.promotion_rate)}% promoted at +${formatNumber(s.promotion_increase)}%`
            : s.promotion_mode === 'planned'
              ? "managers' planned promotions"
              : 'no promotions';

    return `${merit} · ${promotion}`;
}

// ---- Add / edit -------------------------------------------------------------
type Form = {
    name: string;
    merit_mode: Settings['merit_mode'];
    merit_percent: string;
    by_rating: Record<string, string>;
    grid_factor: string;
    promotion_mode: Settings['promotion_mode'];
    promotion_rate: string;
    promotion_increase: string;
};

const editing = ref<number | 'new' | null>(null);
const busy = ref(false);
const form = reactive<Form>(blank());

function blank(): Form {
    return {
        name: '',
        merit_mode: 'flat',
        merit_percent: '',
        by_rating: Object.fromEntries(
            props.ratings.map((r) => [String(r.id), '']),
        ),
        grid_factor: '1',
        promotion_mode: 'none',
        promotion_rate: '5',
        promotion_increase: '10',
    };
}

function openNew(): void {
    Object.assign(form, blank(), { name: 'Custom scenario' });
    editing.value = 'new';
}

function openEdit(s: Scenario): void {
    Object.assign(form, blank(), {
        name: s.name,
        merit_mode: s.settings.merit_mode,
        merit_percent: s.settings.merit_percent ?? '',
        grid_factor: s.settings.grid_factor ?? '1',
        promotion_mode: s.settings.promotion_mode,
        promotion_rate: s.settings.promotion_rate ?? '5',
        promotion_increase: s.settings.promotion_increase ?? '10',
    });
    form.by_rating = {
        ...blank().by_rating,
        ...s.settings.by_rating,
    };
    editing.value = s.id;
}

const options = {
    preserveScroll: true,
    onStart: () => (busy.value = true),
    onFinish: () => (busy.value = false),
    onSuccess: () => (editing.value = null),
};

function save(): void {
    const data = { ...form };
    if (editing.value === 'new') {
        router.post(storeRoute.url(props.cycle.id), data, options);
    } else if (editing.value !== null) {
        router.put(
            updateRoute.url({ cycle: props.cycle.id, scenario: editing.value }),
            data,
            options,
        );
    }
}

function quickAdd(percent: number): void {
    router.post(
        storeRoute.url(props.cycle.id),
        {
            name: `${percent}% for everyone`,
            merit_mode: 'flat',
            merit_percent: String(percent),
            promotion_mode: 'none',
        },
        options,
    );
}

function remove(s: Scenario): void {
    if (confirm(`Delete “${s.name}”?`)) {
        router.delete(
            destroyRoute.url({ cycle: props.cycle.id, scenario: s.id }),
            { preserveScroll: true },
        );
    }
}

function useAsGrid(s: Scenario): void {
    if (
        confirm(
            `Replace the merit grid with “${s.name}”? Each guideline gets a range of ± ${props.simulation.gridSpread} points.`,
        )
    ) {
        router.post(
            applyRoute.url({ cycle: props.cycle.id, scenario: s.id }),
            {},
            { preserveScroll: true },
        );
    }
}

// ---- Comparison chart -------------------------------------------------------
const columns = computed(() => [
    {
        key: 'current',
        name: 'Current plan',
        note: 'What managers have entered so far',
        result: props.simulation.current,
        scenario: null as Scenario | null,
    },
    ...props.simulation.scenarios.map((s) => ({
        key: `s${s.id}`,
        name: s.name,
        note: describe(s.settings),
        result: s.result,
        scenario: s as Scenario | null,
    })),
]);

const budgetTotal = computed(() =>
    Number(props.simulation.current.budget.total),
);
const chartMax = computed(() =>
    Math.max(
        budgetTotal.value,
        ...columns.value.map((c) => Number(c.result.total)),
        1,
    ),
);
const widthOf = (v: string | number) =>
    `${Math.max(0, (Number(v) / chartMax.value) * 100)}%`;
const isOver = (r: Result) => Number(r.budget.difference) < 0;
const open = reactive<Record<string, boolean>>({});
</script>

<template>
    <div class="flex flex-col gap-5">
        <!-- Intro and quick add -->
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="max-w-2xl text-sm text-muted-foreground">
                Try different pay rounds before you decide. Each scenario uses
                the {{ simulation.current.people }} eligible people of this
                cycle with the same rules as the worksheet (proration, lump sum
                above range max, exchange rates). Nothing changes for employees
                until you choose to.
            </p>
            <div v-if="!closed" class="flex flex-wrap items-center gap-2">
                <span class="text-sm text-muted-foreground">Quick add:</span>
                <Button
                    v-for="p in [5, 7, 10]"
                    :key="p"
                    variant="outline"
                    size="sm"
                    :disabled="busy || full"
                    @click="quickAdd(p)"
                >
                    {{ p }}%
                </Button>
                <Button size="sm" :disabled="busy || full" @click="openNew">
                    <Plus class="size-4" /> New scenario
                </Button>
            </div>
        </div>
        <InputError :message="errors.scenario" />
        <p
            v-if="simulation.current.missing_rates"
            class="flex items-center gap-2 rounded-lg bg-warning-soft p-3 text-sm text-warning"
        >
            <AlertTriangle class="size-4 shrink-0" />
            {{ simulation.current.missing_rates }} people are left out of the
            totals because their currency has no exchange rate.
        </p>

        <!-- Add / edit form -->
        <form
            v-if="editing !== null"
            class="rounded-2xl border border-gold/50 bg-card p-5 shadow-card"
            @submit.prevent="save"
        >
            <div class="grid gap-5 lg:grid-cols-[1fr_1.4fr_1.4fr]">
                <div class="grid content-start gap-1.5">
                    <Label for="scenario-name">Name</Label>
                    <Input id="scenario-name" v-model="form.name" required />
                    <InputError :message="errors.name" />
                </div>

                <fieldset class="grid content-start gap-2">
                    <legend class="mb-1 text-sm font-medium">
                        Merit raise
                    </legend>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.merit_mode"
                            type="radio"
                            value="flat"
                        />
                        Same % for everyone
                        <Input
                            v-if="form.merit_mode === 'flat'"
                            v-model="form.merit_percent"
                            inputmode="decimal"
                            class="h-8 w-20 text-right"
                            aria-label="Merit %"
                        />
                        <span v-if="form.merit_mode === 'flat'">%</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.merit_mode"
                            type="radio"
                            value="by_rating"
                        />
                        A % for each rating
                    </label>
                    <div
                        v-if="form.merit_mode === 'by_rating'"
                        class="ml-6 grid gap-1.5"
                    >
                        <label
                            v-for="r in ratings"
                            :key="r.id"
                            class="flex items-center justify-between gap-2 text-sm"
                        >
                            {{ r.label }}
                            <span class="flex items-center gap-1">
                                <Input
                                    v-model="form.by_rating[String(r.id)]"
                                    inputmode="decimal"
                                    class="h-8 w-20 text-right"
                                    :aria-label="`${r.label} %`"
                                />
                                %
                            </span>
                        </label>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.merit_mode"
                            type="radio"
                            value="grid"
                        />
                        The merit grid ×
                        <Input
                            v-if="form.merit_mode === 'grid'"
                            v-model="form.grid_factor"
                            inputmode="decimal"
                            class="h-8 w-20 text-right"
                            aria-label="Grid factor"
                        />
                    </label>
                    <p
                        v-if="form.merit_mode === 'grid'"
                        class="ml-6 text-xs text-muted-foreground"
                    >
                        1 = the grid as it is, 1.2 = 20% more generous.
                    </p>
                    <InputError
                        :message="
                            errors.merit_percent ??
                            errors.by_rating ??
                            errors.grid_factor
                        "
                    />
                </fieldset>

                <fieldset class="grid content-start gap-2">
                    <legend class="mb-1 text-sm font-medium">Promotions</legend>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.promotion_mode"
                            type="radio"
                            value="none"
                        />
                        None
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.promotion_mode"
                            type="radio"
                            value="planned"
                        />
                        What managers have entered
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.promotion_mode"
                            type="radio"
                            value="model"
                        />
                        Promote a share of people
                    </label>
                    <div
                        v-if="form.promotion_mode === 'model'"
                        class="ml-6 grid gap-1.5 text-sm"
                    >
                        <label class="flex items-center gap-2">
                            <Input
                                v-model="form.promotion_rate"
                                inputmode="decimal"
                                class="h-8 w-20 text-right"
                                aria-label="Share promoted %"
                            />
                            % of people promoted
                        </label>
                        <label class="flex items-center gap-2">
                            <Input
                                v-model="form.promotion_increase"
                                inputmode="decimal"
                                class="h-8 w-20 text-right"
                                aria-label="Promotion raise %"
                            />
                            % raise for each promotion
                        </label>
                        <p class="text-xs text-muted-foreground">
                            Picks the best-rated people first and, among them,
                            those lowest in their pay range.
                        </p>
                    </div>
                    <InputError
                        :message="
                            errors.promotion_rate ?? errors.promotion_increase
                        "
                    />
                </fieldset>
            </div>
            <div class="mt-5 flex gap-2">
                <Button type="submit" :disabled="busy">
                    <Spinner v-if="busy" />
                    {{ editing === 'new' ? 'Add scenario' : 'Save' }}
                </Button>
                <Button type="button" variant="outline" @click="editing = null">
                    Cancel
                </Button>
            </div>
        </form>

        <!-- Comparison -->
        <section
            class="rounded-2xl border border-border/70 bg-card p-5 shadow-card"
            aria-labelledby="compare-title"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="compare-title" class="font-semibold">
                    Total cost compared with the budget
                </h2>
                <span class="text-sm text-muted-foreground"
                    >Budget {{ money(simulation.current.budget.total) }} ·
                    payroll {{ money(simulation.current.payroll) }}</span
                >
            </div>
            <ul class="mt-4 grid gap-3">
                <li
                    v-for="c in columns"
                    :key="c.key"
                    class="grid grid-cols-[minmax(8rem,12rem)_1fr_auto] items-center gap-3 text-sm"
                    :title="`${c.name}: ${money(c.result.total)} (${c.result.total_percent ?? '—'}% of payroll)`"
                >
                    <span class="truncate font-medium">{{ c.name }}</span>
                    <span class="relative h-6 rounded-md bg-muted">
                        <span
                            class="absolute inset-y-0 left-0 rounded-r-[4px] bg-brand"
                            :style="{ width: widthOf(c.result.total) }"
                        ></span>
                        <span
                            class="absolute -inset-y-1 w-0.5 bg-navy dark:bg-foreground"
                            :style="{ left: widthOf(budgetTotal) }"
                            aria-hidden="true"
                        ></span>
                    </span>
                    <span class="w-40 text-right tabular-nums">
                        <span class="font-semibold">{{
                            money(c.result.total)
                        }}</span>
                        <span
                            class="ml-1 inline-flex items-center gap-0.5 text-xs"
                            :class="
                                isOver(c.result)
                                    ? 'text-warning'
                                    : 'text-success'
                            "
                        >
                            <AlertTriangle
                                v-if="isOver(c.result)"
                                class="size-3"
                            />
                            <CheckCircle2 v-else class="size-3" />
                            {{ isOver(c.result) ? 'over' : 'within' }}
                        </span>
                    </span>
                </li>
            </ul>
            <p
                class="mt-3 flex items-center gap-2 text-xs text-muted-foreground"
            >
                <span
                    class="inline-block h-3 w-0.5 bg-navy dark:bg-foreground"
                ></span>
                The dark line is the budget.
            </p>
        </section>

        <!-- Scenario cards -->
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="c in columns"
                :key="c.key"
                class="flex flex-col rounded-2xl border bg-card p-5 shadow-card"
                :class="
                    c.scenario
                        ? 'border-border/70'
                        : 'border-dashed border-primary/40'
                "
            >
                <header class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="truncate font-semibold">{{ c.name }}</h3>
                        <p class="text-xs text-muted-foreground">
                            {{ c.note }}
                        </p>
                    </div>
                    <div
                        v-if="c.scenario && !closed"
                        class="flex shrink-0 gap-0.5"
                    >
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Edit"
                            @click="openEdit(c.scenario)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Delete"
                            @click="remove(c.scenario)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </header>

                <p
                    class="mt-4 text-3xl font-bold text-navy dark:text-foreground"
                >
                    {{ money(c.result.total) }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ c.result.total_percent ?? '—' }}% of payroll this year
                </p>
                <p
                    class="mt-2 inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="
                        isOver(c.result)
                            ? 'bg-warning-soft text-warning'
                            : 'bg-success-soft text-success'
                    "
                >
                    <AlertTriangle v-if="isOver(c.result)" class="size-3.5" />
                    <CheckCircle2 v-else class="size-3.5" />
                    {{
                        isOver(c.result)
                            ? `${money(-Number(c.result.budget.difference))} over budget`
                            : `${money(c.result.budget.difference)} under budget`
                    }}
                </p>

                <dl class="mt-4 grid gap-1.5 text-sm">
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">Merit raises</dt>
                        <dd class="tabular-nums">
                            {{ money(c.result.merit) }}
                        </dd>
                    </div>
                    <div
                        v-if="Number(c.result.lump_sum)"
                        class="flex justify-between gap-2"
                    >
                        <dt class="pl-3 text-muted-foreground">
                            of which one-off lump sums
                        </dt>
                        <dd class="tabular-nums">
                            {{ money(c.result.lump_sum) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Promotions &amp; adjustments
                        </dt>
                        <dd class="tabular-nums">
                            {{ money(c.result.promotion) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2 border-t pt-1.5">
                        <dt class="text-muted-foreground">
                            Yearly payroll after
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ money(c.result.payroll_after) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">People promoted</dt>
                        <dd class="tabular-nums">{{ c.result.promoted }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Above their range max
                        </dt>
                        <dd
                            class="tabular-nums"
                            :class="
                                c.result.above_max
                                    ? 'font-semibold text-warning'
                                    : ''
                            "
                        >
                            {{ c.result.above_max }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Average compa-ratio
                        </dt>
                        <dd class="tabular-nums">
                            {{ c.result.compa_before ?? '—' }} →
                            <span class="font-semibold">{{
                                c.result.compa_after ?? '—'
                            }}</span>
                        </dd>
                    </div>
                </dl>

                <button
                    v-if="c.result.departments.length"
                    type="button"
                    class="mt-4 flex items-center gap-1 text-left text-sm font-medium text-primary"
                    :aria-expanded="!!open[c.key]"
                    @click="open[c.key] = !open[c.key]"
                >
                    <ChevronDown
                        class="size-4 transition"
                        :class="open[c.key] ? 'rotate-180' : ''"
                    />
                    By department
                </button>
                <table v-if="open[c.key]" class="mt-2 w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="py-1 font-medium">Department</th>
                            <th class="py-1 text-right font-medium">Cost</th>
                            <th class="py-1 text-right font-medium">
                                % of pay
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="d in c.result.departments" :key="d.name">
                            <td class="py-1">
                                {{ d.name }}
                                <span class="text-xs text-muted-foreground"
                                    >({{ d.people }})</span
                                >
                            </td>
                            <td class="py-1 text-right tabular-nums">
                                {{ money(d.cost) }}
                            </td>
                            <td class="py-1 text-right tabular-nums">
                                {{ d.percent ?? '—' }}%
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="c.scenario && !closed" class="mt-auto pt-4">
                    <Button
                        variant="outline"
                        size="sm"
                        class="w-full"
                        @click="useAsGrid(c.scenario)"
                    >
                        <Grid3x3 class="size-4" /> Use as merit grid
                    </Button>
                </div>
            </article>
        </div>

        <p
            v-if="!simulation.scenarios.length"
            class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            No scenarios yet. Start with
            <strong>Quick add 5%, 7% or 10%</strong> to compare them side by
            side.
        </p>
    </div>
</template>
