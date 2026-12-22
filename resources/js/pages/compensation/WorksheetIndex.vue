<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatDate } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import { index, show } from '@/routes/worksheet';

defineProps<{
    cycles: {
        id: number;
        name: string;
        effective_date: string;
        counts: Record<string, number>;
    }[];
    linked: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Worksheet', href: index() }] },
});

const viewLabel: Record<string, string> = {
    team: 'in your team',
    approvals: 'to approve',
    all: 'in total',
};
</script>

<template>
    <Head title="Worksheet" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            title="Worksheet"
            description="Enter salary increases for your team and approve the ones sent to you."
        />

        <div
            v-if="!cycles.length"
            class="rounded-lg border border-dashed p-8 text-center text-sm"
        >
            <p class="font-medium">Nothing to do right now</p>
            <p class="mt-1 text-muted-foreground">
                There is no open review cycle with people for you.
                <template v-if="!linked"
                    >Your login is not linked to an employee record: ask HR to
                    make sure your email in the employee data is the same as
                    your login email.</template
                >
            </p>
        </div>

        <div v-else class="divide-y rounded-lg border">
            <Link
                v-for="c in cycles"
                :key="c.id"
                :href="show(c.id)"
                class="flex items-center justify-between gap-4 px-4 py-3 hover:bg-muted/30"
            >
                <div>
                    <p class="font-medium">{{ c.name }}</p>
                    <p class="text-sm text-muted-foreground">
                        Effective {{ formatDate(c.effective_date) }}
                    </p>
                </div>
                <p class="text-right text-sm text-muted-foreground">
                    <span
                        v-for="(count, view) in c.counts"
                        :key="view"
                        class="block"
                        >{{ count }} {{ viewLabel[view] ?? view }}</span
                    >
                </p>
            </Link>
        </div>
    </div>
</template>
