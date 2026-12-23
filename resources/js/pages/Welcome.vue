<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    ArrowDown,
    ArrowRight,
    BadgeCheck,
    Brain,
    Building2,
    Calculator,
    CheckCircle2,
    ClipboardCheck,
    FileSpreadsheet,
    Globe2,
    Grid3x3,
    History,
    KeyRound,
    LineChart,
    Lock,
    Menu,
    EyeOff,
    MapPinned,
    Upload,
    Settings2,
    PenLine,
    CircleCheckBig,
    X,
    PlugZap,
    Scale,
    Sparkles,
    TrendingUp,
    UserCog,
    Users,
    Wallet,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dashboard, login, register } from '@/routes';

const page = usePage();
const appName = (page.props.name as string) || 'Compensation SaaS';
const year = new Date().getFullYear();

// Shown short, under the two spotlight features (budget scenarios and worksheets).
const features = [
    {
        icon: Scale,
        title: 'Salary ranges & compa-ratio',
        text: 'Ranges per grade and country. See who is below, inside or above.',
    },
    {
        icon: Grid3x3,
        title: 'A merit grid that explains itself',
        text: 'Suggested raises by rating and range position, in plain words.',
    },
    {
        icon: TrendingUp,
        title: 'Career ladder & promotion preview',
        text: 'See where a promotion lands in the new grade before you approve it.',
    },
    {
        icon: BadgeCheck,
        title: 'Approvals that flow',
        text: 'First approver, Finance and HR in order, every step recorded.',
    },
    {
        icon: FileSpreadsheet,
        title: 'Excel in, Excel out',
        text: 'Import from any spreadsheet with checks; managers can plan offline.',
    },
    {
        icon: Globe2,
        title: 'Any currency, local formats',
        text: 'US, UK, Canada, Australia or India number and date formats.',
    },
];

const steps = [
    {
        icon: Upload,
        title: 'Load your people',
        text: 'Upload a spreadsheet or HR export. Every problem is shown before anything is saved.',
    },
    {
        icon: Settings2,
        title: 'Set the rules',
        text: 'Ranges, ratings, budget and merit grid. Try scenarios and keep the best.',
    },
    {
        icon: PenLine,
        title: 'Managers plan',
        text: 'Each manager gets a worksheet for their team with guidelines and a live budget.',
    },
    {
        icon: CircleCheckBig,
        title: 'Approve and close',
        text: 'Finance and HR approve; closing writes the new salaries to pay history.',
    },
];

const roles = [
    {
        icon: UserCog,
        title: 'HR & Compensation',
        text: 'Pay rules, cycles, scenarios, final approval and a full audit trail.',
    },
    {
        icon: Users,
        title: 'Managers',
        text: 'A simple worksheet for their own team. No spreadsheets to chase.',
    },
    {
        icon: Wallet,
        title: 'Finance',
        text: 'Budgets in the company currency, scenario costs and a Finance approval step.',
    },
    {
        icon: LineChart,
        title: 'Leadership',
        text: 'Progress and budget totals at a glance, without seeing individual pay.',
    },
    {
        icon: Building2,
        title: 'Company admins',
        text: 'Invite people, set roles, choose currency and number format.',
    },
];

// Security in plain words: `short` for the strip under the hero, `text` for the section.
const trust = [
    {
        icon: Lock,
        title: 'Your company only',
        short: 'Data is walled off per company.',
        text: "Every record belongs to one company and every screen filters by it automatically, so one company never sees another's data.",
    },
    {
        icon: EyeOff,
        title: 'Pay is need-to-know',
        short: 'Managers see only their own team.',
        text: 'Managers see pay for their own team only, leadership sees totals, and HR sees everything. Roles decide this, not each screen.',
    },
    {
        icon: KeyRound,
        title: 'Strong sign-in',
        short: 'Two-factor and passkeys.',
        text: 'Every user can turn on two-factor authentication or sign in with a passkey.',
    },
    {
        icon: History,
        title: 'Full audit trail',
        short: 'Who changed what, and when.',
        text: 'Every change, submission, approval, send-back and close is recorded with who did it and when.',
    },
];

