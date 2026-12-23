<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import {
    AlertTriangle,
    Check,
    Download,
    History,
    Search,
    Send,
    TrendingUp,
    Undo2,
    Upload,
    X,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import CareerLadder from '@/components/compensation/CareerLadder.vue';
import PromotionPreview from '@/components/compensation/PromotionPreview.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { positionClass } from '@/lib/bands';
import type { Ladder } from '@/lib/ladder';
import {
    approve,
    exportMethod,
    index,
    save,
    sendBack,
    show,
    submit,
    upload,
} from '@/routes/worksheet';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    code: string;
    job_title: string | null;
    manager: string | null;
    grade_id: number | null;
    grade: string | null;
    country: string | null;
    currency: string | null;
    salary: string | null;
    compa_ratio: string | null;
    position: string | null;
    band_max: string | null;
    rating: string | null;
    guideline: { guideline: string; min: string; max: string } | null;
    proration: string;
    merit_percent: string | null;
    merit_amount: string | null;
    lump_sum_amount: string | null;
    promotion_amount: string | null;
    new_grade_id: number | null;
    adjustment_amount: string | null;
    new_salary: string | null;
    increase_percent: string | null;
    flags: string[];
    needs_comment: boolean;
    comment: string | null;
    status: 'not_started' | 'draft' | 'submitted' | 'approved';
    waiting_for: string | null;
    can: {
        edit: boolean;
        submit: boolean;
        approve: boolean;
        send_back: boolean;
    };
};
type Pool = {
    computed: string;
    budget: string;
    overridden: boolean;
    spent: string;
};
type View = 'team' | 'approvals' | 'all';

const props = defineProps<{
    cycle: {
        id: number;
        name: string;
        status: string;
        effective_date: string;
        currency: string;
        lump_sum_above_max: boolean;
    };
    view: View;
    views: View[];
    filters: { status: string; search: string };
    statusCounts: Record<string, number>;
    me: { id: number; name: string } | null;
    canManage: boolean;
    budget: {
        merit?: Pool;
        promotion?: Pool;
        people?: number;
        rollup?: {
            people: number;
            merit_budget: string;
            merit_spent: string;
            promotion_budget: string;
            promotion_spent: string;
        };
        totals?: Record<string, string | number>;
    } | null;
    rows: Paginated<Row>;
    grades: { id: number; code: string }[];
    flagLabels: Record<string, string>;
    history?:
        | {
              id: number;
              action: string;
              details: Record<string, unknown>;
              user: string | null;
              at: string;
          }[]
        | null;
    ladder?: (Ladder & { participant_id: number }) | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Worksheet', href: index() }] },
});

const errors = computed(() => usePage().props.errors as Record<string, string>);
const viewLabel: Record<View, string> = {
    team: 'My team',
    approvals: 'To approve',
    all: 'Everyone',
};
const statusLabel: Record<Row['status'], string> = {
    not_started: 'Not started',
    draft: 'Draft',
    submitted: 'Waiting',
    approved: 'Approved',
};
const statusClass: Record<Row['status'], string> = {
    not_started: 'bg-muted text-muted-foreground',
    draft: 'bg-gold-soft text-gold-ink',
    submitted: 'bg-secondary text-primary',
    approved: 'bg-success-soft text-success',
};
const positionLabel: Record<string, string> = {
    below: 'Below',
    q1: 'Q1',
    q2: 'Q2',
    q3: 'Q3',
    q4: 'Q4',
    above: 'Above',
};
const companyMoney = (v: string | number) =>
    formatMoney(String(v), props.cycle.currency);
const rowMoney = (v: string | null, row: Row) =>
    v !== null && row.currency ? formatMoney(v, row.currency) : '—';

// ---- Filters ----------------------------------------------------------------
const filter = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(filter, () => {
    clearTimeout(timer);
    timer = setTimeout(() => go({}), 300);
});

