<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatDate, formatMoney } from '@/lib/format';
import { computed } from 'vue';
import CareerLadder from '@/components/compensation/CareerLadder.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { positionClass } from '@/lib/bands';
import type { BandPosition } from '@/lib/bands';
import type { Ladder } from '@/lib/ladder';
import { index, show } from '@/routes/employees';
import { show as showImport } from '@/routes/imports';

type Person = { id: number; name: string; job_title?: string | null };
type Money = { amount: string; currency: string };

const props = defineProps<{
    employee: {
        id: number;
        employee_code: string;
        name: string;
        email: string | null;
        gender: string | null;
        job_title: string | null;
        employee_role: string | null;
        job_family: string | null;
        sub_function: string | null;
        job_level: string | null;
        grade: string | null;
        employee_group: string | null;
        employment_type: string;
        status: string;
        business_unit: string | null;
        division: string | null;
        department: string | null;
        cost_center: string | null;
        location: string | null;
        city: string | null;
        country: string | null;
        hire_date: string;
        role_start_date: string | null;
        termination_date: string | null;
        tenure_years: number | null;
        tenure_in_role_years: number | null;
        manager: Person | null;
        approvers: Person[];
        direct_reports: Person[];
        ratings: { period: string; rating: string }[];
        custom_fields: Record<string, string>;
        source: string;
    };
    pay: {
        base: string | null;
        currency: string;
        variable_target_percent: string | null;
        allowances: { name: string; amount: string; currency: string }[];
        total_fixed: string;
    } | null;
    bandPosition: BandPosition | null;
    ladder: Ladder | null;
    compensations:
        | {
              id: number;
              effective_from: string;
              effective_to: string | null;
              salary: Money;
              variable_target_percent: string | null;
              reason: string;
              import_batch_id: number | null;
          }[]
        | null;
    allowances:
        | {
              id: number;
              name: string;
              amount: string;
              currency: string;
              effective_from: string;
              effective_to: string | null;
          }[]
        | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employees', href: index() }] },
});

const date = (d: string | null) => formatDate(d);
const years = (y: number | null) =>
    y === null ? '' : ` (${y} ${y === 1 ? 'year' : 'years'})`;
const dash = (v: string | null | undefined) => v || '—';

const e = computed(() => props.employee);

const jobRows = computed((): [string, string | null][] => [
    ['Designation', e.value.job_title],
    ['Employee role', e.value.employee_role],
    ['Job family / Function', e.value.job_family],
    ['Sub-function', e.value.sub_function],
    ['Job level', e.value.job_level],
    ['Grade', e.value.grade],
    ['Employment', e.value.employment_type],
    ['Employee group', e.value.employee_group],
]);

const orgRows = computed((): [string, string | null][] => [
    ['Business unit', e.value.business_unit],
    ['Division', e.value.division],
    ['Department', e.value.department],
    ['Cost center', e.value.cost_center],
    ['Location', e.value.location],
    ['City', e.value.city],
    ['Country', e.value.country],
]);

// Where the salary sits on a min–max bar, clamped so the marker stays visible.
const marker = computed(() => {
    const p = props.bandPosition?.penetration;
    return p === null || p === undefined
        ? null
        : Math.min(100, Math.max(0, Number(p)));
});

const customFields = computed(() => Object.entries(e.value.custom_fields));
</script>

