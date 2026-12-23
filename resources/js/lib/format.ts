import { router, usePage } from '@inertiajs/vue3';

/**
 * Money, numbers and dates in the company's chosen format (Company settings),
 * never the browser's, so everyone in a company sees the same thing:
 * en-US 8,113,655 · Apr 1, 2027 — en-GB 8,113,655 · 1 Apr 2027 —
 * en-IN 81,13,655 · 1 Apr 2027 — fr-CA 8 113 655 · 1 avr. 2027.
 */
const FALLBACK = 'en-GB';
let current: string | undefined;

function tenantLocale(props: unknown): string | undefined {
    const auth = (props as { auth?: { tenant?: { locale?: string } | null } })
        ?.auth;

    return auth?.tenant?.locale;
}

/** Keep the locale in step with the page the user is on. */
export function initializeLocale(): void {
    router.on('navigate', (event) => {
        current = tenantLocale((event as CustomEvent).detail?.page?.props);
    });
}

export function locale(): string {
    if (current === undefined) {
        current = tenantLocale(usePage().props);
    }

    return current ?? FALLBACK;
}

const cache = new Map<string, Intl.NumberFormat | Intl.DateTimeFormat>();

function numberFormat(key: string, options: Intl.NumberFormatOptions) {
    const id = `${locale()}|n|${key}`;
    let f = cache.get(id) as Intl.NumberFormat | undefined;
    if (!f) {
        f = new Intl.NumberFormat(locale(), options);
        cache.set(id, f);
    }

    return f;
}

function dateFormat(key: string, options: Intl.DateTimeFormatOptions) {
    const id = `${locale()}|d|${key}`;
    let f = cache.get(id) as Intl.DateTimeFormat | undefined;
    if (!f) {
        f = new Intl.DateTimeFormat(locale(), options);
        cache.set(id, f);
    }

    return f;
}

/** 8113655 + "USD" → "$8,113,655" (whole units). */
export function formatMoney(
    amount: string | number | null | undefined,
    currency: string,
): string {
    if (amount === null || amount === undefined || amount === '') {
        return '—';
    }

    try {
        return numberFormat(`cur-${currency}`, {
            style: 'currency',
            currency,
            maximumFractionDigits: 0,
        }).format(Number(amount));
    } catch {
        return `${currency} ${amount}`;
    }
}

/** Short money for chart axes: 140000 + "USD" → "$140K" (India: "₹1.4L"). */
export function formatMoneyShort(
    amount: string | number,
    currency: string,
): string {
    try {
        return numberFormat(`short-${currency}`, {
            style: 'currency',
            currency,
            notation: 'compact',
            maximumFractionDigits: 1,
        }).format(Number(amount));
    } catch {
        return `${currency} ${amount}`;
    }
}

/** Plain number with grouping: 1234567 → "1,234,567". */
export function formatNumber(
    value: string | number | null | undefined,
    maxDecimals = 2,
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return numberFormat(`num-${maxDecimals}`, {
        maximumFractionDigits: maxDecimals,
    }).format(Number(value));
}

/**
 * A date-only value ("2027-04-01") is read as that calendar day wherever the
 * user is; new Date("2027-04-01") would be midnight UTC and can show the
 * day before in the Americas.
 */
function toDate(value: string): Date {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

    return m
        ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
        : new Date(value);
}

/** "2027-04-01" → "Apr 1, 2027" (US) or "1 Apr 2027" (UK). */
export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const d = toDate(value);

    return Number.isNaN(d.getTime())
        ? value
        : dateFormat('date', { dateStyle: 'medium' }).format(d);
}

/** A moment, in the user's own time: "Apr 1, 2027, 3:05 PM". */
export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const d = new Date(value);

    return Number.isNaN(d.getTime())
        ? value
        : dateFormat('datetime', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(d);
}
