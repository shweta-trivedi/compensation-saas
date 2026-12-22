<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { formatDate } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show, store } from '@/routes/cycles';
import { index as ratingsIndex } from '@/routes/ratings';

type Cycle = {
    id: number;
    name: string;
    status: 'draft' | 'open' | 'closed';
    effective_date: string;
    eligible: number;
};

defineProps<{ cycles: Cycle[]; ratingCount: number }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Review cycles', href: index() }] },
});

const statusLabel = { draft: 'Draft', open: 'Open', closed: 'Closed' };
</script>

<template>
    <Head title="Review cycles" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            title="Review cycles"
            description="A review cycle is one salary review: who is in it, the merit grid and the budget. Set it up as a draft, then launch it for managers."
        />

        <div
            v-if="ratingCount === 0"
            class="rounded-lg border border-warning/40 bg-warning-soft p-4 text-sm"
        >
            Set up your
            <Link :href="ratingsIndex()" class="font-medium underline"
                >rating scale</Link
            >
            first. It is the rows of the merit grid.
        </div>

        <Form
            v-bind="store.form()"
            v-slot="{ errors, processing }"
            class="grid items-end gap-3 rounded-lg border p-4 md:grid-cols-[2fr_1fr_auto]"
        >
            <div class="grid gap-1">
                <Label for="name">New cycle</Label>
                <Input
                    id="name"
                    name="name"
                    placeholder="Annual review 2027"
                    required
                />
                <InputError :message="errors.name" />
            </div>
            <div class="grid gap-1">
                <Label for="effective_date">Increases effective from</Label>
                <Input
                    id="effective_date"
                    name="effective_date"
                    type="date"
                    required
                />
                <InputError :message="errors.effective_date" />
            </div>
            <Button :disabled="processing">
                <Spinner v-if="processing" /> Create draft
            </Button>
        </Form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">Cycle</th>
                        <th class="px-4 py-2 font-medium">Effective</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Eligible
                        </th>
                        <th class="px-4 py-2 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="cycles.length === 0">
                        <td
                            colspan="4"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            No review cycles yet.
                        </td>
                    </tr>
                    <tr v-for="c in cycles" :key="c.id">
                        <td class="px-4 py-2">
                            <Link
                                :href="show(c.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ c.name }}</Link
                            >
                        </td>
                        <td class="px-4 py-2">
                            {{ formatDate(c.effective_date) }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ c.status === 'draft' ? '—' : c.eligible }}
                        </td>
                        <td class="px-4 py-2">
                            <Badge
                                :variant="
                                    c.status === 'open'
                                        ? 'default'
                                        : c.status === 'draft'
                                          ? 'outline'
                                          : 'secondary'
                                "
                                >{{ statusLabel[c.status] }}</Badge
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
