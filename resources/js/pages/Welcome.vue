<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    BarChart3,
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
    PlugZap,
    Scale,
    ShieldCheck,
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

const features = [
    {
        icon: Scale,
        title: 'Salary ranges & compa-ratio',
        text: 'Ranges per grade and country, in any currency. See instantly who is below, inside or above their range.',
    },
    {
        icon: Grid3x3,
        title: 'Merit grid that explains itself',
        text: 'Suggested raises by rating and position in range, shown as a colour scale. Point at a box to read it in plain words.',
    },
    {
        icon: Calculator,
        title: 'Budget scenarios',
        text: 'Compare 5%, 7%, 10% or rating-based rounds, with promotions, side by side against your budget before you commit.',
    },
    {
        icon: ClipboardCheck,
        title: 'Manager worksheets',
        text: 'Each manager plans only their own team, with one-click guidelines, live budget bars and clear policy warnings.',
    },
    {
        icon: BadgeCheck,
        title: 'Approvals that flow',
        text: 'First approver, Finance and HR in order. Approve in bulk or send back with a reason, all recorded.',
    },
    {
        icon: FileSpreadsheet,
        title: 'Excel in, Excel out',
        text: 'Import employees from any spreadsheet with a preview and row-by-row checks. Managers can plan offline and upload.',
    },
];

