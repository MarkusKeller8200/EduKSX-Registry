import { router } from '@inertiajs/react';
// EDX-UI:suche EDX-UI:erscheinungsbild
import {
    APPEARANCE_COMMAND,
    AppearanceButton,
    ColorSchemeToggle,
    CommandPaletteButton,
    ContrastToggle,
    useColorScheme,
    useContrast,
} from '@eduksx/ui';
import type { CommandItem, NavGroup, NavLink, ViewWidth } from '@eduksx/ui';
import { useMemo } from 'react';
import ViewWidthTabs from '@/components/view-width-tabs';

/** Eine Seite für die Suche: Titel, Adresse und optional der Bereich als Zusatz rechts. */
export type SearchPage = { label: string; href: string; hint?: string };

/**
 * Werkzeuge rechts in der Kopfzeile, in jedem Layout gleich (EduKSX-UI KONZEPT-OBERFLAECHE §2.1, §3.1; KONZEPT-DESIGN
 * §6): zuerst die Suche (Lupe, `Ctrl/⌘ K`, `/`, DS23), dann Ansicht und Vollbild (DS15, nur ab Tablet), Farbschema
 * (DS16), Kontrast (DS19) und das Fenster «Erscheinungsbild» mit Theme, Dichte, Animationen und Transparenz (DS20–DS22).
 *
 * Alle Wahlen liegen nur im Browser (`localStorage`, feste Werte, kein Cookie, ohne Personenbezug – Datenschutz-Auflage
 * 96). Farbschema und Kontrast hält diese Komponente, damit Umschalter und Befehle der Suche denselben Zustand sehen.
 *
 * Die Suche findet nur Seiten, die die Person ohnehin im Menü sieht, und die gemeinsamen Befehle; sie sucht nicht in
 * Datensätzen (Kinder, Personen). Eine Suche in Datensätzen braucht eine eigene Prüfung des Datenschutzes.
 */
export default function HeaderTools({
    pages = [],
    view,
    onViewChange,
}: {
    /** Seiten, die die Person sehen darf (Menü des Layouts) */
    pages?: SearchPage[];
    /** Ansicht; ohne Wert kein Umschalter (z. B. wenn das Layout keinen hat) */
    view?: ViewWidth;
    onViewChange?: (view: ViewWidth) => void;
}) {
    const [scheme, setScheme] = useColorScheme();
    const [kontrast, setKontrast] = useContrast();

    const items = useMemo<CommandItem[]>(
        () => [
            ...pages.map((page, index) => ({
                id: `seite:${page.href}`,
                group: 'Seiten',
                label: page.label,
                hint: page.hint,
                suggested: index < 5,
                onSelect: () => router.visit(page.href),
            })),
            {
                id: 'farbschema:light',
                group: 'Einstellungen',
                label: 'Farbschema: Hell',
                keywords: 'hell light farbe modus',
                onSelect: () => setScheme('light'),
            },
            {
                id: 'farbschema:dark',
                group: 'Einstellungen',
                label: 'Farbschema: Dunkel',
                keywords: 'dunkel dark nacht farbe modus',
                onSelect: () => setScheme('dark'),
            },
            {
                id: 'farbschema:system',
                group: 'Einstellungen',
                label: 'Farbschema: Wie System',
                keywords: 'system automatisch farbe modus',
                onSelect: () => setScheme('system'),
            },
            {
                id: 'kontrast',
                group: 'Einstellungen',
                label: kontrast
                    ? 'Kontrastmodus ausschalten'
                    : 'Kontrastmodus einschalten',
                keywords: 'kontrast hoher sehen barrierefrei',
                onSelect: () => setKontrast(!kontrast),
            },
            APPEARANCE_COMMAND,
        ],
        [pages, kontrast, setScheme, setKontrast],
    );

    return (
        <>
            <CommandPaletteButton items={items} />
            {view && onViewChange ? (
                <ViewWidthTabs
                    value={view}
                    onChange={onViewChange}
                    className="hidden sm:inline-flex"
                />
            ) : null}
            <ColorSchemeToggle value={scheme} onChange={setScheme} />
            <ContrastToggle value={kontrast} onChange={setKontrast} />
            <AppearanceButton />
        </>
    );
}

/** Seiten aus den Menüs der Seitenleiste (bis zur dritten Ebene), ohne geplante und externe Einträge. */
export function pagesFromNav(groups: NavGroup[]): SearchPage[] {
    const pages: SearchPage[] = [];
    const seen = new Set<string>();
    const add = (link: NavLink | NavGroup, hint: string): void => {
        if (
            link.href &&
            !('planned' in link && link.planned) &&
            !('external' in link && link.external) &&
            !seen.has(link.href)
        ) {
            seen.add(link.href);
            pages.push({
                label: link.label,
                href: link.href,
                hint: hint === link.label ? undefined : hint,
            });
        }
        for (const item of link.items ?? []) {
            add(item, link.label);
        }
    };
    for (const group of groups) {
        add(group, group.label);
    }

    return pages;
}

/** Öffentliche Seiten (Startseite, Info, Hilfe): für Layouts ohne Seitenleiste. */
export const PUBLIC_PAGES: SearchPage[] = [
    { label: 'Start', href: '/' },
    { label: 'Informationen zum Übertritt', href: '/info' },
    {
        label: 'Schritte in EduKSX-Registry',
        href: '/info/schritte',
        hint: 'Info',
    },
    { label: 'Informationen für Eltern', href: '/info/eltern', hint: 'Info' },
    {
        label: 'Informationen für Lehrpersonen der Primarschule',
        href: '/info/lehrpersonen',
        hint: 'Info',
    },
    {
        label: 'Informationen für Primarschulverwaltungen',
        href: '/info/primarschulverwaltung',
        hint: 'Info',
    },
    { label: 'Hilfe', href: '/hilfe' },
    { label: 'Rechtliches', href: '/rechtliches' },
];
