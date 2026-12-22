<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { formatDate, formatMoney } from '@/lib/format';
import { Download, Pencil, Plus, Trash2, Upload, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    destroy,
    index,
    store,
    template,
    update,
    upload,
} from '@/routes/bands';
import type { Paginated } from '@/types';

type Band = {
    id: number;
    grade_id: number;
    grade: string;
    country_code: string;
    job_family_id: number | null;
    job_family: string | null;
    currency: string;
    min_salary: string;
    mid_salary: string;
    max_salary: string;
    spread: string;
    effective_from: string;
    effective_to: string | null;
    state: 'current' | 'future' | 'expired';
};

type Option = { id: number; name: string; code?: string };

const props = defineProps<{
    bands: Paginated<Band>;
    filters: { country: string; grade: number | ''; show: string };
    grades: Option[];
    jobFamilies: Option[];
    countries: { value: string; label: string }[];
    defaultCurrency: string;
    countryCurrencies: Record<string, string>;
    canManage: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Salary bands', href: index() }] },
});

const filter = reactive({
    country: props.filters.country,
    grade: String(props.filters.grade),
    show: props.filters.show,
});

watch(filter, () => {
    const query = Object.fromEntries(
        Object.entries(filter).filter(([, v]) => v !== ''),
    );
    router.get(
        index.url({ query }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
});

// Add / edit panel. Editing changes amounts and currency only; a new
// effective date means a new version, so it goes through "Add".
const today = new Date().toISOString().slice(0, 10);
const blank = () => ({
    grade_id: '',
    country_code: props.filters.country,
    job_family_id: '',
    currency: props.defaultCurrency,
    min_salary: '',
    mid_salary: '',
    max_salary: '',
    effective_from: today,
});
const panel = ref<'closed' | 'add' | 'edit' | 'upload'>('closed');
const editing = ref<Band | null>(null);
const draft = reactive(blank());

watch(
    () => draft.country_code,
    (code) => {
        if (panel.value === 'add' && props.countryCurrencies[code]) {
            draft.currency = props.countryCurrencies[code];
        }
    },
);

function openAdd(from?: Band): void {
    Object.assign(draft, blank());
    if (from) {
        Object.assign(draft, {
            grade_id: String(from.grade_id),
            country_code: from.country_code,
            job_family_id: from.job_family_id ? String(from.job_family_id) : '',
            currency: from.currency,
            min_salary: from.min_salary,
            mid_salary: from.mid_salary,
            max_salary: from.max_salary,
        });
    }
    editing.value = null;
    panel.value = 'add';
}

function openEdit(band: Band): void {
    Object.assign(draft, {
        currency: band.currency,
        min_salary: band.min_salary,
        mid_salary: band.mid_salary,
        max_salary: band.max_salary,
    });
    editing.value = band;
    panel.value = 'edit';
}

const errors = computed(() => usePage().props.errors as Record<string, string>);
const uploadErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([k]) => k.startsWith('upload.'))
        .map(([, v]) => v),
);
const saving = ref(false);

function save(): void {
    const options = {
        preserveScroll: true,
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
        onSuccess: () => (panel.value = 'closed'),
    };
    if (panel.value === 'edit' && editing.value) {
        router.put(
            update.url(editing.value.id),
            {
                currency: draft.currency,
                min_salary: draft.min_salary,
                mid_salary: draft.mid_salary,
                max_salary: draft.max_salary,
            },
            options,
        );
    } else {
        router.post(
            store.url(),
            { ...draft, job_family_id: draft.job_family_id || null },
            options,
        );
    }
}

function remove(band: Band): void {
    if (
        confirm(
            `Delete the ${band.grade} · ${band.country_code} band from ${formatDate(band.effective_from)}?`,
        )
    ) {
        router.delete(destroy.url(band.id), { preserveScroll: true });
    }
}

// Midpoint helper: suggest the middle of min and max when mid is empty.
function suggestMid(): void {
    const min = Number(draft.min_salary);
    const max = Number(draft.max_salary);
    if (!draft.mid_salary && min > 0 && max >= min) {
        draft.mid_salary = String(Math.round((min + max) / 2));
    }
}

const stateBadge: Record<Band['state'], string> = {
    current: 'In effect',
    future: 'Upcoming',
    expired: 'Expired',
};

