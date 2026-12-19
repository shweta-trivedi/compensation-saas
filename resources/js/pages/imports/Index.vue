<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, statusVariant } from '@/lib/imports';
import { create, index, show } from '@/routes/imports';
import type { ImportBatchSummary, Paginated } from '@/types';

defineProps<{ batches: Paginated<ImportBatchSummary> }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Imports', href: index() }] },
});
</script>

<template>
    <Head title="Imports" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Imports"
                description="Upload employee data from a spreadsheet or your HR system's export"
            />
            <Button as-child>
                <Link :href="create()"
                    ><Upload class="size-4" /> New import</Link
                >
            </Button>
        </div>

        <div
            v-if="batches.data.length === 0"
            class="rounded-lg border border-dashed p-10 text-center"
        >
            <p class="font-medium">No imports yet</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Start by uploading a CSV or Excel file with your employees.
            </p>
            <Button as-child class="mt-4">
                <Link :href="create()">Upload a file</Link>
            </Button>
        </div>

        <div v-else class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">File</th>
                        <th class="px-4 py-2 font-medium">Status</th>
                        <th class="px-4 py-2 text-right font-medium">Rows</th>
                        <th class="px-4 py-2 text-right font-medium">New</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Updated
                        </th>
                        <th class="px-4 py-2 text-right font-medium">Errors</th>
                        <th class="px-4 py-2 font-medium">Uploaded</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="batch in batches.data"
                        :key="batch.id"
                        class="hover:bg-muted/30"
                    >
                        <td class="px-4 py-2">
                            <Link
                                :href="show(batch.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ batch.original_filename }}</Link
                            >
                        </td>
                        <td class="px-4 py-2">
                            <Badge :variant="statusVariant(batch.status)">{{
                                batch.status_label
                            }}</Badge>
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ batch.total_rows }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ batch.created_count }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ batch.updated_count }}
                        </td>
                        <td
                            class="px-4 py-2 text-right tabular-nums"
                            :class="batch.error_rows ? 'text-destructive' : ''"
                        >
                            {{ batch.error_rows }}
                        </td>
                        <td class="px-4 py-2 text-muted-foreground">
                            {{ formatDateTime(batch.created_at) }}
                            <span v-if="batch.created_by">
                                · {{ batch.created_by }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination :page="batches" noun="imports" />
    </div>
</template>
