export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Tenant = {
    name: string;
    slug: string;
    /** Number and date format, e.g. 'en-US'. */
    locale: string;
};

export type Auth = {
    user: User;
    tenant: Tenant | null;
    role: string | null;
    permissions: string[];
    isSuperAdmin: boolean;
};

export type CountryOption = {
    code: string;
    name: string;
    currency: string;
    timezone: string;
};

export type RoleOption = {
    value: string;
    label: string;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
