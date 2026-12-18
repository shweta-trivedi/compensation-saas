<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AcceptInvitationController from '@/actions/App/Http/Controllers/AcceptInvitationController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';

defineProps<{
    token: string;
    invitation: { email: string; company: string; role: string } | null;
    error: string | null;
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Join your team',
        description: 'Set your name and password to accept the invitation',
    },
});
</script>

<template>
    <Head title="Accept invitation" />

    <div v-if="!invitation" class="flex flex-col gap-6">
        <Alert variant="destructive">
            <AlertTitle>Invitation not available</AlertTitle>
            <AlertDescription>{{ error }}</AlertDescription>
        </Alert>
        <div class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink :href="login()" class="underline underline-offset-4"
                >Log in</TextLink
            >
        </div>
    </div>

    <Form
        v-else
        v-bind="AcceptInvitationController.store.form({ token })"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="rounded-lg border bg-muted/40 p-4 text-sm">
            You're joining <strong>{{ invitation.company }}</strong> as
            <strong>{{ invitation.role }}</strong>.
        </div>

        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    :default-value="invitation.email"
                    disabled
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="name">Your name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    v-focus
                    autocomplete="name"
                    name="name"
                    placeholder="Full name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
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
                :disabled="processing"
                data-test="accept-invitation-button"
            >
                <Spinner v-if="processing" />
                Join {{ invitation.company }}
            </Button>
        </div>
    </Form>
</template>
