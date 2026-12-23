<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown, Menu, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppNav } from '@/composables/useAppNav';
import type { TopNavEntry } from '@/composables/useAppNav';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { getInitials } from '@/composables/useInitials';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const auth = computed(() => page.props.auth);
const { entries } = useAppNav();
const { isCurrentOrParentUrl } = useCurrentUrl();

const isActive = (entry: TopNavEntry): boolean =>
    entry.kind === 'link'
        ? isCurrentOrParentUrl(entry.href)
        : entry.items.some((i) => isCurrentOrParentUrl(i.href));
</script>

<template>
    <header class="sticky top-0 z-40">
        <div class="bg-navy text-white shadow-[0_1px_0_rgb(0_0_0/0.2)]">
            <div
                class="mx-auto flex h-16 max-w-screen-2xl items-center gap-3 px-4 md:px-6"
            >
                <!-- Mobile menu -->
                <Sheet>
                    <SheetTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="text-white hover:bg-white/10 hover:text-white lg:hidden"
                            aria-label="Open menu"
                        >
                            <Menu class="size-5" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent
                        side="left"
                        class="w-72 bg-navy p-5 text-white"
                    >
                        <SheetTitle class="sr-only">Menu</SheetTitle>
                        <nav class="mt-6 grid gap-4" aria-label="Main">
                            <template v-for="e in entries" :key="e.title">
                                <Link
                                    v-if="e.kind === 'link'"
                                    :href="e.href"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2 font-medium"
                                    :class="
                                        isActive(e)
                                            ? 'bg-white/10 text-gold'
                                            : 'text-white/85'
                                    "
                                >
                                    <component :is="e.icon" class="size-4" />
                                    {{ e.title }}
                                </Link>
                                <div v-else>
                                    <p
                                        class="px-3 text-xs font-semibold tracking-wider text-white/50 uppercase"
                                    >
                                        {{ e.title }}
                                    </p>
                                    <Link
                                        v-for="i in e.items"
                                        :key="i.title"
                                        :href="i.href"
                                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2"
                                        :class="
                                            isCurrentOrParentUrl(i.href)
                                                ? 'bg-white/10 text-gold'
                                                : 'text-white/85'
                                        "
                                    >
                                        <component
                                            :is="i.icon"
                                            class="size-4"
                                        />
                                        {{ i.title }}
                                    </Link>
                                </div>
                            </template>
                        </nav>
                    </SheetContent>
                </Sheet>

                <!-- Brand -->
                <Link
                    :href="dashboard()"
                    class="flex shrink-0 items-center gap-2.5"
                >
                    <span
                        class="flex size-9 items-center justify-center rounded-xl bg-gold text-navy shadow-sm"
                    >
                        <AppLogoIcon class="size-5 fill-current" />
                    </span>
                    <span class="hidden leading-tight sm:block">
                        <span class="block text-sm font-semibold">{{
                            auth.tenant?.name ?? page.props.name
                        }}</span>
                        <span class="block text-[0.7rem] text-white/65">{{
                            page.props.name
                        }}</span>
                    </span>
                </Link>

                <!-- Desktop menu -->
                <nav
                    class="ml-6 hidden h-full items-stretch gap-1 lg:flex"
                    aria-label="Main"
                >
                    <template v-for="e in entries" :key="e.title">
                        <Link
                            v-if="e.kind === 'link'"
                            :href="e.href"
                            class="relative flex items-center gap-2 px-3 text-sm font-medium transition-colors"
                            :class="
                                isActive(e)
                                    ? 'font-semibold text-white'
                                    : 'text-white/75 hover:text-white'
                            "
                            :aria-current="isActive(e) ? 'page' : undefined"
                        >
                            <component :is="e.icon" class="size-4" />
                            {{ e.title }}
                            <span
                                v-if="isActive(e)"
                                class="absolute inset-x-2 bottom-0 h-[3px] rounded-t-full bg-gold"
                            ></span>
                        </Link>
                        <DropdownMenu v-else>
                            <DropdownMenuTrigger as-child>
                                <button
                                    type="button"
                                    class="relative flex items-center gap-2 px-3 text-sm font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-gold"
                                    :class="
                                        isActive(e)
                                            ? 'font-semibold text-white'
                                            : 'text-white/75 hover:text-white'
                                    "
                                >
                                    <component :is="e.icon" class="size-4" />
                                    {{ e.title }}
                                    <ChevronDown class="size-3.5 opacity-70" />
                                    <span
                                        v-if="isActive(e)"
                                        class="absolute inset-x-2 bottom-0 h-[3px] rounded-t-full bg-gold"
                                    ></span>
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                class="w-72 rounded-xl p-2"
                            >
                                <DropdownMenuItem
                                    v-for="i in e.items"
                                    :key="i.title"
                                    as-child
                                    class="cursor-pointer rounded-lg p-2.5"
                                >
                                    <Link
                                        :href="i.href"
                                        class="flex items-start gap-3"
                                    >
                                        <span
                                            class="flex size-8 shrink-0 items-center justify-center rounded-lg"
                                            :class="
                                                isCurrentOrParentUrl(i.href)
                                                    ? 'bg-navy text-gold'
                                                    : 'bg-secondary text-primary'
                                            "
                                        >
                                            <component
                                                :is="i.icon"
                                                class="size-4"
                                            />
                                        </span>
                                        <span>
                                            <span
                                                class="block text-sm font-medium"
                                                >{{ i.title }}</span
                                            >
                                            <span
                                                v-if="i.description"
                                                class="block text-xs text-muted-foreground"
                                                >{{ i.description }}</span
                                            >
                                        </span>
                                    </Link>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </template>
                </nav>

                <!-- Right side -->
                <div class="ml-auto flex items-center gap-2">
                    <a
                        v-if="auth.isSuperAdmin"
                        href="/admin"
                        class="hidden items-center gap-1.5 rounded-lg border border-white/20 px-3 py-1.5 text-xs font-medium text-white/85 hover:bg-white/10 hover:text-white md:flex"
                    >
                        <ShieldCheck class="size-3.5" /> Super Admin
                    </a>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="flex items-center gap-2.5 rounded-full py-1 pr-2 pl-1 outline-none hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-gold"
                            >
                                <Avatar
                                    class="size-8 overflow-hidden rounded-full ring-2 ring-gold"
                                >
                                    <AvatarImage
                                        v-if="auth.user.avatar"
                                        :src="auth.user.avatar"
                                        :alt="auth.user.name"
                                    />
                                    <AvatarFallback
                                        class="bg-white text-xs font-semibold text-navy"
                                    >
                                        {{ getInitials(auth.user.name) }}
                                    </AvatarFallback>
                                </Avatar>
                                <span
                                    class="hidden text-left leading-tight md:block"
                                >
                                    <span class="block text-sm font-medium">{{
                                        auth.user.name
                                    }}</span>
                                    <span
                                        v-if="auth.role"
                                        class="block text-[0.7rem] text-white/65"
                                        >{{ auth.role }}</span
                                    >
                                </span>
                                <ChevronDown
                                    class="hidden size-3.5 opacity-70 md:block"
                                />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-60">
                            <UserMenuContent :user="auth.user" />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>

        <!-- Where you are -->
        <div
            v-if="breadcrumbs.length && !isCurrentOrParentUrl(dashboard())"
            class="border-b border-border/70 bg-card/90 backdrop-blur"
        >
            <div
                class="mx-auto flex h-11 max-w-screen-2xl items-center px-4 text-sm md:px-6"
            >
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </div>
        </div>
    </header>
</template>
