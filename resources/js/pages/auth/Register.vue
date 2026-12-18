<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';
import type { CountryOption } from '@/types';

const props = defineProps<{
    passwordRules: string;
    countries: CountryOption[];
    currencies: string[];
}>();

defineOptions({
    layout: {
        title: 'Create your company account',
        description: 'Set up your company and your admin login',
    },
});

const country = ref(props.countries[0]?.code ?? 'US');
const currency = ref(props.countries[0]?.currency ?? 'USD');
const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const timezone = ref(
    browserTimezone || (props.countries[0]?.timezone ?? 'UTC'),
);

// Changing the country pre-selects its currency (still editable).
watch(country, (code) => {
    const selected = props.countries.find((c) => c.code === code);

    if (selected) {
        currency.value = selected.currency;
    }
});
</script>

<template>
    <Head title="Register" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="company_name">Company name</Label>
                <Input
                    id="company_name"
                    type="text"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="organization"
                    name="company_name"
                    placeholder="Acme Inc."
                />
                <InputError :message="errors.company_name" />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="grid gap-2">
                    <Label for="country_code">Country</Label>
                    <NativeSelect
                        id="country_code"
                        v-model="country"
                        name="country_code"
                        :tabindex="2"
                        required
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
                    <Label for="default_currency">Currency</Label>
                    <NativeSelect
                        id="default_currency"
                        v-model="currency"
                        name="default_currency"
                        :tabindex="3"
                        required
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

            <input type="hidden" name="timezone" :value="timezone" />
            <InputError :message="errors.timezone" />

            <Separator />

            <div class="grid gap-2">
                <Label for="name">Your name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    :tabindex="4"
                    autocomplete="name"
                    name="name"
                    placeholder="Full name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Work email</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="5"
                    autocomplete="email"
                    name="email"
                    placeholder="you@company.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="6"
                    autocomplete="new-password"
                    name="password"
                    placeholder="Password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="7"
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder="Confirm password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                tabindex="8"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Create company account
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink
                :href="login()"
                class="underline underline-offset-4"
                :tabindex="9"
                >Log in</TextLink
            >
        </div>
        <p class="text-center text-xs text-muted-foreground">
            Joining an existing company? Ask your administrator for an
            invitation.
        </p>
    </Form>
</template>
