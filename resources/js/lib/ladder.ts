/** The career ladder sent by the server (App\Domain\Compensation\CareerLadder). */
export type LadderRow = {
    grade_id: number;
    code: string;
    name: string;
    min: string;
    mid: string;
    max: string;
    peer_count: number;
    /** Null when nobody else is in the grade, or too few to show without revealing pay. */
    peer_median: string | null;
    /** Empty unless the viewer may see other people's salaries. */
    peers: { initials: string; salary: string }[];
};

export type Ladder = {
    currency: string;
    salary: string | null;
    grade_id: number | null;
    country: string | null;
    show_people: boolean;
    min_peers: number;
    rows: LadderRow[];
    reason: string | null;
};

export type RangeFit = 'below' | 'inside' | 'above';

/** Where a salary falls against a grade's range. */
export function rangeFit(salary: number, row: LadderRow): RangeFit {
    if (salary < Number(row.min)) {
        return 'below';
    }

    return salary > Number(row.max) ? 'above' : 'inside';
}

/** Salary ÷ the middle of the range, e.g. 0.96. */
export function compaRatio(salary: number, row: LadderRow): number | null {
    const mid = Number(row.mid);

    return mid > 0 ? salary / mid : null;
}

/** % above (+) or below (−) the median of the others in the grade. */
export function vsPeers(salary: number, row: LadderRow): number | null {
    const median = row.peer_median === null ? 0 : Number(row.peer_median);

    return median > 0 ? ((salary - median) / median) * 100 : null;
}

export function initialsOf(name: string): string {
    const parts = name.trim().split(/\s+/);

    return (
        (parts[0]?.[0] ?? '') +
        (parts.length > 1 ? (parts.at(-1)?.[0] ?? '') : '')
    ).toUpperCase();
}

/** Round axis steps: 1, 2, 2.5 or 5 × 10ⁿ, for about `count` ticks. */
export function niceTicks(lo: number, hi: number, count = 4): number[] {
    const raw = (hi - lo) / Math.max(1, count);
    if (!(raw > 0)) {
        return [lo];
    }
    const power = 10 ** Math.floor(Math.log10(raw));
    const step =
        [1, 2, 2.5, 5, 10].map((m) => m * power).find((s) => s >= raw) ??
        10 * power;
    const ticks: number[] = [];
    for (let t = Math.ceil(lo / step) * step; t <= hi; t += step) {
        ticks.push(t);
    }

    return ticks;
}
