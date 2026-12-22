<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import { formatDateTime } from '@/lib/format';
import { computed } from 'vue';
import InvitationController from '@/actions/App/Http/Controllers/Settings/InvitationController';
import UsersController from '@/actions/App/Http/Controllers/Settings/UsersController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/users';
import type { RoleOption } from '@/types';

type CompanyUser = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    status: 'active' | 'disabled';
    email_verified: boolean;
    last_login_at: string | null;
    is_me: boolean;
};

type PendingInvitation = {
    id: number;
    email: string;
    role: string;
    invited_by: string | null;
    expires_at: string;
    expired: boolean;
};

const props = defineProps<{
    users: CompanyUser[];
    invitations: PendingInvitation[];
    roles: RoleOption[];
    can: { invite: boolean; manage: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Users', href: index() }],
    },
});

const page = usePage();
const actionError = computed(
    () =>
        (page.props.errors as Record<string, string | undefined>).role ??
        (page.props.errors as Record<string, string | undefined>).status,
);

const roleLabel = (value: string | null): string =>
    props.roles.find((r) => r.value === value)?.label ?? '—';

const formatDate = (iso: string | null): string =>
    iso ? formatDateTime(iso) : 'Never';

function changeRole(user: CompanyUser, role: string) {
    router.patch(
        UsersController.updateRole.url({ user: user.id }),
        { role },
        { preserveScroll: true },
    );
}

function toggleStatus(user: CompanyUser) {
    const status = user.status === 'active' ? 'disabled' : 'active';

    if (
        status === 'disabled' &&
        !confirm(`Disable ${user.name}? They will be logged out immediately.`)
    ) {
        return;
    }

    router.patch(
        UsersController.updateStatus.url({ user: user.id }),
        { status },
        { preserveScroll: true },
    );
}

function revoke(invitation: PendingInvitation) {
    if (!confirm(`Revoke the invitation for ${invitation.email}?`)) {
        return;
    }

    router.delete(
        InvitationController.destroy.url({ invitation: invitation.id }),
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Users" />

    <h1 class="sr-only">Users</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Users"
            description="People in your company and what they can do"
        />

        <Alert v-if="actionError" variant="destructive">
            <AlertDescription>{{ actionError }}</AlertDescription>
        </Alert>

        <div class="divide-y rounded-lg border">
            <div
                v-for="user in users"
                :key="user.id"
                class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                :data-test="`user-row-${user.id}`"
            >
                <div class="min-w-0">
                    <div class="flex items-center gap-2 font-medium">
                        <span class="truncate">{{ user.name }}</span>
                        <Badge v-if="user.is_me" variant="outline">You</Badge>
                        <Badge
                            v-if="user.status === 'disabled'"
                            variant="destructive"
                            >Disabled</Badge
                        >
                    </div>
                    <div class="truncate text-sm text-muted-foreground">
                        {{ user.email }} · last login
                        {{ formatDate(user.last_login_at) }}
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <NativeSelect
                        v-if="can.manage && !user.is_me"
                        class="w-52"
                        :model-value="user.role ?? ''"
                        :aria-label="`Role for ${user.name}`"
                        @update:model-value="(v) => v && changeRole(user, v)"
                    >
                        <option
                            v-for="role in roles"
                            :key="role.value"
                            :value="role.value"
                        >
                            {{ role.label }}
                        </option>
                    </NativeSelect>
                    <Badge v-else variant="secondary">{{
                        roleLabel(user.role)
                    }}</Badge>

                    <Button
                        v-if="can.manage && !user.is_me"
                        variant="outline"
                        size="sm"
                        @click="toggleStatus(user)"
                    >
                        {{ user.status === 'active' ? 'Disable' : 'Enable' }}
                    </Button>
                </div>
            </div>
        </div>
    </div>

    <div v-if="can.invite" class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Invite a user"
            description="They'll get an email link to set their password and join"
        />

        <Form
            v-bind="InvitationController.store.form()"
            :options="{ preserveScroll: true }"
            reset-on-success
            class="grid gap-4 sm:grid-cols-[1fr_13rem_auto] sm:items-end"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="invite-email">Email address</Label>
                <Input
                    id="invite-email"
                    type="email"
                    name="email"
                    required
                    placeholder="colleague@company.com"
                />
                <InputError :message="errors.email" />
            </div>
            <div class="grid gap-2">
                <Label for="invite-role">Role</Label>
                <NativeSelect id="invite-role" name="role" required>
                    <option
                        v-for="role in roles"
                        :key="role.value"
                        :value="role.value"
                    >
                        {{ role.label }}
                    </option>
                </NativeSelect>
                <InputError :message="errors.role" />
            </div>
            <Button
                type="submit"
                :disabled="processing"
                data-test="send-invitation-button"
                >Send invite</Button
            >
        </Form>

        <div v-if="invitations.length" class="space-y-2">
            <h3 class="text-sm font-medium">Pending invitations</h3>
            <div class="divide-y rounded-lg border">
                <div
                    v-for="invitation in invitations"
                    :key="invitation.id"
                    class="flex items-center justify-between gap-3 p-3 text-sm"
                >
                    <div class="min-w-0">
                        <div class="truncate font-medium">
                            {{ invitation.email }}
                        </div>
                        <div class="text-muted-foreground">
                            {{ roleLabel(invitation.role) }}
                            <span v-if="invitation.invited_by">
                                · invited by {{ invitation.invited_by }}</span
                            >
                            ·
                            <span
                                :class="{
                                    'text-destructive': invitation.expired,
                                }"
                            >
                                {{ invitation.expired ? 'expired' : 'expires' }}
                                {{ formatDate(invitation.expires_at) }}
                            </span>
                        </div>
                    </div>
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="revoke(invitation)"
                        >Revoke</Button
                    >
                </div>
            </div>
        </div>
    </div>
</template>
