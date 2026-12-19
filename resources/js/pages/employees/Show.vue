<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { formatMoney } from '@/lib/imports';
import { index, show } from '@/routes/employees';
import { show as showImport } from '@/routes/imports';

type Person = { id: number; name: string; job_title?: string | null };

defineProps<{
    employee: {
        id: number;
        employee_code: string;
        name: string;
        email: string | null;
        job_title: string | null;
        department: string | null;
        location: string | null;
        job_family: string | null;
        job_level: string | null;
        manager: Person | null;
        direct_reports: Person[];
        employment_type: string;
        status: string;
        hire_date: string;
        termination_date: string | null;
        source: string;
    };
    compensations:
        | {
              id: number;
              effective_from: string;
              effective_to: string | null;
              salary: { amount: string; currency: string };
              reason: string;
              import_batch_id: number | null;
          }[]
        | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employees', href: index() }] },
});

const date = (d: string | null) => (d ? new Date(d).toLocaleDateString() : '—');
</script>

<template>
    <Head :title="employee.name" />

    <div class="flex max-w-5xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="employee.name"
                :description="`${employee.job_title ?? 'No job title'} · ${employee.employee_code}`"
            />
            <Badge variant="secondary">{{
                employee.status.replace('_', ' ')
            }}</Badge>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <dl
                class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 rounded-lg border p-4 text-sm"
            >
                <dt class="text-muted-foreground">Email</dt>
                <dd>{{ employee.email ?? '—' }}</dd>
                <dt class="text-muted-foreground">Department</dt>
                <dd>{{ employee.department ?? '—' }}</dd>
                <dt class="text-muted-foreground">Location</dt>
                <dd>{{ employee.location ?? '—' }}</dd>
                <dt class="text-muted-foreground">Job family</dt>
                <dd>{{ employee.job_family ?? '—' }}</dd>
                <dt class="text-muted-foreground">Job level</dt>
                <dd>{{ employee.job_level ?? '—' }}</dd>
                <dt class="text-muted-foreground">Employment</dt>
                <dd>{{ employee.employment_type }}</dd>
                <dt class="text-muted-foreground">Hire date</dt>
                <dd>{{ date(employee.hire_date) }}</dd>
                <template v-if="employee.termination_date">
                    <dt class="text-muted-foreground">Termination</dt>
                    <dd>{{ date(employee.termination_date) }}</dd>
                </template>
            </dl>

            <div class="flex flex-col gap-4 rounded-lg border p-4 text-sm">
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
                    <p class="text-muted-foreground">
                        Direct reports ({{ employee.direct_reports.length }})
                    </p>
                    <ul class="mt-1 space-y-1">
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
            </div>
        </div>

        <div v-if="compensations" class="rounded-lg border">
            <p class="border-b px-4 py-2 text-sm font-medium">
                Base salary history
            </p>
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">From</th>
                        <th class="px-4 py-2 font-medium">To</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Annual base
                        </th>
                        <th class="px-4 py-2 font-medium">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="compensations.length === 0">
                        <td
                            colspan="4"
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
    </div>
</template>
