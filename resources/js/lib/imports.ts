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

// Kept for older imports; the company's format lives in lib/format.
export { formatDateTime, formatMoney } from '@/lib/format';
