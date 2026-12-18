import { usePage } from '@inertiajs/vue3';

/**
 * Check the logged-in user's permissions in the current company, e.g. can('users.view').
 * Only for showing/hiding UI: the server always re-checks.
 */
export function useCan() {
    const page = usePage();

    return (permission: string): boolean =>
        page.props.auth.permissions.includes(permission);
}
