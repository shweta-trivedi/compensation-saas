<script setup lang="ts">
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    Loader2,
    XCircle,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ImportController from '@/actions/App/Http/Controllers/ImportController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statusVariant } from '@/lib/imports';
import { index as employeesIndex } from '@/routes/employees';
import { errors as errorsDownload, index, show } from '@/routes/imports';
import type {
    ImportBatchSummary,
    ImportField,
    ImportRowView,
    Paginated,
} from '@/types';

type ExtraKind = 'ignore' | 'custom' | 'allowance';

type Batch = ImportBatchSummary & {
    headers: string[];
    mapping: Record<string, string | null>;
    options: {
        date_order: string;
        auto_create: boolean;
        salary_effective_date: string;
        rating_period?: string;
        extras?: Record<string, ExtraKind>;
    };
    summary: {
        new_reference?: Record<string, string[]>;
        counts?: Record<string, number>;
    };
    error_message: string | null;
};

const props = defineProps<{
    batch: Batch;
    fields: ImportField[];
    dateOrders: { value: string; label: string }[];
    sampleRows: Record<string, string | null>[];
    rows: Paginated<ImportRowView> | null;
    filter: string;
    warningCount: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Imports', href: index() }] },
});

const page = usePage();
const pageErrors = computed(
    () => page.props.errors as Record<string, string | undefined>,
);

// While a background job runs, refresh the page data every 2 seconds.
const { start, stop } = usePoll(
    2000,
    { only: ['batch', 'rows', 'warningCount'] },
    { autoStart: false },
);
watch(
    () => props.batch.processing,
    (processing) => (processing ? start() : stop()),
    { immediate: true },
);

// ----- Step 2: column mapping -------------------------------------------------
const editingMapping = ref(false);
const showMapping = computed(
    () =>
        props.batch.status === 'uploaded' ||
        (editingMapping.value &&
            ['validated', 'failed'].includes(props.batch.status)),
);

const mapping = reactive<Record<string, string>>(
    Object.fromEntries(
        props.fields.map((f) => [f.key, props.batch.mapping[f.key] ?? '']),
    ),
);
const options = reactive({
    date_order: props.batch.options.date_order,
    auto_create: props.batch.options.auto_create,
    salary_effective_date: props.batch.options.salary_effective_date,
    rating_period:
        props.batch.options.rating_period ?? String(new Date().getFullYear()),
});
const submitting = ref(false);

// Fields grouped by section for the matching form.
const sections = computed(() => {
    const groups = new Map<string, ImportField[]>();
    for (const field of props.fields) {
        groups.set(field.section, [
            ...(groups.get(field.section) ?? []),
            field,
        ]);
    }

    return [...groups.entries()];
});

const usedHeaders = computed(() => Object.values(mapping).filter((h) => h));
const unmappedHeaders = computed(() =>
    props.batch.headers.filter((h) => !usedHeaders.value.includes(h)),
);

// What to do with columns that are not matched to a field.
const extras = reactive<Record<string, ExtraKind>>(
    Object.fromEntries(
        props.batch.headers.map((h) => [
            h,
            props.batch.options.extras?.[h] ?? 'ignore',
        ]),
    ),
);

function submitMapping() {
    submitting.value = true;
    router.put(
        ImportController.updateMapping.url(props.batch.id),
        {
            mapping: Object.fromEntries(
                Object.entries(mapping).map(([k, v]) => [k, v || null]),
            ),
            options: {
                ...options,
                extras: unmappedHeaders.value.map((header) => ({
                    header,
                    kind: extras[header] ?? 'ignore',
                })),
            },
        },
        {
            preserveScroll: true,
            onSuccess: () => (editingMapping.value = false),
            onFinish: () => (submitting.value = false),
        },
    );
}

// ----- Step 3: preview / result -----------------------------------------------
function fieldLabel(key: string): string {
    if (key === 'restored') {
        return 'Restored';
    }
    if (key.startsWith('allowance:')) {
        return `${key.slice(10)} (allowance)`;
    }
    if (key.startsWith('custom:')) {
        return key.slice(7);
    }

    return props.fields.find((f) => f.key === key)?.label ?? key;
}

const referenceLabels: Record<string, string> = {
    department: 'Departments',
    location: 'Locations',
    job_family: 'Job families',
    job_level: 'Job levels',
    grade: 'Grades',
    business_unit: 'Business units',
    division: 'Divisions',
    cost_center: 'Cost centers',
};
const newReference = computed(() =>
    Object.entries(props.batch.summary.new_reference ?? {}).filter(
        ([, names]) => names.length > 0,
    ),
);

