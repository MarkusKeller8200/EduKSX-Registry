import type { NavGroup, NavLink } from '@eduksx/ui';
import { visibleAdminNav } from '@/lib/admin-nav';

/**
 * Menüs der Seitenleiste (#165, EDX-UI:menue, KONZEPT-BAUSTEINE §2.17a). Ein Eintrag erscheint nur mit dem Recht, das
 * auch die Route verlangt (routes/web.php); geprüft wird das Recht, nie der Rollenname. Farben nur aus Tokens.
 */
type Can = Record<string, boolean> | undefined;

const has = (can: Can, ...rechte: string[]): boolean =>
    rechte.every((recht) => can?.[recht] === true);

/** Seitenleiste der Verwaltung Sek und der Administration: ein Modul, ein Menü. */
export function sekNav(can: Can): NavGroup[] {
    const groups: NavGroup[] = [];

    const transition = (
        [
            has(can, 'transition_rounds.read') && {
                id: 'vorbereitung',
                label: 'Vorbereitung und Planung',
                href: '/verwaltung/einschulungen',
            },
            has(can, 'organizations.write') && {
                id: 'schulen',
                label: 'Schulen erfassen',
                href: '/verwaltung/schulen',
            },
            // Route liegt unter /admin: auch «Administration öffnen» nötig
            has(can, 'administration.access', 'statistics.read') && {
                id: 'statistik',
                label: 'Statistik',
                href: '/admin/statistik',
            },
        ] as (NavLink | false)[]
    ).filter((item): item is NavLink => item !== false);
    if (transition.length > 0) {
        groups.push({
            id: 'uebertritt',
            label: 'Übertritt',
            color: 'var(--chart-1)',
            items: transition,
        });
    }

    if (has(can, 'career_events.read')) {
        const career: NavLink[] = [
            {
                id: 'schullaufbahn',
                label: 'Übersicht',
                href: '/verwaltung/schullaufbahn',
            },
        ];
        if (has(can, 'transition_rounds.admin', 'career_events.write')) {
            career.push({
                id: 'uebernahme',
                label: 'Übernahme aus der Einschulung',
                href: '/verwaltung/schullaufbahn/uebernahme',
            });
        }
        groups.push({
            id: 'schullaufbahn-gruppe',
            label: 'Schullaufbahn',
            color: 'var(--chart-2)',
            items: career,
        });
    }

    if (has(can, 'escola_transfers.write')) {
        groups.push({
            id: 'escola',
            label: 'Escola',
            color: 'var(--chart-3)',
            href: '/verwaltung/escola',
        });
    }

    if (has(can, 'administration.access')) {
        groups.push({
            id: 'administration',
            label: 'Administration',
            // neutrale Gruppe (KONZEPT-BAUSTEINE §2.17a)
            color: 'var(--sidebar-border)',
            items: visibleAdminNav(can).map((item) => {
                const children = item.children ?? [];
                // Nur eine erlaubte Unterseite: direkt dorthin (z. B. «Einstellungen» nur mit system.read)
                const href =
                    children.length === 1 ? children[0].href : item.href;

                return {
                    id: `admin:${item.href}`,
                    label: item.label,
                    href: item.ready ? href : undefined,
                    planned: !item.ready,
                    items:
                        children.length > 1
                            ? children.map((child) => ({
                                  id: `admin:${item.href}:${child.href}`,
                                  label: child.label,
                                  href: child.href,
                              }))
                            : undefined,
                };
            }),
        });
    }

    return groups;
}

/** Seitenleiste der Schulverwaltung einer Primarschulgemeinde (#111, #159). */
export function primaryNav(): NavGroup[] {
    return [
        {
            id: 'primar',
            label: 'Schulverwaltung',
            color: 'var(--chart-1)',
            items: [
                { id: 'primar-start', label: 'Übersicht', href: '/primar' },
                {
                    id: 'primar-gemeinde',
                    label: 'Gemeinde',
                    href: '/primar/gemeinde',
                },
            ],
        },
    ];
}

/** Treffer für die aktuelle Seite: Eintrag und Pfad von der Gruppe bis zum Eintrag. */
/**
 * Seiten ohne eigenen Menüeintrag, die fachlich unter einem Eintrag liegen (Pfad und markierter Eintrag, §2.17):
 * Klassen, Kinder und Importe gehören zu «Vorbereitung und Planung».
 */
const ALIASES: Record<string, string[]> = {
    vorbereitung: [
        '/verwaltung/klassen',
        '/verwaltung/kinder',
        '/verwaltung/importe',
    ],
    'primar-start': ['/primar/einschulungen', '/primar/importe'],
};

export type NavMatch = {
    id: string;
    /** Adresse des Eintrags */
    href: string;
    trail: { label: string; href?: string }[];
};

/**
 * Eintrag zur aktuellen Adresse: gleiche Adresse oder der längste Eintrag, unter dem sie liegt
 * (z. B. /verwaltung/einschulungen/… → «Vorbereitung und Planung»).
 */
export function matchNav(groups: NavGroup[], path: string): NavMatch | null {
    let best: (NavMatch & { length: number }) | null = null;
    const consider = (
        id: string,
        href: string | undefined,
        trail: NavMatch['trail'],
    ): void => {
        if (!href) {
            return;
        }
        const hit = path === href || path.startsWith(`${href}/`);
        // bei gleicher Länge gewinnt der tiefere Eintrag (Untereintrag vor seinem Eintrag)
        if (hit && (best === null || href.length >= best.length)) {
            best = {
                id,
                href: trail[trail.length - 1].href ?? href,
                trail,
                length: href.length,
            };
        }
    };
    const walk = (links: NavLink[], trail: NavMatch['trail']): void => {
        for (const link of links) {
            const here = [...trail, { label: link.label, href: link.href }];
            consider(link.id, link.href, here);
            for (const alias of ALIASES[link.id] ?? []) {
                consider(link.id, alias, here);
            }
            if (link.items) {
                walk(link.items, here);
            }
        }
    };
    for (const group of groups) {
        const trail = [{ label: group.label, href: group.href }];
        consider(group.id, group.href, trail);
        walk(group.items ?? [], trail);
    }
    if (best === null) {
        return null;
    }
    const { id, href, trail } = best as NavMatch & { length: number };

    // «Einstellungen › Einstellungen» nur einmal
    return {
        id,
        href,
        trail: trail.filter(
            (step, index) =>
                index === 0 || step.label !== trail[index - 1].label,
        ),
    };
}
