import type { NavGroup, NavLink } from '@eduksx/ui';
import {
    ArrowRightLeft,
    Building2,
    CalendarRange,
    ChartColumn,
    ClipboardCheck,
    Code,
    FileCheck,
    FileText,
    Gavel,
    Import,
    KeyRound,
    LayoutDashboard,
    List,
    MessageSquareHeart,
    QrCode,
    Route,
    School,
    Send,
    Server,
    Settings,
    SlidersHorizontal,
    UserCheck,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { createElement } from 'react';
import { visibleAdminNav } from '@/lib/admin-nav';

/**
 * Symbol für einen Menüeintrag. Lucide wie in `@eduksx/ui`; sobald EduKSX-UI Menü-Symbole bereitstellt, von dort
 * beziehen (#165). Dekorativ: Name steht als Text bzw. Tooltip daneben.
 */
const icon = (symbol: LucideIcon) =>
    createElement(symbol, { 'aria-hidden': true });

/** Symbole der Administration nach Adresse (Einträge aus `visibleAdminNav`). */
const ADMIN_ICONS: Record<string, LucideIcon> = {
    '/admin': LayoutDashboard,
    '/admin/einstellungen': SlidersHorizontal,
    '/admin/system': Server,
    '/admin/entwickler': Code,
    '/admin/servicekonten': KeyRound,
    '/admin/benutzer': Users,
    '/admin/rollenantraege': UserCheck,
};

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
            // Reihenfolge nach Wunsch Markus (11.12.2026): Statistik, Vorbereitung und Planung, Schulen erfassen.
            // Route liegt unter /admin: auch «Administration öffnen» nötig
            has(can, 'administration.access', 'statistics.read') && {
                id: 'statistik',
                label: 'Statistik',
                href: '/admin/statistik',
                icon: icon(ChartColumn),
            },
            has(can, 'transition_rounds.read') && {
                id: 'vorbereitung',
                label: 'Vorbereitung und Planung',
                href: '/verwaltung/einschulungen',
                icon: icon(CalendarRange),
            },
            has(can, 'organizations.write') && {
                id: 'schulen',
                label: 'Schulen erfassen',
                href: '/verwaltung/schulen',
                icon: icon(School),
            },
        ] as (NavLink | false)[]
    ).filter((item): item is NavLink => item !== false);
    if (transition.length > 0) {
        groups.push({
            id: 'uebertritt',
            label: 'Übertritt',
            icon: icon(ArrowRightLeft),
            color: 'var(--chart-1)',
            items: transition,
        });
    }

    // Zuteilung (#192, Z1 aus #189): die KLP führt ZE1/ZE2, die Sek überwacht (Entscheid D1). Feste Adressen unter
    // /verwaltung/zuteilung leiten auf die laufende Einschulung weiter; ein Eintrag nur mit dem Recht der Zielseite
    // (Auflage 600).
    const allocation = (
        [
            has(can, 'transition_rounds.read') && {
                id: 'zuteilung-uebersicht',
                label: 'Übersicht',
                href: '/verwaltung/zuteilung',
                icon: icon(LayoutDashboard),
            },
            has(can, 'transition_rounds.read', 'placement_decisions.read') && {
                id: 'zuteilung-klassen',
                label: 'Klassen und Kinder',
                href: '/verwaltung/zuteilung/klassen',
                icon: icon(Users),
            },
            has(can, 'transition_rounds.read', 'placement_decisions.read') && {
                id: 'zuteilung-ze1',
                label: 'Zuteilungsentscheid 1',
                href: '/verwaltung/zuteilung/ze1',
                icon: icon(FileCheck),
            },
            has(
                can,
                'transition_rounds.read',
                'second_talks.write',
                'placement_decisions.read_sensitive',
            ) && {
                id: 'zuteilung-ze2',
                label: 'Zuteilungsentscheid 2',
                href: '/verwaltung/zuteilung/ze2',
                icon: icon(FileText),
            },
            // Lehrpersonen der Sek für Zweitgespräche (#216): meldet die Schulleitung
            has(
                can,
                'transition_rounds.read',
                'second_talk_teachers.write',
            ) && {
                id: 'zuteilung-ze2-lehrpersonen',
                label: 'Lehrpersonen für Zweitgespräche',
                href: '/verwaltung/zuteilung/ze2-lehrpersonen',
                icon: icon(UserCheck),
            },
            has(
                can,
                'transition_rounds.read',
                'placement_wishes.write',
                'placement_decisions.read_sensitive',
            ) && {
                id: 'zuteilung-schulpflege',
                label: 'Schulpflege und Rekurs',
                href: '/verwaltung/zuteilung/schulpflege',
                icon: icon(Gavel),
            },
            has(can, 'transition_rounds.read', 'placement_wishes.write') && {
                id: 'zuteilung-wuensche',
                label: 'Zuteilungswünsche',
                href: '/verwaltung/zuteilung/wuensche',
                icon: icon(MessageSquareHeart),
            },
            // Papier zuordnen (#199, Z5): Dokumentcode des Blatts prüfen, «Papier liegt vor» bestätigen
            has(can, 'transition_rounds.read', 'signature_requests.write') && {
                id: 'zuteilung-papier',
                label: 'Papier zuordnen',
                href: '/verwaltung/zuteilung/papier',
                icon: icon(QrCode),
            },
        ] as (NavLink | false)[]
    ).filter((item): item is NavLink => item !== false);
    if (allocation.length > 0) {
        groups.push({
            id: 'zuteilung',
            label: 'Zuteilung',
            icon: icon(ClipboardCheck),
            color: 'var(--chart-4)',
            items: allocation,
        });
    }

    if (has(can, 'career_events.read')) {
        const career: NavLink[] = [
            {
                id: 'schullaufbahn',
                label: 'Übersicht',
                href: '/verwaltung/schullaufbahn',
                icon: icon(List),
            },
        ];
        if (has(can, 'transition_rounds.admin', 'career_events.write')) {
            career.push({
                id: 'uebernahme',
                label: 'Übernahme aus der Einschulung',
                href: '/verwaltung/schullaufbahn/uebernahme',
                icon: icon(Import),
            });
        }
        groups.push({
            id: 'schullaufbahn-gruppe',
            label: 'Schullaufbahn',
            icon: icon(Route),
            color: 'var(--chart-2)',
            items: career,
        });
    }

    if (has(can, 'escola_transfers.write')) {
        groups.push({
            id: 'escola',
            label: 'Escola',
            icon: icon(Send),
            color: 'var(--chart-3)',
            href: '/verwaltung/escola',
        });
    }

    if (has(can, 'administration.access')) {
        groups.push({
            id: 'administration',
            label: 'Administration',
            icon: icon(Settings),
            // Neutrale Gruppe. Abweichung von §2.17a (`--sidebar-border`): damit erreichen die Symbole in der
            // eingeklappten Leiste keine 3:1 (WCAG 1.4.11); Meldung an EduKSX-UI (#165)
            color: 'var(--muted-foreground)',
            items: visibleAdminNav(can).map((item) => {
                const children = item.children ?? [];
                // Nur eine erlaubte Unterseite: direkt dorthin (z. B. «Einstellungen» nur mit system.read)
                const href =
                    children.length === 1 ? children[0].href : item.href;

                return {
                    id: `admin:${item.href}`,
                    label: item.label,
                    icon: icon(ADMIN_ICONS[item.href] ?? Settings),
                    href: item.ready ? href : undefined,
                    planned: !item.ready,
                    items:
                        children.length > 1
                            ? children.map((child) => ({
                                  id: `admin:${item.href}:${child.href}`,
                                  label: child.label,
                                  href: child.href,
                                  icon: icon(
                                      ADMIN_ICONS[child.href] ?? Settings,
                                  ),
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
            icon: icon(School),
            color: 'var(--chart-1)',
            items: [
                {
                    id: 'primar-start',
                    label: 'Übersicht',
                    href: '/primar',
                    icon: icon(LayoutDashboard),
                },
                {
                    id: 'primar-gemeinde',
                    label: 'Gemeinde',
                    href: '/primar/gemeinde',
                    icon: icon(Building2),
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
        '/verwaltung/sek-klassen',
    ],
    'primar-start': ['/primar/einschulungen', '/primar/importe'],
};

/**
 * Seiten einer Einschulung, die unter «Zuteilung» stehen (#192): Adresse mit Einschulungs-ID, darum als Muster. Der
 * Treffer ist länger als «/verwaltung/einschulungen» und gewinnt damit vor «Vorbereitung und Planung».
 */
const ROUND_PAGE = '^/verwaltung/einschulungen/[0-9a-f-]{36}/';
const PATTERN_ALIASES: Record<string, RegExp[]> = {
    'zuteilung-klassen': [new RegExp(`${ROUND_PAGE}(klassen|pruefliste)(/|$)`)],
    'zuteilung-ze1': [new RegExp(`${ROUND_PAGE}pruefstand(/|$)`)],
    'zuteilung-ze2': [new RegExp(`${ROUND_PAGE}ze2(/|$)`)],
    'zuteilung-ze2-lehrpersonen': [
        new RegExp(`${ROUND_PAGE}ze2-lehrpersonen(/|$)`),
    ],
    'zuteilung-wuensche': [new RegExp(`${ROUND_PAGE}rekurse-wuensche(/|$)`)],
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
            for (const pattern of PATTERN_ALIASES[link.id] ?? []) {
                const found = pattern.exec(path);
                if (found) {
                    consider(link.id, found[0].replace(/\/$/, ''), here);
                }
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