const filters = computed(() => [
    { key: 'all', label: 'All', count: props.batch.total_rows },
    { key: 'create', label: 'New', count: props.batch.created_count },
    { key: 'update', label: 'Updated', count: props.batch.updated_count },
    {
        key: 'unchanged',
        label: 'Unchanged',
        count: props.batch.unchanged_count,
    },
    { key: 'errors', label: 'Errors', count: props.batch.error_rows },
    { key: 'warnings', label: 'Warnings', count: props.warningCount },
]);

const actionBadge: Record<
    string,
    {
        label: string;
        variant: 'default' | 'secondary' | 'destructive' | 'outline';
    }
> = {
    create: { label: 'New', variant: 'default' },
    update: { label: 'Update', variant: 'secondary' },
    unchanged: { label: 'Unchanged', variant: 'outline' },
    skip: { label: 'Error', variant: 'destructive' },
};

const show_ = (v: unknown): string =>
    v === null || v === undefined || v === '' ? '—' : String(v);

const toImport = computed(
    () => props.batch.created_count + props.batch.updated_count,
);
const committing = ref(false);

function commit() {
    const msg =
        props.batch.error_rows > 0
            ? `Import ${toImport.value} employees? ${props.batch.error_rows} rows with errors will be skipped.`
            : `Import ${toImport.value} employees?`;
    if (!confirm(msg)) {
        return;
    }
    committing.value = true;
    router.post(
        ImportController.commit.url(props.batch.id),
        {},
        { preserveScroll: true, onFinish: () => (committing.value = false) },
    );
}

function cancel() {
    if (confirm('Cancel this import? The uploaded file will be deleted.')) {
        router.delete(ImportController.destroy.url(props.batch.id));
    }
}
</script>