const steps = [
    {
        title: 'Load your people',
        text: 'Upload a spreadsheet or HR system export. We match the columns and show every problem before saving.',
    },
    {
        title: 'Set the rules',
        text: 'Salary ranges, rating scale, budget and merit grid. Try budget scenarios and turn the best one into the grid.',
    },
    {
        title: 'Managers plan',
        text: 'Each manager gets a worksheet for their team with suggested raises, budget tracking and policy checks.',
    },
    {
        title: 'Approve and close',
        text: 'Approvals flow to Finance and HR. Closing the cycle writes new salaries to every pay history.',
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

const trust = [
    {
        icon: Lock,
        title: 'Your company only',
        text: 'Every record belongs to one company and is filtered automatically.',
    },
    {
        icon: KeyRound,
        title: 'Strong sign-in',
        text: 'Two-factor authentication and passkeys for every user.',
    },
    {
        icon: History,
        title: 'Full audit trail',
        text: 'Every change, submission, approval and close: who and when.',
    },
    {
        icon: Globe2,
        title: 'Local formats',
        text: 'US, UK, Canada, Australia or India number and date formats; any currency.',
    },
];

const soon = [
    {
        icon: Sparkles,
        title: 'AI pay explanations',
        text: 'Why a raise was suggested and where the person sits in their range, in plain words. Numbers always come from your data.',
    },
    {
        icon: Brain,
        title: 'AI promotion readiness',
        text: 'The evidence needed for the next level, missing skills, and what a manager should justify.',
    },
    {
        icon: TrendingUp,
        title: 'Promotion budget impact',
        text: 'See what approving a promotion does to the annual department budget before you approve it.',
    },
    {
        icon: PlugZap,
        title: 'Workday & BambooHR',
        text: 'Ready-made import formats for their exports, then live BambooHR sync.',
    },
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
    { name: '5% for everyone', width: '62%', over: false },
    { name: '7% for everyone', width: '86%', over: false },
    { name: '10% + promotions', width: '100%', over: true },
];
const statusClass: Record<string, string> = {
    Approved: 'bg-success-soft text-success',
    Waiting: 'bg-secondary text-primary',
    Draft: 'bg-gold-soft text-gold-ink',
};
</script>

<template>
    <Head title="Fair pay decisions, made with confidence" />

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
                    <a href="#roles" class="hover:text-white">For your team</a>
                    <a href="#security" class="hover:text-white">Security</a>
                </div>
                <div class="flex items-center gap-2">
                    <Link
                        v-if="$page.props.auth.user"
                        :href="dashboard()"
                        class="rounded-lg bg-gold-sheen px-4 py-2 text-sm font-semibold text-[#142b4a] shadow-gold hover:brightness-105"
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
                            class="rounded-lg bg-gold-sheen px-4 py-2 text-sm font-semibold text-[#142b4a] shadow-gold hover:brightness-105"
                        >
                            Start free trial
                        </Link>
                    </template>
                </div>
            </nav>
        </header>

        <main>
            <!-- Hero -->
            <section class="relative overflow-hidden bg-hero text-white">
                <div
                    class="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full border border-gold/20"
                    aria-hidden="true"
                ></div>
                <div
                    class="pointer-events-none absolute top-24 -right-8 size-64 rounded-full border border-gold/15"
                    aria-hidden="true"
                ></div>
                <div
                    class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 md:px-6 lg:grid-cols-[1.05fr_1fr] lg:py-24"
                >
                    <div>
                        <p
                            class="inline-flex items-center gap-2 rounded-full border border-gold/40 bg-white/5 px-3 py-1 text-xs font-semibold tracking-wide text-gold"
                        >
                            <Sparkles class="size-3.5" />
                            Compensation &amp; promotion intelligence for
                            mid-market companies
                        </p>
                        <h1
                            class="mt-6 text-4xl leading-tight font-bold tracking-tight md:text-5xl lg:text-6xl"
                        >
                            Fair pay decisions,
                            <span class="text-sunrise"
                                >made with confidence.</span
                            >
                        </h1>
                        <p class="mt-5 max-w-xl text-lg text-white/75">
                            A smarter, simpler way to manage employee pay,
                            promotions, budgets and approvals: from salary
                            ranges to the final sign-off, in one place.
                        </p>
                        <div class="mt-8 flex flex-wrap gap-3">
                            <Link
                                :href="register()"
                                class="inline-flex items-center gap-2 rounded-xl bg-gold-sheen px-6 py-3 font-semibold text-[#142b4a] shadow-gold hover:brightness-105"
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
                        <ul
                            class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-white/70"
                        >
                            <li class="flex items-center gap-2">
                                <CheckCircle2 class="size-4 text-gold" /> No
                                credit card needed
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
                            class="absolute -bottom-8 -left-6 hidden w-64 rounded-2xl bg-card p-4 text-foreground shadow-2xl sm:block"
                        >
                            <p
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                Scenarios vs budget
                            </p>
                            <ul class="mt-2 grid gap-2">
                                <li
                                    v-for="s in previewScenarios"
                                    :key="s.name"
                                    class="text-xs"
                                >
                                    <span class="flex justify-between">
                                        <span>{{ s.name }}</span>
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

            <!-- Value strip -->
            <section class="border-b border-border/70 bg-card">
                <div
                    class="mx-auto grid max-w-7xl gap-6 px-4 py-10 md:grid-cols-3 md:px-6"
                >
                    <div class="flex gap-3">
                        <BarChart3
                            class="mt-0.5 size-6 shrink-0 text-primary"
                        />
                        <p>
                            <strong>Know the cost before you decide.</strong>
                            <span class="text-muted-foreground">
                                Every scenario is priced against your
                                budget.</span
                            >
                        </p>
                    </div>
                    <div class="flex gap-3">
                        <Scale class="mt-0.5 size-6 shrink-0 text-primary" />
                        <p>
                            <strong>Fair and consistent.</strong>
                            <span class="text-muted-foreground">
                                The same rules for every team, with reasons
                                where they differ.</span
                            >
                        </p>
                    </div>
                    <div class="flex gap-3">
                        <ShieldCheck
                            class="mt-0.5 size-6 shrink-0 text-primary"
                        />
                        <p>
                            <strong>Nothing gets lost.</strong>
                            <span class="text-muted-foreground">
                                One place, one history, instead of spreadsheets
                                by email.</span
                            >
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
                        Features
                    </p>
                    <h2
                        class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                    >
                        Everything a pay review needs, nothing it doesn't
                    </h2>
                </div>
                <div class="mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="f in features"
                        :key="f.title"
                        class="group rounded-2xl border border-border/70 bg-card p-6 shadow-card transition hover:-translate-y-1 hover:border-gold/60"
                    >
                        <span
                            class="flex size-11 items-center justify-center rounded-xl bg-navy text-gold shadow-sm"
                        >
                            <component :is="f.icon" class="size-5" />
                        </span>
                        <h3 class="mt-4 text-lg font-semibold">
                            {{ f.title }}
                        </h3>
                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ f.text }}
                        </p>
                    </article>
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
                    <ol class="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                        <li
                            v-for="(s, i) in steps"
                            :key="s.title"
                            class="relative rounded-2xl border border-white/10 bg-white/5 p-6"
                        >
                            <span
                                class="flex size-10 items-center justify-center rounded-full bg-gold-sheen text-lg font-bold text-[#142b4a]"
                                >{{ i + 1 }}</span
                            >
                            <h3 class="mt-4 text-lg font-semibold">
                                {{ s.title }}
                            </h3>
                            <p class="mt-2 text-sm text-white/70">
                                {{ s.text }}
                            </p>
                        </li>
                    </ol>
                </div>
            </section>

            <!-- Roles -->
            <section
                id="roles"
                class="mx-auto max-w-7xl scroll-mt-20 px-4 py-20 md:px-6"
            >
                <div class="max-w-2xl">
                    <p
                        class="text-sm font-semibold tracking-wider text-primary uppercase"
                    >
                        For your whole team
                    </p>
                    <h2
                        class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                    >
                        Everyone sees what they need, and only that
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        Six built-in roles keep pay private: managers see their
                        own team, leadership sees totals, HR sees everything.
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

            <!-- Security & global -->
            <section
                id="security"
                class="scroll-mt-20 border-y border-border/70 bg-card"
            >
                <div class="mx-auto max-w-7xl px-4 py-20 md:px-6">
                    <div class="max-w-2xl">
                        <p
                            class="text-sm font-semibold tracking-wider text-primary uppercase"
                        >
                            Security &amp; global ready
                        </p>
                        <h2
                            class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                        >
                            Built for sensitive data and global teams
                        </h2>
                    </div>
                    <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        <div
                            v-for="t in trust"
                            :key="t.title"
                            class="flex gap-3"
                        >
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-secondary text-primary"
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

            <!-- Coming soon -->
            <section class="mx-auto max-w-7xl px-4 py-20 md:px-6">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-2xl">
                        <p
                            class="text-sm font-semibold tracking-wider text-primary uppercase"
                        >
                            Coming soon
                        </p>
                        <h2
                            class="mt-2 text-3xl font-bold tracking-tight md:text-4xl"
                        >
                            AI that explains, not just calculates
                        </h2>
                        <p class="mt-3 text-muted-foreground">
                            Switched on per company. No names or emails are sent
                            to the AI, and every answer is kept for audit.
                        </p>
                    </div>
                </div>
                <div class="mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-4">
                    <article
                        v-for="s in soon"
                        :key="s.title"
                        class="relative rounded-2xl border border-dashed border-gold/60 bg-gold-soft/40 p-6"
                    >
                        <span
                            class="absolute top-4 right-4 rounded-full bg-gold-soft px-2 py-0.5 text-[0.7rem] font-semibold text-gold-ink"
                            >Coming soon</span
                        >
                        <component :is="s.icon" class="size-6 text-gold-ink" />
                        <h3 class="mt-3 font-semibold">{{ s.title }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            {{ s.text }}
                        </p>
                    </article>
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
                        class="mt-8 inline-flex items-center gap-2 rounded-xl bg-gold-sheen px-7 py-3 font-semibold text-[#142b4a] shadow-gold hover:brightness-105"
                    >
                        Start your 14-day free trial
                        <ArrowRight class="size-4" />
                    </Link>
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
