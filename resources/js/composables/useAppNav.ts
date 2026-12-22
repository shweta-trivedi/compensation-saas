import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Building2,
    CalendarRange,
    ChartNoAxesColumn,
    ClipboardCheck,
    ClipboardList,
    Coins,
    FileUp,
    Home,
    Settings2,
    Star,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { useCan } from '@/composables/useCan';
import { dashboard } from '@/routes';
import { index as bandsIndex } from '@/routes/bands';
import { edit as companyEdit } from '@/routes/company';
import { index as cyclesIndex } from '@/routes/cycles';
import { index as employeesIndex } from '@/routes/employees';
import { index as importsIndex } from '@/routes/imports';
import { index as organizationIndex } from '@/routes/organization';
import { index as ratesIndex } from '@/routes/rates';
import { index as ratingsIndex } from '@/routes/ratings';
import { index as usersIndex } from '@/routes/users';
import { index as worksheetIndex } from '@/routes/worksheet';

type Href = NonNullable<InertiaLinkProps['href']>;

export type TopNavLink = {
    title: string;
    href: Href;
    icon: LucideIcon;
    description?: string;
};

/** A top-bar entry: a single link, or a menu of links. */
export type TopNavEntry =
    | ({ kind: 'link' } & TopNavLink)
    | { kind: 'menu'; title: string; icon: LucideIcon; items: TopNavLink[] };

/** Which kind of user this is, from what they may do. */
export type Persona = 'admin' | 'hr' | 'finance' | 'manager' | 'viewer';

/**
 * The top-bar menu for the signed-in user. Each kind of user gets a short menu of
 * what they actually do, rather than one long menu with items hidden.
 */
export function useAppNav() {
    const can = useCan();

    const persona = computed<Persona>(() => {
        if (can('company.manage')) {
            return 'admin';
        }
        if (can('cycles.manage')) {
            return 'hr';
        }
        if (can('cycles.approve-finance')) {
            return 'finance';
        }
        if (can('worksheets.edit-own-team')) {
            return 'manager';
        }

        return 'viewer';
    });

    const entries = computed<TopNavEntry[]>(() => {
        const home: TopNavEntry = {
            kind: 'link',
            title: 'Home',
            href: dashboard(),
            icon: Home,
        };
        const people: TopNavLink[] = [
            ...(can('employees.view')
                ? [
                      {
                          title: 'Employees',
                          href: employeesIndex(),
                          icon: UserRound,
                          description: 'Everyone, with jobs and managers',
                      },
                      {
                          title: 'Organization',
                          href: organizationIndex(),
                          icon: Building2,
                          description: 'Departments, locations and grades',
                      },
                  ]
                : []),
            ...(can('employees.import')
                ? [
                      {
                          title: 'Imports',
                          href: importsIndex(),
                          icon: FileUp,
                          description: 'Load employees from a spreadsheet',
                      },
                  ]
                : []),
        ];
        const payRanges: TopNavLink[] = can('salaries.view')
            ? [
                  {
                      title: 'Salary bands',
                      href: bandsIndex(),
                      icon: ChartNoAxesColumn,
                      description: 'Min, mid and max pay per grade',
                  },
                  {
                      title: 'Exchange rates',
                      href: ratesIndex(),
                      icon: Coins,
                      description: 'Rates into the company currency',
                  },
              ]
            : [];

        switch (persona.value) {
            case 'manager':
                return [
                    home,
                    {
                        kind: 'link',
                        title: 'Pay review',
                        href: worksheetIndex(),
                        icon: ClipboardList,
                    },
                    ...(people.length
                        ? [
                              {
                                  kind: 'link' as const,
                                  ...people[0],
                                  title: 'People',
                              },
                          ]
                        : []),
                ];
            case 'finance':
                return [
                    home,
                    {
                        kind: 'link',
                        title: 'Approvals',
                        href: worksheetIndex(),
                        icon: ClipboardCheck,
                    },
                    ...(payRanges.length
                        ? [
                              {
                                  kind: 'menu' as const,
                                  title: 'Pay ranges',
                                  icon: ChartNoAxesColumn,
                                  items: payRanges,
                              },
                          ]
                        : []),
                ];
            case 'viewer':
                return [home];
            default: {
                const list: TopNavEntry[] = [home];
                if (people.length) {
                    list.push({
                        kind: 'menu',
                        title: 'People',
                        icon: Users,
                        items: people,
                    });
                }
                list.push({
                    kind: 'menu',
                    title: 'Pay setup',
                    icon: ChartNoAxesColumn,
                    items: [
                        ...payRanges,
                        {
                            title: 'Rating scale',
                            href: ratingsIndex(),
                            icon: Star,
                            description: 'Performance ratings and spellings',
                        },
                    ],
                });
                list.push({
                    kind: 'menu',
                    title: 'Reviews',
                    icon: CalendarRange,
                    items: [
                        {
                            title: 'Review cycles',
                            href: cyclesIndex(),
                            icon: CalendarRange,
                            description: 'Budgets, merit grid, scenarios',
                        },
                        {
                            title: 'Worksheets',
                            href: worksheetIndex(),
                            icon: ClipboardList,
                            description: 'Plan and approve raises',
                        },
                    ],
                });
                const admin: TopNavLink[] = [
                    ...(can('users.view')
                        ? [
                              {
                                  title: 'Users',
                                  href: usersIndex(),
                                  icon: Users,
                                  description: 'Invite people and set roles',
                              },
                          ]
                        : []),
                    ...(can('company.manage')
                        ? [
                              {
                                  title: 'Company settings',
                                  href: companyEdit(),
                                  icon: Settings2,
                                  description:
                                      'Currency, number and date format',
                              },
                          ]
                        : []),
                ];
                if (admin.length) {
                    list.push({
                        kind: 'menu',
                        title: 'Admin',
                        icon: Settings2,
                        items: admin,
                    });
                }

                return list;
            }
        }
    });

    return { persona, entries };
}
