import type { ImportStatus } from '@/types';

type BadgeVariant = 'default' | 'secondary' | 'destructive' | 'outline';

export function statusVariant(status: ImportStatus): BadgeVariant {
    switch (status) {
        case 'completed':
            return 'default';
        case 'failed':
            return 'destructive';
        case 'cancelled':
            return 'outline';
        default:
            return 'secondary';
    }
}

export const formatDateTime = (iso: string | null): string =>
    iso ? new Date(iso).toLocaleString() : '—';

export function formatMoney(amount: string, currency: string): string {
    try {
        return new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency,
            maximumFractionDigits: 0,
        }).format(Number(amount));
    } catch {
        return `${currency} ${amount}`;
    }
}
