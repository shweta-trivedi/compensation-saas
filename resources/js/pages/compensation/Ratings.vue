<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Check, Pencil, Trash2, X } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { alias, destroy, index, move, store, update } from '@/routes/ratings';

type Rating = {
    id: number;
    label: string;
    aliases: string[];
    employees: number;
};

const props = defineProps<{
    ratings: Rating[];
    unmatched: { text: string; count: number }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Rating scale', href: index() }] },
});

const errors = computed(() => usePage().props.errors as Record<string, string>);

const editing = ref<number | null>(null);
const draft = reactive({ label: '', aliases: '' });

function startEdit(r: Rating): void {
    editing.value = r.id;
    draft.label = r.label;
    draft.aliases = r.aliases.join(', ');
}

function saveEdit(r: Rating): void {
    router.put(update.url(r.id), draft, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function remove(r: Rating): void {
    if (confirm(`Delete the rating “${r.label}”?`)) {
        router.delete(destroy.url(r.id), { preserveScroll: true });
    }
}

const pick = reactive<Record<string, string>>({});
function addAlias(text: string): void {
    const id = pick[text];
    if (id) {
        router.post(alias.url(Number(id)), { text }, { preserveScroll: true });
    }
}

const hasRatings = computed(() => props.ratings.length > 0);
</script>

<template>
    <Head title="Rating scale" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            title="Rating scale"
            description="Your performance ratings from best to lowest. They are the rows of every merit grid. Imported ratings are matched by name or by any of the other spellings (aliases)."
        />

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="w-10 px-4 py-2 font-medium">#</th>
                        <th class="px-4 py-2 font-medium">Rating</th>
                        <th class="px-4 py-2 font-medium">Also matches</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Employees
                        </th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="!hasRatings">
                        <td
                            colspan="5"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            No ratings yet. Add your scale below, best rating
                            first.
                        </td>
                    </tr>
                    <tr v-for="(r, i) in ratings" :key="r.id">
                        <td class="px-4 py-2 text-muted-foreground">
                            {{ i + 1 }}
                        </td>
                        <template v-if="editing === r.id">
                            <td class="px-4 py-2">
                                <Input v-model="draft.label" />
                                <InputError :message="errors.label" />
                            </td>
                            <td class="px-4 py-2">
                                <Input
                                    v-model="draft.aliases"
                                    placeholder="Comma-separated"
                                />
                                <InputError :message="errors.aliases" />
                            </td>
                        </template>
                        <template v-else>
                            <td class="px-4 py-2 font-medium">
                                {{ r.label }}
                            </td>
                            <td class="px-4 py-2 text-muted-foreground">
                                {{ r.aliases.join(', ') || '—' }}
                            </td>
                        </template>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ r.employees }}
                        </td>
                        <td class="px-2 py-2 text-right whitespace-nowrap">
                            <template v-if="editing === r.id">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Save"
                                    @click="saveEdit(r)"
                                >
                                    <Check class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Cancel"
                                    @click="editing = null"
                                >
                                    <X class="size-4" />
                                </Button>
                            </template>
                            <template v-else>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Move up"
                                    :disabled="i === 0"
                                    @click="
                                        router.post(
                                            move.url(r.id),
                                            { direction: 'up' },
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    <ArrowUp class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Move down"
                                    :disabled="i === ratings.length - 1"
                                    @click="
                                        router.post(
                                            move.url(r.id),
                                            { direction: 'down' },
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    <ArrowDown class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Edit"
                                    @click="startEdit(r)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="Delete"
                                    @click="remove(r)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <InputError :message="errors.rating" />

        <Form
            v-bind="store.form()"
            v-slot="{ errors: formErrors, processing }"
            :options="{ preserveScroll: true }"
            reset-on-success
            class="grid items-end gap-3 rounded-lg border p-4 md:grid-cols-[1fr_2fr_auto]"
        >
            <div class="grid gap-1">
                <Label for="label">New rating</Label>
                <Input
                    id="label"
                    name="label"
                    placeholder="Exceeds expectations"
                    required
                />
                <InputError :message="formErrors.label" />
            </div>
            <div class="grid gap-1">
                <Label for="aliases">Also matches (optional)</Label>
                <Input
                    id="aliases"
                    name="aliases"
                    placeholder="Exceeds, 4, EE"
                />
                <InputError :message="formErrors.aliases" />
            </div>
            <Button :disabled="processing">
                <Spinner v-if="processing" /> Add
            </Button>
        </Form>

        <div v-if="unmatched.length" class="rounded-lg border">
            <p class="border-b px-4 py-2 text-sm font-medium">
                Imported ratings that don't match the scale
            </p>
            <p class="px-4 pt-3 text-sm text-muted-foreground">
                These employees get no merit guideline until their rating
                matches. Pick which rating each one means.
            </p>
            <table class="mt-2 w-full text-sm">
                <tbody class="divide-y">
                    <tr v-for="u in unmatched" :key="u.text">
                        <td class="px-4 py-2 font-medium">“{{ u.text }}”</td>
                        <td
                            class="px-4 py-2 text-right text-muted-foreground tabular-nums"
                        >
                            {{ u.count }} employees
                        </td>
                        <td class="w-64 px-4 py-2">
                            <NativeSelect
                                v-model="pick[u.text]"
                                :disabled="!hasRatings"
                            >
                                <option value="">Means…</option>
                                <option
                                    v-for="r in ratings"
                                    :key="r.id"
                                    :value="String(r.id)"
                                >
                                    {{ r.label }}
                                </option>
                            </NativeSelect>
                        </td>
                        <td class="px-2 py-2 text-right">
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="!pick[u.text]"
                                @click="addAlias(u.text)"
                            >
                                Match
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