const soon = [
    {
        icon: Sparkles,
        title: 'AI pay explanations',
        text: 'Why a raise was suggested, in plain words. Numbers always come from your data.',
    },
    {
        icon: Brain,
        title: 'AI promotion readiness',
        text: 'The evidence needed for the next level.',
    },
    {
        icon: MapPinned,
        title: 'Department budget impact',
        text: 'What a promotion does to the yearly department budget.',
    },
    {
        icon: PlugZap,
        title: 'Workday & BambooHR',
        text: 'Ready-made import formats, then live BambooHR sync.',
    },
];

const menuOpen = ref(false);
const mobileLinks = [
    { href: '#features', title: 'Features' },
    { href: '#how', title: 'How it works' },
    { href: '#roles', title: "Who it's for" },
    { href: '#security', title: 'Security' },
];

// Example data for the product preview (clearly labelled on the page).
const previewRows = [
    {
        name: 'A. Sharma',
        pos: 'Q3',
        guide: '4%',
        merit: '4.0%',
        status: 'Approved',
    },
    {
        name: 'P. Nair',
        pos: 'Q1',
        guide: '6%',
        merit: '6.5%',
        status: 'Waiting',
    },
    {
        name: 'V. Singh',
        pos: 'Q2',
        guide: '5%',
        merit: '5.0%',
        status: 'Draft',
    },
];
const previewScenarios = [
    {
        name: '5% for all',
        cost: '$37,200',
        width: '62%',
        bar: '53%',
        over: false,
    },
    {
        name: '7% for all',
        cost: '$51,600',
        width: '86%',
        bar: '74%',
        over: false,
    },
    {
        name: '10% + promos',
        cost: '$68,400',
        width: '100%',
        bar: '98%',
        over: true,
    },
];
const statusClass: Record<string, string> = {
    Approved: 'bg-success-soft text-success',
    Waiting: 'bg-secondary text-primary',
    Draft: 'bg-gold-soft text-gold-ink',
};
</script>