<template>
    <Head :title="`Import · ${batch.original_filename}`" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="batch.original_filename"
                :description="
                    batch.status === 'uploaded'
                        ? 'Step 2 of 3 — tell us which column holds what.'
                        : batch.status === 'validated'
                          ? 'Step 3 of 3 — check the preview, then import.'
                          : undefined
                "
            />
            <Badge :variant="statusVariant(batch.status)">{{
                batch.status_label
            }}</Badge>
        </div>

        <!-- Background job running -->
        <div
            v-if="batch.processing"
            class="flex items-center gap-3 rounded-lg border p-6"
            data-test="import-processing"
        >
            <Loader2 class="size-5 animate-spin" />
            <div>
                <p class="font-medium">
                    {{
                        batch.status === 'validating'
                            ? 'Checking your file…'
                            : 'Importing employees…'
                    }}
                </p>
                <p class="text-sm text-muted-foreground">
                    This page updates by itself. Large files can take a minute.
                    If it never finishes, make sure the queue worker is running.
                </p>
            </div>
        </div>

        <Alert v-if="batch.status === 'failed'" variant="destructive">
            <XCircle class="size-4" />
            <AlertTitle>The import could not be processed</AlertTitle>
            <AlertDescription>{{ batch.error_message }}</AlertDescription>
        </Alert>

        <Alert v-if="batch.status === 'cancelled'">
            <AlertDescription>This import was cancelled.</AlertDescription>
        </Alert>

        <!-- Step 2: mapping -->
        <template v-if="showMapping">
            <div
                v-if="sampleRows.length"
                class="overflow-x-auto rounded-lg border"
            >
                <p class="border-b px-4 py-2 text-sm font-medium">
                    First rows of your file
                </p>
                <table class="w-full text-xs">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th
                                v-for="h in batch.headers"
                                :key="h"
                                class="px-3 py-2 font-medium whitespace-nowrap"
                            >
                                {{ h }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="(row, i) in sampleRows" :key="i">
                            <td
                                v-for="h in batch.headers"
                                :key="h"
                                class="px-3 py-1.5 whitespace-nowrap text-muted-foreground"
                            >
                                {{ show_(row[h]) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
                <div class="rounded-lg border">
                    <p class="border-b px-4 py-2 text-sm font-medium">
                        Match your columns
                    </p>
                    <div
                        v-for="[section, sectionFields] in sections"
                        :key="section"
                        class="divide-y"
                    >
                        <p
                            class="bg-muted/50 px-4 py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ section }}
                        </p>
                        <div
                            v-for="field in sectionFields"
                            :key="field.key"
                            class="grid items-center gap-2 px-4 py-2 sm:grid-cols-2"
                        >
                            <div>
                                <Label :for="`map-${field.key}`">
                                    {{ field.label }}
                                    <span
                                        v-if="field.required"
                                        class="text-destructive"
                                        >*</span
                                    >
                                </Label>
                                <p
                                    v-if="field.help"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ field.help }}
                                </p>
                            </div>
                            <NativeSelect
                                :id="`map-${field.key}`"
                                v-model="mapping[field.key]"
                            >
                                <option value="">— Don't import —</option>
                                <option
                                    v-for="h in batch.headers"
                                    :key="h"
                                    :value="h"
                                >
                                    {{ h }}
                                </option>
                            </NativeSelect>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-4">
                    <div class="flex flex-col gap-4 rounded-lg border p-4">
                        <p class="text-sm font-medium">Options</p>
                        <div class="grid gap-2">
                            <Label for="date_order"
                                >Dates in your file look like</Label
                            >
                            <NativeSelect
                                id="date_order"
                                v-model="options.date_order"
                            >
                                <option
                                    v-for="o in dateOrders"
                                    :key="o.value"
                                    :value="o.value"
                                >
                                    {{ o.label }}
                                </option>
                            </NativeSelect>
                        </div>
                        <div class="grid gap-2">
                            <Label for="salary_date"
                                >Salary effective date (when not in the
                                file)</Label
                            >
                            <Input
                                id="salary_date"
                                v-model="options.salary_effective_date"
                                type="date"
                            />
                        </div>
                        <label class="flex items-start gap-2 text-sm">
                            <input
                                v-model="options.auto_create"
                                type="checkbox"
                                class="mt-1"
                            />
                            <span
                                >Create departments, grades, business units and
                                other values that don't exist yet</span
                            >
                        </label>
                        <div
                            v-if="mapping.performance_rating"
                            class="grid gap-2"
                        >
                            <Label for="rating_period"
                                >Ratings are for period</Label
                            >
                            <Input
                                id="rating_period"
                                v-model="options.rating_period"
                                placeholder="e.g. 2025 or FY24-25"
                                maxlength="20"
                            />
                        </div>
                    </div>

                    <div
                        v-if="unmappedHeaders.length"
                        class="flex flex-col gap-3 rounded-lg border p-4 text-sm"
                    >
                        <div>
                            <p class="font-medium">
                                Other columns in your file
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Keep extra information as a custom field, or
                                annual amounts as an allowance.
                            </p>
                        </div>
                        <div
                            v-for="header in unmappedHeaders"
                            :key="header"
                            class="grid grid-cols-2 items-center gap-2"
                        >
                            <Label
                                :for="`extra-${header}`"
                                class="truncate"
                                :title="header"
                                >{{ header }}</Label
                            >
                            <NativeSelect
                                :id="`extra-${header}`"
                                v-model="extras[header]"
                            >
                                <option value="ignore">Ignore</option>
                                <option value="custom">Custom field</option>
                                <option value="allowance">
                                    Allowance (annual)
                                </option>
                            </NativeSelect>
                        </div>
                    </div>

                    <InputError :message="pageErrors.mapping" />
                    <div class="flex flex-wrap gap-2">
                        <Button
                            :disabled="submitting"
                            data-test="check-file"
                            @click="submitMapping"
                        >
                            <Loader2
                                v-if="submitting"
                                class="size-4 animate-spin"
                            />
                            Check file
                        </Button>
                        <Button
                            v-if="editingMapping"
                            variant="ghost"
                            @click="editingMapping = false"
                            >Back to preview</Button
                        >
                        <Button v-else variant="ghost" @click="cancel"
                            >Cancel</Button
                        >
                    </div>
                </div>
            </div>
        </template>

        <!-- Step 3 / result -->
        <template
            v-else-if="
                (batch.status === 'validated' ||
                    batch.status === 'completed') &&
                rows
            "
        >
            <Alert v-if="batch.status === 'completed'">
                <CheckCircle2 class="size-4" />
                <AlertTitle>Import finished</AlertTitle>
                <AlertDescription>
                    {{ batch.created_count }} employees added,
                    {{ batch.updated_count }} updated,
                    {{ batch.unchanged_count }} unchanged{{
                        batch.error_rows
                            ? `, ${batch.error_rows} rows skipped because of errors`
                            : ''
                    }}.
                </AlertDescription>
            </Alert>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div class="rounded-lg border p-4">
                    <p class="text-sm text-muted-foreground">
                        {{
                            batch.status === 'completed'
                                ? 'Added'
                                : 'New employees'
                        }}
                    </p>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ batch.created_count }}
                    </p>
                </div>
                <div class="rounded-lg border p-4">
                    <p class="text-sm text-muted-foreground">Updated</p>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ batch.updated_count }}
                    </p>
                </div>
                <div class="rounded-lg border p-4">
                    <p class="text-sm text-muted-foreground">Unchanged</p>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ batch.unchanged_count }}
                    </p>
                </div>
                <div
                    class="rounded-lg border p-4"
                    :class="batch.error_rows ? 'border-destructive/50' : ''"
                >
                    <p class="text-sm text-muted-foreground">
                        Errors (skipped)
                    </p>
                    <p
                        class="text-2xl font-semibold tabular-nums"
                        :class="batch.error_rows ? 'text-destructive' : ''"
                    >
                        {{ batch.error_rows }}
                    </p>
                </div>
            </div>

            <div
                v-if="newReference.length && batch.status === 'validated'"
                class="rounded-lg border p-4 text-sm"
            >
                <p class="font-medium">Will also be created</p>
                <ul class="mt-2 space-y-1">
                    <li v-for="[field, names] in newReference" :key="field">
                        <span class="text-muted-foreground"
                            >{{ referenceLabels[field] ?? field }}:</span
                        >
                        {{ names.join(', ') }}
                    </li>
                </ul>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <template v-if="batch.status === 'validated'">
                    <Button
                        :disabled="committing || toImport === 0"
                        data-test="commit-import"
                        @click="commit"
                    >
                        Import {{ toImport }} employees
                    </Button>
                    <Button variant="outline" @click="editingMapping = true"
                        >Change column matching</Button
                    >
                </template>
                <Button v-else as-child>
                    <Link :href="employeesIndex()">View employees</Link>
                </Button>
                <Button v-if="batch.error_rows" variant="outline" as-child>
                    <a :href="errorsDownload(batch.id).url"
                        ><Download class="size-4" /> Download rows with
                        errors</a
                    >
                </Button>
                <Button
                    v-if="batch.status === 'validated'"
                    variant="ghost"
                    @click="cancel"
                    >Cancel import</Button
                >
            </div>
            <InputError :message="pageErrors.commit" />

            <div class="flex flex-wrap gap-1 border-b">
                <Link
                    v-for="f in filters"
                    :key="f.key"
                    :href="show(batch.id, { query: { filter: f.key } })"
                    preserve-scroll
                    class="-mb-px border-b-2 px-3 py-2 text-sm"
                    :class="
                        filter === f.key
                            ? 'border-primary font-medium'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                >
                    {{ f.label }}
                    <span class="text-xs tabular-nums">({{ f.count }})</span>
                </Link>
            </div>

            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="w-16 px-4 py-2 font-medium">Row</th>
                            <th class="px-4 py-2 font-medium">Employee</th>
                            <th class="w-28 px-4 py-2 font-medium">Result</th>
                            <th class="px-4 py-2 font-medium">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="rows.data.length === 0">
                            <td
                                colspan="4"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No rows here.
                            </td>
                        </tr>
                        <tr
                            v-for="row in rows.data"
                            :key="row.row_number"
                            class="align-top"
                        >
                            <td
                                class="px-4 py-2 text-muted-foreground tabular-nums"
                            >
                                {{ row.row_number }}
                            </td>
                            <td class="px-4 py-2">
                                <div class="font-medium">
                                    {{ row.name || '—' }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.employee_code ?? 'No Employee ID' }}
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                <Badge
                                    v-if="row.action"
                                    :variant="actionBadge[row.action].variant"
                                    >{{ actionBadge[row.action].label }}</Badge
                                >
                            </td>
                            <td class="space-y-1 px-4 py-2">
                                <p
                                    v-for="(e, i) in row.errors"
                                    :key="`e${i}`"
                                    class="flex gap-1.5 text-destructive"
                                >
                                    <XCircle class="mt-0.5 size-3.5 shrink-0" />
                                    {{ e.message }}
                                </p>
                                <p
                                    v-for="(w, i) in row.warnings"
                                    :key="`w${i}`"
                                    class="flex gap-1.5 text-amber-600 dark:text-amber-500"
                                >
                                    <AlertTriangle
                                        class="mt-0.5 size-3.5 shrink-0"
                                    />
                                    {{ w.message }}
                                </p>
                                <p
                                    v-for="(change, key) in row.changes"
                                    :key="key"
                                    class="text-xs"
                                >
                                    <span class="text-muted-foreground"
                                        >{{ fieldLabel(String(key)) }}:</span
                                    >
                                    <span class="line-through opacity-60">{{
                                        show_(change[0])
                                    }}</span>
                                    → {{ show_(change[1]) }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :page="rows" noun="rows" />
        </template>
    </div>
</template>
