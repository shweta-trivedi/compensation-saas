<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import CompanyController from '@/actions/App/Http/Controllers/Settings/CompanyController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/company';
import type { CountryOption } from '@/types';

const props = defineProps<{
    company: {
        name: string;
        country_code: string;
        default_currency: string;
        timezone: string;
        status: string;
        trial_ends_at: string | null;
    };
    countries: CountryOption[];
    currencies: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Company settings', href: edit() }],
    },
});

const country = ref(props.company.country_code);
const currency = ref(props.company.default_currency);
</script>

<template>
    <Head title="Company settings" />

    <h1 class="sr-only">Company settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Company"
            description="Your company's details and defaults"
        />

        <div class="flex items-center gap-2 text-sm text-muted-foreground">
            Plan status:
            <Badge variant="secondary">{{ company.status }}</Badge>
            <span v-if="company.trial_ends_at"
                >· trial ends {{ company.trial_ends_at }}</span
            >
        </div>

        <Form
            v-bind="CompanyController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Company name</Label>
                <Input
                    id="name"
                    name="name"
                    :default-value="company.name"
                    required
                    autocomplete="organization"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="grid gap-2">
                    <Label for="country_code">Country</Label>
                    <NativeSelect
                        id="country_code"
                        v-model="country"
                        name="country_code"
                    >
                        <option
                            v-for="c in countries"
                            :key="c.code"
                            :value="c.code"
                        >
                            {{ c.name }}
                        </option>
                    </NativeSelect>
                    <InputError :message="errors.country_code" />
                </div>

                <div class="grid gap-2">
                    <Label for="default_currency">Default currency</Label>
                    <NativeSelect
                        id="default_currency"
                        v-model="currency"
                        name="default_currency"
                    >
                        <option
                            v-for="cur in currencies"
                            :key="cur"
                            :value="cur"
                        >
                            {{ cur }}
                        </option>
                    </NativeSelect>
                    <InputError :message="errors.default_currency" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="timezone">Timezone</Label>
                <Input
                    id="timezone"
                    name="timezone"
                    :default-value="company.timezone"
                    required
                    placeholder="e.g. Europe/London"
                />
                <InputError :message="errors.timezone" />
            </div>

            <Button :disabled="processing" data-test="update-company-button"
                >Save</Button
            >
        </Form>
    </div>
</template>
