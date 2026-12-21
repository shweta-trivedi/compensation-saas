<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Search, Upload } from '@lucide/vue';
import { reactive, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { positionClass } from '@/lib/bands';
import { formatMoney } from '@/lib/imports';
import { index, show } from '@/routes/employees';
import { create as newImport } from '@/routes/imports';
import type { Paginated } from '@/types';

type EmployeeRow = {
    id: number;
    employee_code: string;
    name: string;
    email: string | null;
    job_title: string | null;
    department: string | null;
    location: string | null;
    job_level: string | null;
    manager: string | null;
    status: 'active' | 'on_leave' | 'terminated';
    salary: { amount: string; currency: string } | null;
    band: {
        compa_ratio: string | null;
        position: string | null;
        label: string;
        reason: string | null;
    } | null;
};

type Option = { id: number; name: string };

const props = defineProps<{
    employees: Paginated<EmployeeRow>;
    filters: {
        search: string;
        status: string;
        department: number | '';
        location: number | '';
    };
    departments: Option[];
    locations: Option[];
    total: number;
    canSeeSalary: boolean;
    canImport: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employees', href: index() }] },
});

const form = reactive({
    search: props.filters.search,
    status: props.filters.status,
    department: String(props.filters.department),
    location: String(props.filters.location),
});

let timer: ReturnType<typeof setTimeout> | undefined;
watch(form, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        const query = Object.fromEntries(
            Object.entries(form).filter(([, v]) => v !== ''),
        );
        router.get(
            index.url({ query }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }, 300);
});

const statusLabel: Record<EmployeeRow['status'], string> = {
    active: 'Active',
    on_leave: 'On leave',
    terminated: 'Terminated',
};
</script>

<template>
    <Head title="Employees" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Employees"
                :description="`${total} employees in your company`"
            />
            <Button v-if="canImport" as-child>
                <Link :href="newImport()"
                    ><Upload class="size-4" /> Import employees</Link
                >
            </Button>
        </div>

        <div
            v-if="total === 0"
            class="rounded-lg border border-dashed p-10 text-center"
        >
            <p class="font-medium">No employees yet</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Import them from a spreadsheet to get started.
            </p>
            <Button v-if="canImport" as-child class="mt-4">
                <Link :href="newImport()">Import employees</Link>
            </Button>
        </div>

        <template v-else>
            <div class="grid gap-2 md:grid-cols-[2fr_1fr_1fr_1fr]">
                <div class="relative">
                    <Search
                        class="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                    />
                    <Input
                        v-model="form.search"
                        placeholder="Search name, ID, email or title"
                        class="pl-8"
                    />
                </div>
                <NativeSelect v-model="form.department" aria-label="Department">
                    <option value="">All departments</option>
                    <option
                        v-for="d in departments"
                        :key="d.id"
                        :value="String(d.id)"
                    >
                        {{ d.name }}
                    </option>
                </NativeSelect>
                <NativeSelect v-model="form.location" aria-label="Location">
                    <option value="">All locations</option>
                    <option
                        v-for="l in locations"
                        :key="l.id"
                        :value="String(l.id)"
                    >
                        {{ l.name }}
                    </option>
                </NativeSelect>
                <NativeSelect v-model="form.status" aria-label="Status">
                    <option value="">Any status</option>
                    <option value="active">Active</option>
                    <option value="on_leave">On leave</option>
                    <option value="terminated">Terminated</option>
                </NativeSelect>
            </div>

            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 font-medium">Name</th>
                            <th class="px-4 py-2 font-medium">Job</th>
                            <th class="px-4 py-2 font-medium">Department</th>
                            <th class="px-4 py-2 font-medium">Location</th>
                            <th class="px-4 py-2 font-medium">Manager</th>
                            <th
                                v-if="canSeeSalary"
                                class="px-4 py-2 text-right font-medium"
                            >
                                Base salary
                            </th>
                            <th
                                v-if="canSeeSalary"
                                class="px-4 py-2 text-right font-medium"
                                title="Salary ÷ band midpoint"
                            >
                                Compa-ratio
                            </th>
                            <th class="px-4 py-2 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="employees.data.length === 0">
                            <td
                                colspan="8"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No employees match these filters.
                            </td>
                        </tr>
                        <tr
                            v-for="e in employees.data"
                            :key="e.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="px-4 py-2">
                                <Link
                                    :href="show(e.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ e.name }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ e.employee_code }}
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                {{ e.job_title ?? '—' }}
                                <span
                                    v-if="e.job_level"
                                    class="text-xs text-muted-foreground"
                                    >· {{ e.job_level }}</span
                                >
                            </td>
                            <td class="px-4 py-2">{{ e.department ?? '—' }}</td>
                            <td class="px-4 py-2">{{ e.location ?? '—' }}</td>
                            <td class="px-4 py-2">{{ e.manager ?? '—' }}</td>
                            <td
                                v-if="canSeeSalary"
                                class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                            >
                                {{
                                    e.salary
                                        ? formatMoney(
                                              e.salary.amount,
                                              e.salary.currency,
                                          )
                                        : '—'
                                }}
                            </td>
                            <td
                                v-if="canSeeSalary"
                                class="px-4 py-2 text-right whitespace-nowrap tabular-nums"
                                :title="e.band?.reason ?? e.band?.label ?? ''"
                            >
                                <template v-if="e.band?.compa_ratio">
                                    <span
                                        :class="positionClass(e.band.position)"
                                        >{{ e.band.compa_ratio }}</span
                                    >
                                    <span class="text-xs text-muted-foreground">
                                        · {{ e.band.label }}</span
                                    >
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-4 py-2">
                                <Badge
                                    :variant="
                                        e.status === 'active'
                                            ? 'secondary'
                                            : 'outline'
                                    "
                                    >{{ statusLabel[e.status] }}</Badge
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :page="employees" noun="employees" />
        </template>
    </div>
</template>