const fileName = ref<string | null>(null);
</script>

<template>
    <Head title="Salary bands" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Salary bands"
                description="The pay range for each grade in each country. A band for a job family overrides the general band for that grade. Compa-ratio = salary ÷ midpoint."
            />
            <div v-if="canManage" class="flex gap-2">
                <Button variant="outline" @click="panel = 'upload'">
                    <Upload class="size-4" /> Upload
                </Button>
                <Button @click="openAdd()">
                    <Plus class="size-4" /> Add band
                </Button>
            </div>
        </div>

        <!-- Upload -->
        <div v-if="panel === 'upload'" class="rounded-lg border p-4">
            <div class="mb-3 flex items-center justify-between">
                <p class="font-medium">Upload bands from a file</p>
                <Button variant="ghost" size="icon" @click="panel = 'closed'">
                    <X class="size-4" />
                </Button>
            </div>
            <p class="mb-3 text-sm text-muted-foreground">
                Columns: Grade, Country, Job Family (optional), Currency, Min,
                Mid, Max, Effective From. Grades and job families must already
                exist. If any row has a problem, nothing is saved.
            </p>
            <Form
                v-bind="upload.form()"
                v-slot="{ processing }"
                :options="{ preserveScroll: true }"
                class="flex flex-wrap items-center gap-2"
                @success="
                    panel = 'closed';
                    fileName = null;
                "
            >
                <Input
                    type="file"
                    name="file"
                    accept=".csv,.txt,.xlsx"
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
                <Button variant="outline" as-child>
                    <a :href="template().url"
                        ><Download class="size-4" /> Template</a
                    >
                </Button>
            </Form>
            <InputError :message="errors.file" class="mt-2" />
            <ul
                v-if="uploadErrors.length"
                class="mt-3 max-h-60 list-disc overflow-y-auto pl-5 text-sm text-destructive"
            >
                <li v-for="(message, i) in uploadErrors" :key="i">
                    {{ message }}
                </li>
            </ul>
        </div>

        <!-- Add / edit -->
        <form
            v-if="panel === 'add' || panel === 'edit'"
            class="rounded-lg border p-4"
            @submit.prevent="save"
        >
            <div class="mb-3 flex items-center justify-between">
                <p class="font-medium">
                    <template v-if="editing"
                        >Edit {{ editing.grade }} · {{ editing.country_code
                        }}<template v-if="editing.job_family">
                            · {{ editing.job_family }}</template
                        >
                        (from
                        {{ formatDate(editing.effective_from) }})</template
                    >
                    <template v-else>Add a band</template>
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    @click="panel = 'closed'"
                >
                    <X class="size-4" />
                </Button>
            </div>
            <p v-if="!editing" class="mb-3 text-sm text-muted-foreground">
                If this grade and country already has a band, the old one ends
                the day before the new effective date.
            </p>

            <div class="grid gap-3 md:grid-cols-4">
                <template v-if="!editing">
                    <div class="grid gap-1">
                        <Label>Grade</Label>
                        <NativeSelect v-model="draft.grade_id" required>
                            <option value="">Choose…</option>
                            <option
                                v-for="g in grades"
                                :key="g.id"
                                :value="String(g.id)"
                            >
                                {{ g.code
                                }}{{ g.name !== g.code ? ` · ${g.name}` : '' }}
                            </option>
                        </NativeSelect>
                        <InputError :message="errors.grade_id" />
                    </div>
                    <div class="grid gap-1">
                        <Label>Country</Label>
                        <NativeSelect v-model="draft.country_code" required>
                            <option value="">Choose…</option>
                            <option
                                v-for="c in countries"
                                :key="c.value"
                                :value="c.value"
                            >
                                {{ c.label }}
                            </option>
                        </NativeSelect>
                        <InputError :message="errors.country_code" />
                    </div>
                    <div class="grid gap-1">
                        <Label>Job family (optional)</Label>
                        <NativeSelect v-model="draft.job_family_id">
                            <option value="">All job families</option>
                            <option
                                v-for="f in jobFamilies"
                                :key="f.id"
                                :value="String(f.id)"
                            >
                                {{ f.name }}
                            </option>
                        </NativeSelect>
                        <InputError :message="errors.job_family_id" />
                    </div>
                    <div class="grid gap-1">
                        <Label>Effective from</Label>
                        <Input
                            v-model="draft.effective_from"
                            type="date"
                            required
                        />
                        <InputError :message="errors.effective_from" />
                    </div>
                </template>
                <div class="grid gap-1">
                    <Label>Currency</Label>
                    <Input
                        v-model="draft.currency"
                        maxlength="3"
                        class="uppercase"
                        required
                    />
                    <InputError :message="errors.currency" />
                </div>
                <div class="grid gap-1">
                    <Label>Minimum</Label>
                    <Input
                        v-model="draft.min_salary"
                        inputmode="decimal"
                        required
                    />
                    <InputError :message="errors.min_salary" />
                </div>
                <div class="grid gap-1">
                    <Label>Midpoint</Label>
                    <Input
                        v-model="draft.mid_salary"
                        inputmode="decimal"
                        required
                        @focus="suggestMid"
                    />
                    <InputError :message="errors.mid_salary" />
                </div>
                <div class="grid gap-1">
                    <Label>Maximum</Label>
                    <Input
                        v-model="draft.max_salary"
                        inputmode="decimal"
                        required
                    />
                    <InputError :message="errors.max_salary" />
                </div>
            </div>
            <div class="mt-4">
                <Button :disabled="saving">
                    <Spinner v-if="saving" /> Save band
                </Button>
            </div>
        </form>

        <div class="grid gap-2 md:grid-cols-3">
            <NativeSelect v-model="filter.country" aria-label="Country">
                <option value="">All countries</option>
                <option v-for="c in countries" :key="c.value" :value="c.value">
                    {{ c.label }}
                </option>
            </NativeSelect>
            <NativeSelect v-model="filter.grade" aria-label="Grade">
                <option value="">All grades</option>
                <option v-for="g in grades" :key="g.id" :value="String(g.id)">
                    {{ g.code }}
                </option>
            </NativeSelect>
            <NativeSelect v-model="filter.show" aria-label="Versions">
                <option value="current">In effect and upcoming</option>
                <option value="all">All versions, including expired</option>
            </NativeSelect>
        </div>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">Grade</th>
                        <th class="px-4 py-2 font-medium">Country</th>
                        <th class="px-4 py-2 font-medium">Job family</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Minimum
                        </th>
                        <th class="px-4 py-2 text-right font-medium">
                            Midpoint
                        </th>
                        <th class="px-4 py-2 text-right font-medium">
                            Maximum
                        </th>
                        <th class="px-4 py-2 text-right font-medium">Spread</th>
                        <th class="px-4 py-2 font-medium">Effective</th>
                        <th v-if="canManage" class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="bands.data.length === 0">
                        <td
                            colspan="9"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            No bands yet.
                            <template v-if="canManage"
                                >Add one, or upload a file.</template
                            >
                        </td>
                    </tr>
                    <tr
                        v-for="b in bands.data"
                        :key="b.id"
                        :class="b.state === 'expired' ? 'opacity-60' : ''"
                    >
                        <td class="px-4 py-2 font-medium">{{ b.grade }}</td>
                        <td class="px-4 py-2">{{ b.country_code }}</td>
                        <td class="px-4 py-2">
                            {{ b.job_family ?? 'All' }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ formatMoney(b.min_salary, b.currency) }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ formatMoney(b.mid_salary, b.currency) }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ formatMoney(b.max_salary, b.currency) }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ b.spread }}%
                        </td>
                        <td class="px-4 py-2 whitespace-nowrap">
                            {{ formatDate(b.effective_from) }} →
                            {{
                                b.effective_to
                                    ? formatDate(b.effective_to)
                                    : 'open'
                            }}
                            <Badge
                                :variant="
                                    b.state === 'current'
                                        ? 'secondary'
                                        : 'outline'
                                "
                                class="ml-1"
                                >{{ stateBadge[b.state] }}</Badge
                            >
                        </td>
                        <td
                            v-if="canManage"
                            class="px-2 py-2 text-right whitespace-nowrap"
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                title="New version"
                                @click="openAdd(b)"
                            >
                                <Plus class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                title="Edit amounts"
                                @click="openEdit(b)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                title="Delete"
                                @click="remove(b)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination :page="bands" noun="bands" />
    </div>
</template>