<template>
    <Head title="Smarter compensation decisions. Fairer outcomes." />

    <div class="min-h-screen bg-background text-foreground">
        <!-- Navigation -->
        <header
            class="sticky top-0 z-30 border-b border-white/10 bg-navy/95 text-white backdrop-blur"
        >
            <nav
                class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 md:px-6"
                aria-label="Main"
            >
                <Link href="/" class="flex items-center gap-2.5 font-semibold">
                    <span
                        class="flex size-8 items-center justify-center rounded-xl bg-gold-sheen text-[#142b4a] shadow-gold"
                    >
                        <AppLogoIcon class="size-4.5 fill-current" />
                    </span>
                    {{ appName }}
                </Link>
                <div
                    class="hidden items-center gap-7 text-sm text-white/75 md:flex"
                >
                    <a href="#features" class="hover:text-white">Features</a>
                    <a href="#how" class="hover:text-white">How it works</a>
                    <a href="#roles" class="hover:text-white">Who it's for</a>
                    <a href="#security" class="hover:text-white">Security</a>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        v-if="$page.props.auth.user"
                        :href="dashboard()"
                        class="rounded-lg border border-white/30 px-4 py-2 text-sm font-semibold text-white hover:bg-white/10"
                    >
                        Open dashboard
                    </Link>
                    <template v-else>
                        <Link
                            :href="login()"
                            class="rounded-lg px-3 py-2 text-sm text-white/85 hover:text-white"
                        >
                            Log in
                        </Link>
                        <Link
                            :href="register()"
                            class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-navy hover:bg-[#c9a42f]"
                        >
                            Start free trial
                        </Link>
                    </template>
                    <button
                        type="button"
                        class="rounded-lg p-2 text-white hover:bg-white/10 md:hidden"
                        :aria-expanded="menuOpen"
                        aria-controls="mobile-menu"
                        :aria-label="menuOpen ? 'Close menu' : 'Open menu'"
                        @click="menuOpen = !menuOpen"
                    >
                        <X v-if="menuOpen" class="size-5" />
                        <Menu v-else class="size-5" />
                    </button>
                </div>
            </nav>
            <div
                v-if="menuOpen"
                id="mobile-menu"
                class="border-t border-white/10 px-4 pb-4 md:hidden"
            >
                <a
                    v-for="l in mobileLinks"
                    :key="l.href"
                    :href="l.href"
                    class="block rounded-lg px-3 py-3 text-white/85 hover:bg-white/10 hover:text-white"
                    @click="menuOpen = false"
                    >{{ l.title }}</a
                >
            </div>
        </header>

        <main>
            <!-- Hero -->
            <section class="relative overflow-hidden bg-hero text-white">
                <div
                    class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 md:px-6 lg:grid-cols-[1.05fr_1fr] lg:py-24"
                >
                    <div>
                        <p
                            class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-white/12 px-3 py-1 text-xs font-semibold tracking-wide text-white shadow-sm"
                        >
                            <Sparkles class="size-3.5 text-gold" />
                            For HR, Finance and managers at growing companies
                        </p>
                        <h1
                            class="mt-6 text-4xl leading-tight font-bold tracking-tight md:text-5xl lg:text-6xl"
                        >
                            Smarter compensation decisions.
                            <span class="text-sunrise">Fairer outcomes.</span>
                        </h1>
                        <p class="mt-5 max-w-xl text-lg text-white/75">
                            Plan salary reviews, manage merit budgets and
                            streamline approvals in one secure platform, built
                            for growing teams that have outgrown spreadsheets.
                        </p>
                        <div class="mt-8 flex flex-wrap gap-3">
                            <Link
                                :href="register()"
                                class="inline-flex items-center gap-2 rounded-xl bg-gold px-6 py-3 font-semibold text-navy shadow-gold hover:bg-[#c9a42f]"
                            >
                                Start your 14-day free trial
                                <ArrowRight class="size-4" />
                            </Link>
                            <a
                                href="#how"
                                class="inline-flex items-center gap-2 rounded-xl border border-white/25 px-6 py-3 font-medium text-white hover:bg-white/10"
                            >
                                See how it works
                            </a>
                        </div>
                        <p class="mt-3 text-sm text-white/75">
                            14 days free. No credit card needed.
                        </p>
                        <ul
                            class="mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm text-white/75"
                        >
                            <li class="flex items-center gap-2">
                                <CheckCircle2 class="size-4 text-gold" />
                                Managers see only their own team
                            </li>
                            <li class="flex items-center gap-2">
                                <CheckCircle2 class="size-4 text-gold" />
                                Import from Excel in minutes
                            </li>
                            <li class="flex items-center gap-2">
                                <CheckCircle2 class="size-4 text-gold" /> Any
                                currency
                            </li>
                        </ul>
                    </div>

                    <!-- Product preview (example data) -->
                    <figure
                        class="relative rounded-3xl border border-white/10 bg-white/5 p-3 shadow-2xl backdrop-blur"
                    >
                        <div
                            class="rounded-2xl bg-card p-5 text-foreground shadow-card"
                        >
                            <div class="flex items-center justify-between">
                                <p class="font-semibold">
                                    Annual review · Engineering
                                </p>
                                <span
                                    class="rounded-full bg-gold-soft px-2.5 py-0.5 text-xs font-semibold text-gold-ink"
                                    >Example data</span
                                >
                            </div>
                            <div class="mt-4">
                                <div
                                    class="flex justify-between text-xs text-muted-foreground"
                                >
                                    <span>Merit budget</span>
                                    <span>$42,600 of $60,000</span>
                                </div>
                                <div
                                    class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full w-[71%] rounded-full bg-brand"
                                    ></div>
                                </div>
                            </div>
                            <table class="mt-4 w-full text-sm">
                                <thead>
                                    <tr
                                        class="text-left text-[0.7rem] tracking-wider text-muted-foreground uppercase"
                                    >
                                        <th class="pb-2 font-medium">
                                            Employee
                                        </th>
                                        <th class="pb-2 font-medium">Range</th>
                                        <th class="pb-2 font-medium">
                                            Guideline
                                        </th>
                                        <th class="pb-2 font-medium">Merit</th>
                                        <th class="pb-2 font-medium">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/70">
                                    <tr v-for="r in previewRows" :key="r.name">
                                        <td class="py-2 font-medium">
                                            {{ r.name }}
                                        </td>
                                        <td class="py-2 text-muted-foreground">
                                            {{ r.pos }}
                                        </td>
                                        <td class="py-2">
                                            <span
                                                class="rounded-md bg-secondary px-1.5 py-0.5 text-xs font-semibold text-primary"
                                                >{{ r.guide }}</span
                                            >
                                        </td>
                                        <td class="py-2 font-semibold">
                                            {{ r.merit }}
                                        </td>
                                        <td class="py-2">
                                            <span
                                                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                                :class="statusClass[r.status]"
                                                >{{ r.status }}</span
                                            >
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div
                            class="mt-3 rounded-2xl bg-card p-4 text-foreground shadow-card"
                        >
                            <p
                                class="flex justify-between text-xs font-semibold text-muted-foreground"
                            >
                                <span>Scenarios vs the $60,000 budget</span>
                                <span>Example data</span>
                            </p>
                            <ul class="mt-2 grid gap-3 sm:grid-cols-3">
                                <li
                                    v-for="s in previewScenarios"
                                    :key="s.name"
                                    class="text-xs"
                                >
                                    <span
                                        class="flex flex-wrap justify-between gap-x-2"
                                    >
                                        <span
                                            >{{ s.name }}
                                            <b class="tabular-nums">{{
                                                s.cost
                                            }}</b></span
                                        >
                                        <span
                                            class="font-semibold"
                                            :class="
                                                s.over
                                                    ? 'text-warning'
                                                    : 'text-success'
                                            "
                                            >{{
                                                s.over ? 'over' : 'within'
                                            }}</span
                                        >
                                    </span>
                                    <span
                                        class="mt-1 block h-1.5 rounded-full bg-muted"
                                    >
                                        <span
                                            class="block h-full rounded-full bg-brand"
                                            :style="{ width: s.width }"
                                        ></span>
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </figure>
                </div>
            </section>

            <!-- Trust strip: security up front -->
            <section class="border-b border-border/70 bg-card">
                <div
                    class="mx-auto grid max-w-7xl gap-5 px-4 py-8 sm:grid-cols-2 md:px-6 lg:grid-cols-4"
                >
                    <div v-for="t in trust" :key="t.title" class="flex gap-3">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-navy text-gold"
                        >
                            <component :is="t.icon" class="size-4" />
                        </span>
                        <p class="text-sm">
                            <strong class="block">{{ t.title }}</strong>
                            <span class="text-muted-foreground">{{
                                t.short
                            }}</span>
                        </p>
                    </div>
                </div>
            </section>

            <!-- Features -->
            <section
                id="features"
                class="mx-auto max-w-7xl scroll-mt-20 px-4 py-20 md:px-6"
            >
                <div class="max-w-2xl">
                    <p
                        class="text-sm font-semibold tracking-wider text-primary uppercase"
                    >
                        Available today
                    </p>
                    <h2
                        class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                    >
                        Everything a pay review needs, nothing it doesn't
                    </h2>
                </div>

                <!-- The two features with the most practical value, with a look at the screen -->
                <div class="mt-10 grid gap-5 lg:grid-cols-2">
                    <article
                        class="flex flex-col rounded-2xl border border-border/70 bg-card p-6 shadow-card"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-11 items-center justify-center rounded-xl bg-navy text-gold"
                            >
                                <Calculator class="size-5" />
                            </span>
                            <h3 class="text-xl font-semibold">
                                Budget scenarios
                            </h3>
                        </div>
                        <p class="mt-3 text-muted-foreground">
                            Price a 5%, 7% or rating-based round, with
                            promotions, against your budget before anyone sees a
                            number. Turn the winner into the merit grid in one
                            click.
                        </p>
                        <div
                            class="mt-5 rounded-xl border border-border/70 bg-background p-4"
                            role="img"
                            aria-label="Example of the scenario comparison: 5% and 7% within budget, 10% with promotions over budget"
                        >
                            <div
                                class="mb-3 flex justify-between text-xs text-muted-foreground"
                            >
                                <span class="font-semibold"
                                    >Total cost vs budget</span
                                >
                                <span>Example data</span>
                            </div>
                            <div
                                v-for="s in previewScenarios"
                                :key="s.name"
                                class="mb-2.5 grid grid-cols-[6.5rem_1fr_4rem] items-center gap-3 text-xs"
                            >
                                <span class="font-medium">{{ s.name }}</span>
                                <span
                                    class="relative h-3 rounded-full bg-muted"
                                >
                                    <span
                                        class="absolute inset-y-0 left-0 rounded-full bg-brand"
                                        :style="{ width: s.bar }"
                                    ></span>
                                    <span
                                        class="absolute -inset-y-1 left-[86%] w-0.5 bg-navy dark:bg-foreground"
                                    ></span>
                                </span>
                                <span
                                    class="text-right font-semibold"
                                    :class="
                                        s.over ? 'text-warning' : 'text-success'
                                    "
                                    >{{ s.over ? 'Over' : 'Within' }}</span
                                >
                            </div>
                            <p class="text-[0.7rem] text-muted-foreground">
                                Dark line = budget
                            </p>
                        </div>
                    </article>

                    <article
                        class="flex flex-col rounded-2xl border border-border/70 bg-card p-6 shadow-card"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-11 items-center justify-center rounded-xl bg-navy text-gold"
                            >
                                <ClipboardCheck class="size-5" />
                            </span>
                            <h3 class="text-xl font-semibold">
                                Manager worksheets
                            </h3>
                        </div>
                        <p class="mt-3 text-muted-foreground">
                            Each manager plans only their own team: one click
                            applies the guideline, the budget bar moves as they
                            type, and policy breaks ask for a reason.
                        </p>
                        <div
                            class="mt-5 rounded-xl border border-border/70 bg-background p-4 text-xs"
                            role="img"
                            aria-label="Example of a manager worksheet with three people and a team budget bar"
                        >
                            <div
                                class="mb-1 flex justify-between text-muted-foreground"
                            >
                                <span class="font-semibold"
                                    >Team budget: $42,600 of $60,000</span
                                >
                                <span>Example data</span>
                            </div>
                            <div class="mb-3 h-2 rounded-full bg-muted">
                                <div
                                    class="h-full w-[71%] rounded-full bg-brand"
                                ></div>
                            </div>
                            <div
                                v-for="r in previewRows"
                                :key="r.name"
                                class="grid grid-cols-[1fr_auto_auto_auto] items-center gap-3 border-t border-border/70 py-2"
                            >
                                <span class="font-medium">{{ r.name }}</span>
                                <span
                                    class="rounded-md bg-secondary px-1.5 py-0.5 font-semibold text-primary"
                                    >{{ r.guide }}</span
                                >
                                <span class="w-10 text-right font-semibold">{{
                                    r.merit
                                }}</span>
                                <span
                                    class="w-20 rounded-full px-2 py-0.5 text-center font-semibold"
                                    :class="statusClass[r.status]"
                                    >{{ r.status }}</span
                                >
                            </div>
                        </div>
                    </article>
                </div>

                <!-- Everything else, short -->
                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="f in features"
                        :key="f.title"
                        class="flex gap-4 rounded-2xl border border-border/70 bg-card p-5 shadow-card"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-secondary text-primary"
                        >
                            <component :is="f.icon" class="size-5" />
                        </span>
                        <div>
                            <h3 class="font-semibold">{{ f.title }}</h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ f.text }}
                            </p>
                        </div>
                    </article>
                </div>

                <div class="mt-10 text-center">
                    <a
                        href="#how"
                        class="inline-flex items-center gap-2 rounded-xl border border-border bg-card px-6 py-3 font-semibold text-navy shadow-card hover:border-gold hover:bg-gold-soft dark:text-foreground"
                    >
                        See how it works
                        <ArrowDown class="size-4" />
                    </a>
                </div>
            </section>

            <!-- How it works -->
            <section id="how" class="scroll-mt-20 bg-navy text-white">
                <div class="mx-auto max-w-7xl px-4 py-20 md:px-6">
                    <p
                        class="text-sm font-semibold tracking-wider text-gold uppercase"
                    >
                        How it works
                    </p>
                    <h2
                        class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                    >
                        From spreadsheet to signed-off raises in four steps
                    </h2>
                    <ol
                        class="relative mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4"
                    >
                        <!-- progress line joining the steps -->
                        <span
                            class="pointer-events-none absolute top-5 right-[12%] left-[12%] hidden h-0.5 bg-gradient-to-r from-gold via-gold/60 to-gold/20 lg:block"
                            aria-hidden="true"
                        ></span>
                        <li
                            v-for="(s, i) in steps"
                            :key="s.title"
                            class="relative flex flex-col items-start lg:items-center lg:text-center"
                        >
                            <span
                                class="relative z-10 flex size-10 items-center justify-center rounded-full bg-gold text-lg font-bold text-navy ring-4 ring-navy"
                                >{{ i + 1 }}</span
                            >
                            <div
                                class="mt-4 w-full flex-1 rounded-2xl border border-white/10 bg-white/5 p-5"
                            >
                                <component
                                    :is="s.icon"
                                    class="size-6 text-gold lg:mx-auto"
                                />
                                <h3 class="mt-3 text-lg font-semibold">
                                    {{ s.title }}
                                </h3>
                                <p class="mt-2 text-sm text-white/75">
                                    {{ s.text }}
                                </p>
                            </div>
                        </li>
                    </ol>
                    <div
                        class="mt-12 flex flex-wrap items-center justify-center gap-4"
                    >
                        <Link
                            :href="register()"
                            class="inline-flex items-center gap-2 rounded-xl bg-gold px-6 py-3 font-semibold text-navy hover:bg-[#c9a42f]"
                        >
                            Start your free trial
                            <ArrowRight class="size-4" />
                        </Link>
                        <span class="text-sm text-white/75"
                            >14 days free · No credit card needed</span
                        >
                    </div>
                </div>
            </section>

            <!-- Who it's for -->
            <section
                id="roles"
                class="mx-auto max-w-7xl scroll-mt-20 px-4 py-20 md:px-6"
            >
                <div class="max-w-2xl">
                    <p
                        class="text-sm font-semibold tracking-wider text-primary uppercase"
                    >
                        Who it's for
                    </p>
                    <h2
                        class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                    >
                        Everyone sees what they need, and only that
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        Built for growing companies that have outgrown
                        spreadsheets. Six built-in roles keep pay private:
                        managers see their own team, leadership sees totals, HR
                        sees everything.
                    </p>
                </div>
                <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-5">
                    <article
                        v-for="r in roles"
                        :key="r.title"
                        class="rounded-2xl border border-border/70 bg-card p-5 shadow-card"
                    >
                        <component :is="r.icon" class="size-6 text-primary" />
                        <h3 class="mt-3 font-semibold">{{ r.title }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            {{ r.text }}
                        </p>
                    </article>
                </div>
            </section>

            <!-- Security, in plain words -->
            <section
                id="security"
                class="scroll-mt-20 border-y border-border/70 bg-card"
            >
                <div
                    class="mx-auto grid max-w-7xl gap-10 px-4 py-20 md:px-6 lg:grid-cols-[1fr_1.4fr]"
                >
                    <div>
                        <p
                            class="text-sm font-semibold tracking-wider text-primary uppercase"
                        >
                            Security
                        </p>
                        <h2
                            class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                        >
                            How we keep pay data private
                        </h2>
                        <p class="mt-3 text-muted-foreground">
                            Salaries are the most sensitive data a company
                            holds. Who can see them is decided by role, not by
                            each screen, and every change is recorded.
                        </p>
                    </div>
                    <div class="grid gap-6 sm:grid-cols-2">
                        <div
                            v-for="t in trust"
                            :key="t.title"
                            class="flex gap-3"
                        >
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-navy text-gold"
                            >
                                <component :is="t.icon" class="size-5" />
                            </span>
                            <div>
                                <h3 class="font-semibold">{{ t.title }}</h3>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ t.text }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Roadmap: compact, clearly not available yet -->
            <section class="mx-auto max-w-7xl px-4 py-16 md:px-6">
                <div
                    class="rounded-2xl border border-dashed border-border bg-card/60 p-6 md:p-8"
                >
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-3"
                    >
                        <h2 class="text-xl font-bold tracking-tight">
                            On the roadmap
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Not available yet. Everything above works today.
                        </p>
                    </div>
                    <ul class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <li v-for="s in soon" :key="s.title" class="flex gap-3">
                            <component
                                :is="s.icon"
                                class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                            />
                            <span class="text-sm">
                                <span
                                    class="flex flex-wrap items-center gap-2 font-semibold"
                                    >{{ s.title }}
                                    <span
                                        class="rounded-full bg-muted px-2 py-0.5 text-[0.65rem] font-semibold text-muted-foreground uppercase"
                                        >Planned</span
                                    ></span
                                >
                                <span class="text-muted-foreground">{{
                                    s.text
                                }}</span>
                            </span>
                        </li>
                    </ul>
                </div>
            </section>

            <!-- Final call to action -->
            <section class="px-4 pb-20 md:px-6">
                <div
                    class="relative mx-auto max-w-7xl overflow-hidden rounded-3xl bg-hero px-6 py-14 text-center text-white shadow-card md:px-12"
                >
                    <h2 class="text-3xl font-bold tracking-tight md:text-4xl">
                        Run your next pay review
                        <span class="text-sunrise"
                            >without the spreadsheet chaos.</span
                        >
                    </h2>
                    <p class="mx-auto mt-4 max-w-xl text-white/75">
                        Set up your company, import your people and try your
                        first budget scenario today.
                    </p>
                    <Link
                        :href="register()"
                        class="mt-8 inline-flex items-center gap-2 rounded-xl bg-gold px-7 py-3 font-semibold text-navy shadow-gold hover:bg-[#c9a42f]"
                    >
                        Start your 14-day free trial
                        <ArrowRight class="size-4" />
                    </Link>
                    <p class="mt-3 text-sm text-white/75">
                        No credit card needed.
                    </p>
                </div>
            </section>
        </main>

        <footer class="border-t border-border/70 bg-card">
            <div
                class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-8 text-sm text-muted-foreground md:px-6"
            >
                <span class="flex items-center gap-2">
                    <span
                        class="flex size-6 items-center justify-center rounded-lg bg-gold-sheen text-[#142b4a]"
                    >
                        <AppLogoIcon class="size-3.5 fill-current" />
                    </span>
                    © {{ year }} {{ appName }}
                </span>
                <span class="flex gap-5">
                    <a href="#features" class="hover:text-foreground"
                        >Features</a
                    >
                    <a href="#security" class="hover:text-foreground"
                        >Security</a
                    >
                    <Link :href="login()" class="hover:text-foreground"
                        >Log in</Link
                    >
                </span>
            </div>
        </footer>
    </div>
</template>
