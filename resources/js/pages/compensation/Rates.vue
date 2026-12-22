<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { formatDate, formatNumber } from '@/lib/format';
import { Trash2 } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { destroy, index, store } from '@/routes/rates';

type Rate = {
    id: number;
    currency: string;
    rate: string;
    effective_from: string;
    in_use: boolean;
};

defineProps<{
    companyCurrency: string;
    rates: Rate[];
    canManage: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Exchange rates', href: index() }] },
});

const today = new Date().toISOString().slice(0, 10);

function remove(rate: Rate): void {
    if (
        confirm(
            `Delete the ${rate.currency} rate from ${formatDate(rate.effective_from)}?`,
        )
    ) {
        router.delete(destroy.url(rate.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Exchange rates" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            title="Exchange rates"
            :description="`How many ${companyCurrency} one unit of each currency is worth. Used to compare a salary with a band in another currency. The latest rate on or before today is used.`"
        />

        <Form
            v-if="canManage"
            v-bind="store.form()"
            v-slot="{ errors, processing }"
            :options="{ preserveScroll: true }"
            reset-on-success
            class="grid items-end gap-3 rounded-lg border p-4 md:grid-cols-[1fr_1fr_1fr_auto]"
        >
            <div class="grid gap-1">
                <Label for="currency">Currency</Label>
                <Input
                    id="currency"
                    name="currency"
                    maxlength="3"
                    placeholder="USD"
                    class="uppercase"
                    required
                />
                <InputError :message="errors.currency" />
            </div>
            <div class="grid gap-1">
                <Label for="rate">1 unit = ? {{ companyCurrency }}</Label>
                <Input
                    id="rate"
                    name="rate"
                    inputmode="decimal"
                    placeholder="85.50"
                    required
                />
                <InputError :message="errors.rate" />
            </div>
            <div class="grid gap-1">
                <Label for="effective_from">Effective from</Label>
                <Input
                    id="effective_from"
                    name="effective_from"
                    type="date"
                    :default-value="today"
                    required
                />
                <InputError :message="errors.effective_from" />
            </div>
            <Button :disabled="processing">
                <Spinner v-if="processing" /> Save rate
            </Button>
        </Form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">Currency</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Rate ({{ companyCurrency }})
                        </th>
                        <th class="px-4 py-2 font-medium">Effective from</th>
                        <th v-if="canManage" class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="rates.length === 0">
                        <td
                            colspan="4"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            No rates yet. You only need them if some salaries or
                            bands are not in {{ companyCurrency }}.
                        </td>
                    </tr>
                    <tr v-for="r in rates" :key="r.id">
                        <td class="px-4 py-2 font-medium">{{ r.currency }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ formatNumber(r.rate, 6) }}
                        </td>
                        <td class="px-4 py-2">
                            {{ formatDate(r.effective_from) }}
                            <Badge
                                v-if="r.in_use"
                                variant="secondary"
                                class="ml-1"
                                >In use</Badge
                            >
                        </td>
                        <td v-if="canManage" class="px-2 py-2 text-right">
                            <Button
                                variant="ghost"
                                size="icon"
                                title="Delete"
                                @click="remove(r)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