<template>
    <Head :title="employee.name" />

    <div class="flex max-w-6xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="employee.name"
                :description="`${employee.job_title ?? 'No job title'} · ${employee.employee_code}${employee.email ? ' · ' + employee.email : ''}`"
            />
            <Badge variant="secondary">{{
                employee.status.replace('_', ' ')
            }}</Badge>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-lg border p-4 text-sm">
                <p class="mb-2 font-medium">Job</p>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <template v-for="[label, value] in jobRows" :key="label">
                        <dt class="text-muted-foreground">{{ label }}</dt>
                        <dd>{{ dash(value) }}</dd>
                    </template>
                </dl>
            </div>

            <div class="rounded-lg border p-4 text-sm">
                <p class="mb-2 font-medium">Organization</p>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <template v-for="[label, value] in orgRows" :key="label">
                        <dt class="text-muted-foreground">{{ label }}</dt>
                        <dd>{{ dash(value) }}</dd>
                    </template>
                </dl>
            </div>

            <div class="rounded-lg border p-4 text-sm">
                <p class="mb-2 font-medium">Dates & tenure</p>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <dt class="text-muted-foreground">Hire date</dt>
                    <dd>
                        {{ date(employee.hire_date)
                        }}{{ years(employee.tenure_years) }}
                    </dd>
                    <dt class="text-muted-foreground">In current role</dt>
                    <dd>
                        {{ date(employee.role_start_date)
                        }}{{ years(employee.tenure_in_role_years) }}
                    </dd>
                    <template v-if="employee.termination_date">
                        <dt class="text-muted-foreground">Termination</dt>
                        <dd>{{ date(employee.termination_date) }}</dd>
                    </template>
                    <template v-if="employee.gender">
                        <dt class="text-muted-foreground">Gender</dt>
                        <dd>{{ employee.gender }}</dd>
                    </template>
                </dl>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="flex flex-col gap-3 rounded-lg border p-4 text-sm">
                <div>
                    <p class="text-muted-foreground">Manager</p>
                    <Link
                        v-if="employee.manager"
                        :href="show(employee.manager.id)"
                        class="font-medium underline-offset-4 hover:underline"
                        >{{ employee.manager.name }}</Link
                    >
                    <p v-else>—</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Approvers</p>
                    <ol
                        v-if="employee.approvers.length"
                        class="list-decimal pl-5"
                    >
                        <li v-for="a in employee.approvers" :key="a.id">
                            <Link
                                :href="show(a.id)"
                                class="underline-offset-4 hover:underline"
                                >{{ a.name }}</Link
                            >
                        </li>
                    </ol>
                    <p v-else>—</p>
                </div>
            </div>

            <div class="rounded-lg border p-4 text-sm">
                <p class="text-muted-foreground">
                    Direct reports ({{ employee.direct_reports.length }})
                </p>
                <ul class="mt-1 max-h-40 space-y-1 overflow-y-auto">
                    <li v-for="r in employee.direct_reports" :key="r.id">
                        <Link
                            :href="show(r.id)"
                            class="underline-offset-4 hover:underline"
                            >{{ r.name }}</Link
                        >
                        <span class="text-muted-foreground">
                            · {{ r.job_title ?? '—' }}</span
                        >
                    </li>
                    <li v-if="!employee.direct_reports.length">—</li>
                </ul>
            </div>

            <div class="rounded-lg border p-4 text-sm">
                <p class="text-muted-foreground">Performance ratings</p>
                <dl
                    v-if="employee.ratings.length"
                    class="mt-1 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1"
                >
                    <template v-for="r in employee.ratings" :key="r.period">
                        <dt class="text-muted-foreground">{{ r.period }}</dt>
                        <dd>{{ r.rating }}</dd>
                    </template>
                </dl>
                <p v-else>—</p>
            </div>
        </div>

        <div v-if="customFields.length" class="rounded-lg border p-4 text-sm">
            <p class="mb-2 font-medium">Other details</p>
            <dl class="grid gap-x-6 gap-y-1.5 sm:grid-cols-[auto_1fr_auto_1fr]">
                <template v-for="[label, value] in customFields" :key="label">
                    <dt class="text-muted-foreground">{{ label }}</dt>
                    <dd>{{ value }}</dd>
                </template>
            </dl>
        </div>

        <div v-if="pay" class="rounded-lg border p-4 text-sm">
            <p class="mb-3 font-medium">Current pay (annual)</p>
            <div class="grid gap-3 sm:grid-cols-4">
                <div>
                    <p class="text-muted-foreground">Base salary</p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{
                            pay.base ? formatMoney(pay.base, pay.currency) : '—'
                        }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Allowances</p>
                    <p
                        v-for="a in pay.allowances"
                        :key="a.name"
                        class="tabular-nums"
                    >
                        {{ a.name }}: {{ formatMoney(a.amount, a.currency) }}
                    </p>
                    <p v-if="!pay.allowances.length">—</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Total fixed pay</p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{ formatMoney(pay.total_fixed, pay.currency) }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Variable pay target</p>
                    <p class="text-lg font-semibold tabular-nums">
                        {{
                            pay.variable_target_percent
                                ? `${Number(pay.variable_target_percent)}%`
                                : '—'
                        }}
                    </p>
                </div>
            </div>
        </div>

        <div v-if="bandPosition" class="rounded-lg border p-4 text-sm">
            <p class="mb-3 font-medium">Position in salary band</p>
            <p v-if="!bandPosition.band" class="text-muted-foreground">
                {{ bandPosition.reason }}
            </p>
            <template v-else>
                <div class="grid gap-3 sm:grid-cols-4">
                    <div>
                        <p class="text-muted-foreground">Band</p>
                        <p class="font-medium">
                            {{ bandPosition.band.grade }} ·
                            {{ bandPosition.band.country
                            }}<template v-if="bandPosition.band.job_family">
                                · {{ bandPosition.band.job_family }}</template
                            >
                        </p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Compa-ratio</p>
                        <p
                            class="text-lg font-semibold tabular-nums"
                            :class="positionClass(bandPosition.position)"
                        >
                            {{ bandPosition.compa_ratio ?? '—' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Range penetration</p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{
                                bandPosition.penetration !== null
                                    ? `${bandPosition.penetration}%`
                                    : '—'
                            }}
                        </p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Position</p>
                        <p
                            class="text-lg font-semibold"
                            :class="positionClass(bandPosition.position)"
                        >
                            {{ bandPosition.position_label }}
                        </p>
                    </div>
                </div>
                <div v-if="marker !== null" class="mt-4">
                    <div class="relative h-2 rounded-full bg-muted">
                        <div
                            class="absolute top-0 h-2 w-px bg-muted-foreground/50"
                            style="left: 50%"
                        ></div>
                        <div
                            class="absolute -top-1 size-4 -translate-x-1/2 rounded-full border-2 border-background bg-primary"
                            :style="{ left: `${marker}%` }"
                            :title="
                                bandPosition.salary_in_band_currency
                                    ? formatMoney(
                                          bandPosition.salary_in_band_currency,
                                          bandPosition.band.currency,
                                      )
                                    : ''
                            "
                        ></div>
                    </div>
                    <div
                        class="mt-2 flex justify-between text-xs text-muted-foreground tabular-nums"
                    >
                        <span
                            >Min
                            {{
                                formatMoney(
                                    bandPosition.band.min,
                                    bandPosition.band.currency,
                                )
                            }}</span
                        >
                        <span
                            >Mid
                            {{
                                formatMoney(
                                    bandPosition.band.mid,
                                    bandPosition.band.currency,
                                )
                            }}</span
                        >
                        <span
                            >Max
                            {{
                                formatMoney(
                                    bandPosition.band.max,
                                    bandPosition.band.currency,
                                )
                            }}</span
                        >
                    </div>
                </div>
            </template>
        </div>

        <section
            v-if="ladder"
            class="rounded-2xl border border-border/70 bg-card p-5 shadow-card"
        >
            <div class="mb-4">
                <h2 class="font-semibold text-navy dark:text-foreground">
                    Career ladder
                </h2>
                <p class="text-sm text-muted-foreground">
                    Each grade's salary range<template v-if="ladder.country">
                        in {{ ladder.country }}</template
                    >, where {{ employee.name }} sits, and the others in each
                    grade. Point at a dot or bar for the amount.
                </p>
            </div>
            <CareerLadder :ladder="ladder" :name="employee.name" />
        </section>

        <div v-if="compensations" class="overflow-x-auto rounded-lg border">
            <p class="border-b px-4 py-2 text-sm font-medium">Pay history</p>
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">From</th>
                        <th class="px-4 py-2 font-medium">To</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Annual base
                        </th>
                        <th class="px-4 py-2 text-right font-medium">
                            Variable %
                        </th>
                        <th class="px-4 py-2 font-medium">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="compensations.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-4 text-center text-muted-foreground"
                        >
                            No salary recorded.
                        </td>
                    </tr>
                    <tr v-for="c in compensations" :key="c.id">
                        <td class="px-4 py-2">{{ date(c.effective_from) }}</td>
                        <td class="px-4 py-2">
                            <Badge v-if="!c.effective_to" variant="secondary"
                                >Current</Badge
                            >
                            <template v-else>{{
                                date(c.effective_to)
                            }}</template>
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{
                                formatMoney(c.salary.amount, c.salary.currency)
                            }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{
                                c.variable_target_percent
                                    ? `${Number(c.variable_target_percent)}%`
                                    : '—'
                            }}
                        </td>
                        <td class="px-4 py-2">
                            {{ c.reason }}
                            <Link
                                v-if="c.import_batch_id"
                                :href="showImport(c.import_batch_id)"
                                class="text-xs text-muted-foreground underline-offset-4 hover:underline"
                                >(import #{{ c.import_batch_id }})</Link
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="allowances && allowances.length"
            class="overflow-x-auto rounded-lg border"
        >
            <p class="border-b px-4 py-2 text-sm font-medium">
                Allowance history
            </p>
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">Allowance</th>
                        <th class="px-4 py-2 font-medium">From</th>
                        <th class="px-4 py-2 font-medium">To</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Annual amount
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="a in allowances" :key="a.id">
                        <td class="px-4 py-2">{{ a.name }}</td>
                        <td class="px-4 py-2">{{ date(a.effective_from) }}</td>
                        <td class="px-4 py-2">
                            <Badge v-if="!a.effective_to" variant="secondary"
                                >Current</Badge
                            >
                            <template v-else>{{
                                date(a.effective_to)
                            }}</template>
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ formatMoney(a.amount, a.currency) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