function go(extra: Record<string, string>): void {
    const query = Object.fromEntries(
        Object.entries({ view: props.view, ...filter, ...extra }).filter(
            ([, v]) => v !== '',
        ),
    );
    router.get(
        show.url(props.cycle.id, { query }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

// ---- Row editing ------------------------------------------------------------
type Draft = {
    merit_percent: string;
    merit_amount: string;
    promotion_amount: string;
    new_grade_id: string;
    adjustment_amount: string;
    comment: string;
};
const drafts = reactive<Record<number, Draft>>({});
function resetDrafts(): void {
    for (const key of Object.keys(drafts)) {
        delete drafts[Number(key)];
    }
    for (const r of props.rows.data) {
        drafts[r.id] = {
            merit_percent: r.merit_percent ?? '',
            merit_amount: r.merit_amount ? String(Number(r.merit_amount)) : '',
            promotion_amount: r.promotion_amount
                ? String(Number(r.promotion_amount))
                : '',
            new_grade_id: r.new_grade_id ? String(r.new_grade_id) : '',
            adjustment_amount: r.adjustment_amount
                ? String(Number(r.adjustment_amount))
                : '',
            comment: r.comment ?? '',
        };
    }
}
resetDrafts();
watch(() => props.rows, resetDrafts);

const savingRow = ref<number | null>(null);
const errorRow = ref<number | null>(null);
const reloadOnly = ['rows', 'budget', 'statusCounts', 'errors', 'flash'];

function saveRow(
    row: Row,
    payload: Record<string, string | number | null>,
): void {
    savingRow.value = row.id;
    router.put(save.url([props.cycle.id, row.id]), payload, {
        preserveScroll: true,
        preserveState: true,
        only: reloadOnly,
        onSuccess: () => (errorRow.value = null),
        onError: () => (errorRow.value = row.id),
        onFinish: () => (savingRow.value = null),
    });
}

const blank = (v: string) => (v.trim() === '' ? null : v.trim());

function onMeritPercent(row: Row): void {
    const d = drafts[row.id];
    if ((d.merit_percent || null) !== (row.merit_percent || null)) {
        saveRow(row, { merit_percent: blank(d.merit_percent) });
    }
}
function onMeritAmount(row: Row): void {
    const d = drafts[row.id];
    if (Number(d.merit_amount || 0) !== Number(row.merit_amount || 0)) {
        saveRow(row, {
            merit_percent: null,
            merit_amount: blank(d.merit_amount),
        });
    }
}
function onPromotion(row: Row): void {
    const d = drafts[row.id];
    saveRow(row, {
        promotion_amount: blank(d.promotion_amount),
        new_grade_id: d.new_grade_id ? Number(d.new_grade_id) : null,
    });
}
function onField(row: Row, field: 'adjustment_amount' | 'comment'): void {
    const d = drafts[row.id];
    const current =
        field === 'comment'
            ? (row.comment ?? '')
            : String(Number(row[field] ?? 0) || '');
    if (d[field] !== current) {
        saveRow(row, { [field]: blank(d[field]) });
    }
}
function applyGuideline(row: Row): void {
    if (row.guideline && row.can.edit) {
        drafts[row.id].merit_percent = row.guideline.guideline;
        saveRow(row, { merit_percent: row.guideline.guideline });
    }
}

// ---- Selection and actions --------------------------------------------------
const selected = ref<number[]>([]);
watch(
    () => props.rows,
    () => (selected.value = []),
);
const allSelected = computed(
    () =>
        props.rows.data.length > 0 &&
        selected.value.length === props.rows.data.length,
);
function toggleAll(): void {
    selected.value = allSelected.value ? [] : props.rows.data.map((r) => r.id);
}

const canSubmitAny = computed(() => props.rows.data.some((r) => r.can.submit));
const canApproveAny = computed(() =>
    props.rows.data.some((r) => r.can.approve),
);
const canSendBackAny = computed(() =>
    props.rows.data.some((r) => r.can.send_back),
);
const busy = ref(false);
const payload = () => ({
    view: props.view,
    ...(selected.value.length ? { ids: selected.value } : {}),
});
const scope = () =>
    selected.value.length ? `${selected.value.length} selected` : 'all';

function act(url: string, extra: Record<string, string> = {}): void {
    router.post(
        url,
        { ...payload(), ...extra },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
}
function doSubmit(): void {
    if (confirm(`Submit ${scope()} rows you can submit for approval?`)) {
        act(submit.url(props.cycle.id));
    }
}
function doApprove(): void {
    if (confirm(`Approve ${scope()} rows waiting for you?`)) {
        act(approve.url(props.cycle.id));
    }
}
function doSendBack(): void {
    const comment = prompt(`Send ${scope()} rows back to the manager. Why?`);
    if (comment) {
        act(sendBack.url(props.cycle.id), { comment });
    }
}

// ---- Upload and history -----------------------------------------------------
const showUpload = ref(false);
const fileName = ref<string | null>(null);
const uploadErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([k]) => k.startsWith('upload.'))
        .map(([, v]) => v),
);
const exportUrl = computed(() =>
    exportMethod.url(props.cycle.id, {
        query: { view: props.view, ...filter },
    }),
);

const historyFor = ref<Row | null>(null);
function openHistory(row: Row): void {
    historyFor.value = row;
    router.reload({ only: ['history'], data: { history: row.id } });
}
const actionLabel: Record<string, string> = {
    saved: 'Changed',
    submitted: 'Submitted',
    approved: 'Approved',
    sent_back: 'Sent back',
};
const fieldLabel: Record<string, string> = {
    merit_percent: 'Merit %',
    merit_amount: 'Merit',
    promotion_amount: 'Promotion',
    new_grade_id: 'New grade',
    adjustment_amount: 'Adjustment',
    comment: 'Comment',
};

// ---- Promotion panel: preview card and career ladder -------------------------
const ladderFor = ref<number | null>(null);
const ladderRow = computed(
    () => props.rows.data.find((r) => r.id === ladderFor.value) ?? null,
);
const ladderData = computed(() =>
    props.ladder && props.ladder.participant_id === ladderFor.value
        ? props.ladder
        : null,
);
function openLadder(row: Row): void {
    ladderFor.value = row.id;
    router.reload({ only: ['ladder'], data: { ladder: row.id } });
}
const ladderTarget = computed(() => {
    const r = ladderRow.value;
    if (!r) {
        return null;
    }
    const salary = r.new_salary ?? r.salary;

    return {
        gradeId: r.new_grade_id,
        salary: salary !== null ? Number(salary) : null,
    };
});
const gradeCode = (id: number | null) =>
    props.grades.find((g) => g.id === id)?.code ?? '—';

function usage(pool: Pool | undefined): number {
    if (!pool || Number(pool.budget) <= 0) {
        return 0;
    }

    return Math.round((Number(pool.spent) / Number(pool.budget)) * 100);
}
</script>

<template>
    <Head :title="`Worksheet · ${cycle.name}`" />

    <div class="flex flex-col gap-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="cycle.name"
                :description="`Increases effective from ${formatDate(cycle.effective_date)}. Changes save as you go.`"
            />
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <a :href="exportUrl"
                        ><Download class="size-4" /> Download</a
                    >
                </Button>
                <Button
                    v-if="cycle.status === 'open'"
                    variant="outline"
                    @click="showUpload = !showUpload"
                >
                    <Upload class="size-4" /> Upload
                </Button>
            </div>
        </div>

        <div v-if="showUpload" class="rounded-lg border p-4 text-sm">
            <p class="mb-2 text-muted-foreground">
                Download the worksheet, change Merit %, Merit amount, Promotion
                amount, New grade, Market adjustment or Comment, and upload it
                back. If any row has a problem, nothing is saved.
            </p>
            <Form
                v-bind="upload.form(cycle.id)"
                v-slot="{ processing }"
                :options="{ preserveScroll: true }"
                class="flex flex-wrap items-center gap-2"
                @success="
                    showUpload = false;
                    fileName = null;
                "
            >
                <Input
                    type="file"
                    name="file"
                    accept=".xlsx,.csv"
                    class="max-w-sm"
                    @change="
                        fileName =
                            ($event.target as HTMLInputElement).files?.[0]
                                ?.name ?? null
                    "
                />
                <Button :disabled="processing || !fileName">
                    <Spinner v-if="processing" /> Upload
                </Button>
            </Form>
            <InputError :message="errors.file" class="mt-2" />
            <ul
                v-if="uploadErrors.length"
                class="mt-2 max-h-48 list-disc overflow-y-auto pl-5 text-destructive"
            >
                <li v-for="(m, i) in uploadErrors" :key="i">{{ m }}</li>
            </ul>
        </div>

        <!-- Budget meter -->
        <div
            v-if="view === 'team' && budget?.merit && budget.promotion"
            class="grid gap-3 md:grid-cols-2"
        >
            <div
                v-for="pool in [
                    { label: 'Merit budget', data: budget.merit },
                    { label: 'Promotion & adjustment', data: budget.promotion },
                ]"
                :key="pool.label"
                class="rounded-2xl border border-border/70 bg-card p-5 text-sm shadow-card"
            >
                <div class="flex justify-between">
                    <span class="font-medium text-muted-foreground">{{
                        pool.label
                    }}</span>
                    <span
                        class="tabular-nums"
                        :class="
                            usage(pool.data) > 100
                                ? 'font-medium text-destructive'
                                : ''
                        "
                        >{{ companyMoney(pool.data.spent) }} of
                        {{ companyMoney(pool.data.budget) }}</span
                    >
                </div>
                <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-2 rounded-full"
                        :class="
                            usage(pool.data) > 100
                                ? 'bg-destructive'
                                : 'bg-brand'
                        "
                        :style="{
                            width: `${Math.min(100, usage(pool.data))}%`,
                        }"
                    ></div>
                </div>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ usage(pool.data) }}% used ·
                    {{
                        companyMoney(
                            Number(pool.data.budget) - Number(pool.data.spent),
                        )
                    }}
                    left
                </p>
            </div>
            <p
                v-if="budget.rollup && budget.rollup.people !== budget.people"
                class="text-sm text-muted-foreground md:col-span-2"
            >
                Including the teams below you ({{
                    budget.rollup.people
                }}
                people): merit {{ companyMoney(budget.rollup.merit_spent) }} of
                {{ companyMoney(budget.rollup.merit_budget) }}.
            </p>
        </div>
        <div
            v-if="view === 'all' && budget?.totals"
            class="rounded-lg border p-4 text-sm"
        >
            Company: merit {{ companyMoney(budget.totals.merit_spent) }} of
            {{ companyMoney(budget.totals.merit_budget) }} · promotion &
            adjustment {{ companyMoney(budget.totals.promotion_spent) }} of
            {{ companyMoney(budget.totals.promotion_budget) }}
        </div>

        <!-- Views and filters -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                class="flex gap-1 rounded-xl border border-border/70 bg-card p-1 shadow-card"
            >
                <button
                    v-for="v in views"
                    :key="v"
                    type="button"
                    class="rounded-lg px-4 py-1.5 text-sm transition"
                    :class="
                        view === v
                            ? 'bg-gold font-semibold text-navy shadow-sm'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    @click="
                        filter.status = '';
                        go({ view: v, status: '' });
                    "
                >
                    {{ viewLabel[v] }}
                </button>
            </nav>
            <div class="flex flex-wrap gap-2">
                <div class="relative">
                    <Search
                        class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                    />
                    <Input
                        v-model="filter.search"
                        placeholder="Search"
                        class="w-56 bg-card pl-8 shadow-card"
                    />
                </div>
                <NativeSelect
                    v-model="filter.status"
                    aria-label="Status"
                    class="w-48 bg-card shadow-card"
                >
                    <option value="">Any status</option>
                    <option
                        v-for="(label, key) in statusLabel"
                        :key="key"
                        :value="key"
                    >
                        {{ label }} ({{ statusCounts[key] ?? 0 }})
                    </option>
                    <option value="flagged">With a policy flag</option>
                </NativeSelect>
            </div>
        </div>

        <div
            v-if="cycle.status === 'open'"
            class="flex flex-wrap items-center gap-2"
        >
            <Button v-if="canSubmitAny" :disabled="busy" @click="doSubmit">
                <Send class="size-4" /> Submit {{ scope() }}
            </Button>
            <Button v-if="canApproveAny" :disabled="busy" @click="doApprove">
                <Check class="size-4" /> Approve {{ scope() }}
            </Button>
            <Button
                v-if="canSendBackAny"
                :disabled="busy"
                variant="outline"
                @click="doSendBack"
            >
                <Undo2 class="size-4" /> Send back {{ scope() }}
            </Button>
            <InputError :message="errors.comment" />
        </div>
        <p v-else class="rounded-lg border p-3 text-sm text-muted-foreground">
            This cycle is {{ cycle.status }}; the worksheet is read-only.
        </p>

        <div
            class="max-h-[72vh] overflow-auto rounded-2xl border border-border/70 bg-card shadow-card"
        >
            <table class="w-full text-sm">
                <thead
                    class="sticky top-0 z-10 bg-navy text-left text-[0.7rem] tracking-wider text-white/85 uppercase"
                >
                    <tr>
                        <th class="w-8 px-3 py-2">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                aria-label="Select all"
                                @change="toggleAll"
                            />
                        </th>
                        <th class="px-3 py-2 font-medium">Employee</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Current pay
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Guideline
                        </th>
                        <th class="px-3 py-2 font-medium">Merit</th>
                        <th class="px-3 py-2 font-medium">Promotion</th>
                        <th class="px-3 py-2 font-medium">Adjustment</th>
                        <th class="px-3 py-2 text-right font-medium">
                            New salary
                        </th>
                        <th class="px-3 py-2 font-medium">Comment</th>
                        <th class="px-3 py-2 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/70">
                    <tr v-if="rows.data.length === 0">
                        <td
                            colspan="10"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            Nobody here.
                            <template v-if="view === 'team' && !me"
                                >Your login is not linked to an employee
                                record.</template
                            >
                        </td>
                    </tr>
                    <template v-for="r in rows.data" :key="r.id">
                        <tr
                            :class="savingRow === r.id ? 'opacity-60' : ''"
                            class="align-top transition-colors hover:bg-gold-soft/40"
                        >
                            <td class="px-3 py-2">
                                <input
                                    v-model="selected"
                                    type="checkbox"
                                    :value="r.id"
                                    :aria-label="`Select ${r.name}`"
                                />
                            </td>
                            <td class="px-3 py-2">
                                <p
                                    class="font-semibold text-navy dark:text-foreground"
                                >
                                    {{ r.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ r.code }} · {{ r.grade ?? '—' }}
                                    {{ r.country ?? '' }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ r.rating ?? 'No rating' }}
                                    <template
                                        v-if="view !== 'team' && r.manager"
                                        >· {{ r.manager }}</template
                                    >
                                </p>
                            </td>
                            <td
                                class="px-3 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ rowMoney(r.salary, r) }}
                                <p class="text-xs">
                                    <span :class="positionClass(r.position)">{{
                                        r.compa_ratio ?? '—'
                                    }}</span>
                                    <span
                                        v-if="r.position"
                                        class="text-muted-foreground"
                                    >
                                        · {{ positionLabel[r.position] }}</span
                                    >
                                </p>
                                <p
                                    v-if="r.band_max"
                                    class="text-xs text-muted-foreground"
                                >
                                    max {{ rowMoney(r.band_max, r) }}
                                </p>
                            </td>
                            <td
                                class="px-3 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                <button
                                    v-if="r.guideline"
                                    type="button"
                                    class="rounded-md bg-secondary px-2 py-0.5 font-semibold text-primary transition hover:bg-primary hover:text-white disabled:bg-transparent disabled:text-foreground"
                                    :disabled="!r.can.edit"
                                    title="Use the guideline"
                                    @click="applyGuideline(r)"
                                >
                                    {{ r.guideline.guideline }}%
                                </button>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                                <p
                                    v-if="r.guideline"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ r.guideline.min }}–{{ r.guideline.max }}%
                                </p>
                            </td>
                            <td class="px-3 py-2">
                                <div class="relative w-28">
                                    <Input
                                        v-model="drafts[r.id].merit_percent"
                                        inputmode="decimal"
                                        class="h-8 pr-7 text-right"
                                        placeholder="0"
                                        :disabled="!r.can.edit"
                                        :aria-label="`${r.name} merit %`"
                                        @change="onMeritPercent(r)"
                                    />
                                    <span
                                        class="pointer-events-none absolute top-1.5 right-2.5 text-xs text-muted-foreground"
                                        >%</span
                                    >
                                </div>
                                <Input
                                    v-model="drafts[r.id].merit_amount"
                                    inputmode="decimal"
                                    class="mt-1 h-8 w-28 text-right"
                                    :placeholder="r.currency ?? 'Amount'"
                                    :disabled="!r.can.edit"
                                    :aria-label="`${r.name} merit amount`"
                                    @change="onMeritAmount(r)"
                                />
                                <p
                                    v-if="r.lump_sum_amount"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{ rowMoney(r.lump_sum_amount, r) }} as lump
                                    sum
                                </p>
                            </td>
                            <td class="px-3 py-2">
                                <Input
                                    v-model="drafts[r.id].promotion_amount"
                                    inputmode="decimal"
                                    class="h-8 w-28 text-right"
                                    :placeholder="r.currency ?? 'Amount'"
                                    :disabled="!r.can.edit"
                                    :aria-label="`${r.name} promotion amount`"
                                    @change="onPromotion(r)"
                                />
                                <NativeSelect
                                    v-model="drafts[r.id].new_grade_id"
                                    class="mt-1 h-8 w-32 px-2"
                                    :disabled="!r.can.edit"
                                    :aria-label="`${r.name} new grade`"
                                    @change="onPromotion(r)"
                                >
                                    <option value="">Same grade</option>
                                    <option
                                        v-for="g in grades"
                                        :key="g.id"
                                        :value="String(g.id)"
                                        :disabled="g.id === r.grade_id"
                                    >
                                        {{ g.code }}
                                    </option>
                                </NativeSelect>
                                <button
                                    type="button"
                                    class="mt-1.5 flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                    :aria-label="`Career ladder for ${r.name}`"
                                    @click="openLadder(r)"
                                >
                                    <TrendingUp class="size-3.5" />
                                    {{
                                        r.new_grade_id
                                            ? 'See promotion'
                                            : 'Career ladder'
                                    }}
                                </button>
                            </td>
                            <td class="px-3 py-2">
                                <Input
                                    v-model="drafts[r.id].adjustment_amount"
                                    inputmode="decimal"
                                    class="h-8 w-28 text-right"
                                    :placeholder="r.currency ?? 'Amount'"
                                    :disabled="!r.can.edit"
                                    :aria-label="`${r.name} market adjustment`"
                                    @change="onField(r, 'adjustment_amount')"
                                />
                            </td>
                            <td
                                class="px-3 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                <span
                                    class="font-bold text-navy dark:text-foreground"
                                    >{{
                                        rowMoney(r.new_salary ?? r.salary, r)
                                    }}</span
                                >
                                <p
                                    v-if="
                                        r.increase_percent &&
                                        Number(r.increase_percent) !== 0
                                    "
                                    class="mt-0.5 inline-block rounded-full bg-success-soft px-2 text-xs font-semibold text-success"
                                >
                                    +{{ r.increase_percent }}%
                                </p>
                                <p
                                    v-for="flag in r.flags"
                                    :key="flag"
                                    class="flex items-center justify-end gap-1 text-xs text-warning"
                                >
                                    <AlertTriangle class="size-3" />
                                    {{ flagLabels[flag] ?? flag }}
                                </p>
                            </td>
                            <td class="px-3 py-2">
                                <textarea
                                    v-model="drafts[r.id].comment"
                                    rows="2"
                                    class="w-48 rounded-lg border bg-card px-2 py-1 text-sm shadow-xs disabled:opacity-50"
                                    :class="
                                        r.needs_comment
                                            ? 'border-warning'
                                            : 'border-input'
                                    "
                                    :placeholder="
                                        r.needs_comment
                                            ? 'Required: explain why'
                                            : 'Comment'
                                    "
                                    :disabled="!r.can.edit"
                                    :aria-label="`${r.name} comment`"
                                    @change="onField(r, 'comment')"
                                ></textarea>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="statusClass[r.status]"
                                    >{{ statusLabel[r.status] }}</span
                                >
                                <p
                                    v-if="r.waiting_for"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    for {{ r.waiting_for }}
                                </p>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="mt-1 size-7"
                                    title="History"
                                    @click="openHistory(r)"
                                >
                                    <History class="size-3" />
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="errorRow === r.id">
                            <td></td>
                            <td colspan="9" class="px-3 pb-2">
                                <p
                                    v-for="(m, k) in errors"
                                    :key="k"
                                    class="text-sm text-destructive"
                                >
                                    {{ m }}
                                </p>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <Pagination :page="rows" noun="people" />

        <div v-if="historyFor" class="rounded-lg border">
            <div class="flex items-center justify-between border-b px-4 py-2">
                <p class="text-sm font-medium">
                    History · {{ historyFor.name }}
                </p>
                <Button variant="ghost" size="icon" @click="historyFor = null">
                    <X class="size-4" />
                </Button>
            </div>
            <p
                v-if="!history || !history.length"
                class="p-4 text-sm text-muted-foreground"
            >
                No changes yet.
            </p>
            <ul v-else class="divide-y text-sm">
                <li v-for="e in history" :key="e.id" class="px-4 py-2">
                    <span class="font-medium">{{
                        actionLabel[e.action] ?? e.action
                    }}</span>
                    <span class="text-muted-foreground">
                        · {{ e.user ?? 'System' }} ·
                        {{ formatDateTime(e.at) }}</span
                    >
                    <template v-if="e.action === 'saved' && e.details.changes">
                        <span
                            v-for="(change, field) in e.details
                                .changes as Record<string, [unknown, unknown]>"
                            :key="field"
                            class="block text-muted-foreground"
                            >{{ fieldLabel[field] ?? field }}:
                            {{ change[0] ?? '—' }} →
                            {{ change[1] ?? '—' }}</span
                        >
                    </template>
                    <span
                        v-if="e.action === 'sent_back'"
                        class="block text-muted-foreground"
                        >“{{ e.details.comment }}”</span
                    >
                </li>
            </ul>
        </div>

        <Sheet
            :open="ladderFor !== null"
            @update:open="(open: boolean) => !open && (ladderFor = null)"
        >
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto p-0 sm:max-w-3xl"
            >
                <div class="bg-hero px-6 py-4 pr-12 text-white">
                    <SheetTitle class="text-lg font-bold text-white">
                        {{ ladderRow?.name ?? 'Career ladder' }}
                    </SheetTitle>
                    <SheetDescription class="text-sm text-white/75">
                        <template v-if="ladderRow"
                            >{{ ladderRow.job_title ?? 'No job title' }} ·
                            {{ ladderRow.grade ?? 'No grade' }}
                            {{ ladderRow.country ?? '' }}</template
                        >
                    </SheetDescription>
                </div>

                <div v-if="ladderRow" class="flex flex-col gap-5 p-6">
                    <!-- plan the promotion right here -->
                    <div
                        class="flex flex-wrap items-end gap-3 rounded-xl border border-border/70 p-4"
                    >
                        <label class="grid gap-1 text-sm">
                            <span class="font-medium">Promotion amount</span>
                            <Input
                                v-model="drafts[ladderRow.id].promotion_amount"
                                inputmode="decimal"
                                class="h-9 w-40 text-right"
                                :placeholder="ladderRow.currency ?? 'Amount'"
                                :disabled="!ladderRow.can.edit"
                                @change="onPromotion(ladderRow)"
                            />
                        </label>
                        <label class="grid gap-1 text-sm">
                            <span class="font-medium">New grade</span>
                            <NativeSelect
                                v-model="drafts[ladderRow.id].new_grade_id"
                                class="h-9 w-40"
                                :disabled="!ladderRow.can.edit"
                                @change="onPromotion(ladderRow)"
                            >
                                <option value="">
                                    Same grade ({{
                                        gradeCode(ladderRow.grade_id)
                                    }})
                                </option>
                                <option
                                    v-for="g in grades"
                                    :key="g.id"
                                    :value="String(g.id)"
                                    :disabled="g.id === ladderRow.grade_id"
                                >
                                    {{ g.code }}
                                </option>
                            </NativeSelect>
                        </label>
                        <Spinner
                            v-if="savingRow === ladderRow.id"
                            class="mb-2"
                        />
                        <p class="basis-full text-xs text-muted-foreground">
                            New salary includes merit, promotion and adjustment.
                            <template v-if="!ladderRow.can.edit"
                                >You can't change this row.</template
                            >
                        </p>
                        <InputError
                            v-if="errorRow === ladderRow.id"
                            :message="
                                errors.new_grade_id ?? errors.promotion_amount
                            "
                            class="basis-full"
                        />
                    </div>

                    <div
                        v-if="!ladderData"
                        class="flex items-center gap-2 p-6 text-sm text-muted-foreground"
                    >
                        <Spinner /> Loading the ladder…
                    </div>
                    <template v-else>
                        <PromotionPreview
                            :ladder="ladderData"
                            :name="ladderRow.name"
                            :new-salary="ladderTarget?.salary ?? null"
                            :new-grade-id="ladderRow.new_grade_id"
                        />
                        <div>
                            <h3
                                class="mb-2 font-semibold text-navy dark:text-foreground"
                            >
                                Career ladder
                            </h3>
                            <CareerLadder
                                :ladder="ladderData"
                                :name="ladderRow.name"
                                :target="ladderTarget"
                            />
                            <p
                                v-if="!ladderData.show_people"
                                class="mt-3 text-xs text-muted-foreground"
                            >
                                Other people's salaries are private, so each
                                grade shows only the median, and only when at
                                least {{ ladderData.min_peers }} people share
                                it.
                            </p>
                        </div>
                    </template>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
