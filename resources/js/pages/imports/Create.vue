<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { formatNumber } from '@/lib/format';
import { Download, FileSpreadsheet } from '@lucide/vue';
import { ref } from 'vue';
import ImportController from '@/actions/App/Http/Controllers/ImportController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { create, index, sample, template } from '@/routes/imports';
import type { ImportField } from '@/types';

defineProps<{ fields: ImportField[]; maxRows: number }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Imports', href: index() },
            { title: 'New import', href: create() },
        ],
    },
});

const fileName = ref<string | null>(null);
const onPick = (e: Event) => {
    fileName.value = (e.target as HTMLInputElement).files?.[0]?.name ?? null;
};
</script>

<template>
    <Head title="New import" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            title="Import employees"
            description="Step 1 of 3 — upload a file. Nothing is saved until you confirm the preview."
        />

        <Form
            v-bind="ImportController.store.form()"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <label
                class="flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed p-10 text-center hover:bg-muted/30"
            >
                <FileSpreadsheet class="size-10 text-muted-foreground" />
                <span class="font-medium">{{
                    fileName ?? 'Choose a CSV or Excel (.xlsx) file'
                }}</span>
                <span class="text-sm text-muted-foreground"
                    >Up to 10 MB and {{ formatNumber(maxRows, 0) }} rows. The
                    first row must be the column headings.</span
                >
                <input
                    type="file"
                    name="file"
                    accept=".csv,.txt,.xlsx"
                    class="sr-only"
                    data-test="import-file"
                    @change="onPick"
                />
            </label>
            <InputError :message="errors.file" />

            <div>
                <Button :disabled="processing || !fileName">
                    <Spinner v-if="processing" />
                    Upload and continue
                </Button>
            </div>
        </Form>

        <div class="rounded-lg border p-4 text-sm">
            <p class="font-medium">Don't have a file ready?</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <Button variant="outline" size="sm" as-child>
                    <a :href="template().url"
                        ><Download class="size-4" /> Blank template (CSV)</a
                    >
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <a :href="sample().url"
                        ><Download class="size-4" /> Sample file with 50
                        employees</a
                    >
                </Button>
            </div>
            <p class="mt-3 text-muted-foreground">
                Your columns don't need to match these names — you will match
                them in the next step. Only <strong>Employee ID</strong>,
                <strong>name</strong> and <strong>hire date</strong> are
                required.
            </p>
        </div>

        <div class="rounded-lg border p-4 text-sm">
            <p class="mb-2 font-medium">Fields you can import</p>
            <ul class="grid gap-1 sm:grid-cols-2">
                <li v-for="field in fields" :key="field.key">
                    {{ field.label }}
                    <span v-if="field.required" class="text-destructive"
                        >*</span
                    >
                </li>
            </ul>
        </div>
    </div>
</template>
