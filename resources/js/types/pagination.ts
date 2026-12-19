export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

/** Laravel's LengthAwarePaginator as Inertia serialises it. */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
};
