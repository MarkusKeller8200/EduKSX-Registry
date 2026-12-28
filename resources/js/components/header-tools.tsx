import { router, usePage } from '@inertiajs/react';
// EDX-UI:suche EDX-UI:erscheinungsbild EDX-UI:ansicht EDX-UI:entwicklermodus EDX-UI:geraetevorschau
import {
    APPEARANCE_COMMAND,
    APPEARANCE_DEFAULTS,
    APPEARANCE_STYLES,
    APPEARANCE_THEMES,
    AppearanceButton,
    ColorSchemeToggle,
    CommandPaletteButton,
    ContrastToggle,
    useColorScheme,
    useContrast,
    ViewAlignToggle,
} from '@eduksx/ui';
import {
    DeveloperMode,
    developerModeCommands,
    DevicePreview,
} from '@eduksx/ui/experimental';
import type {
    Appearance,
    CommandItem,
    NavGroup,
    NavLink,
    ThemeOption,
    ViewWidth,
} from '@eduksx/ui';
import { useMemo } from 'react';
import ViewWidthTabs from '@/components/view-width-tabs';
import type { SharedProps } from '@/types/shared';

/** Eine Seite für die Suche: Titel, Adresse und optional der Bereich als Zusatz rechts. */
export type SearchPage = { label: string; href: string; hint?: string };

/**
 * Werkzeuge rechts in der Kopfzeile, in jedem Layout gleich (EduKSX-UI KONZEPT-OBERFLAECHE §2.1, §3.1; KONZEPT-DESIGN
 * §6): zuerst die Suche (Lupe, `Ctrl/⌘ K`, `/`, DS23), dann Ansicht und Vollbild (DS15, nur ab Tablet), daneben die
 * Ausrichtung der Seite (DS37, nur wenn im Erscheinungsbild «Ausrichtung in der Kopfzeile zeigen» an ist), Farbschema
 * (DS16), Kontrast (DS19) und das Fenster «Erscheinungsbild» mit Stil, Modul-Symbolen, Theme, Dichte, Animationen und
 * Transparenz (DS20–DS22). Angeboten sind alle Stile, Vorgabe ist «Klassisch» (#545).
 *
 * Alle Wahlen liegen nur im Browser (`localStorage`, feste Werte, kein Cookie, ohne Personenbezug – Datenschutz-Auflage
 * 96). Farbschema und Kontrast hält diese Komponente, damit Umschalter und Befehle der Suche denselben Zustand sehen.
 *
 * Die Suche findet nur Seiten, die die Person ohnehin im Menü sieht, und die gemeinsamen Befehle; sie sucht nicht in
 * Datensätzen (Kinder, Personen). Eine Suche in Datensätzen braucht eine eigene Prüfung des Datenschutzes.
 *
 * Mit dem Recht `system.develop` kommt der Entwicklermodus dazu (#537): Er zeigt, welche Bausteine aus `@eduksx/ui` die
 * Seite nutzt, und liest nur deren Namen. Die Wahl liegt in `sessionStorage` (`eduksx:ui-bausteine`).
 */
export default function HeaderTools({
    pages = [],
    view,
    onViewChange,
    sideNav = false,
}: {
    /** Seiten, die die Person sehen darf (Menü des Layouts) */
    pages?: SearchPage[];
    /** Ansicht; ohne Wert kein Umschalter (z. B. wenn das Layout keinen hat) */
    view?: ViewWidth;
    onViewChange?: (view: ViewWidth) => void;
    /** Layout mit Seitenleiste: «Automatisch» heisst dort links (nur für den Hinweis am Umschalter) */
    sideNav?: boolean;
}) {
    const [scheme, setScheme] = useColorScheme();
    const [kontrast, setKontrast] = useContrast();
    const { defaults, themes } = useSchoolAppearance();
    const developer = useDeveloper();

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
            ...developerModeCommands(developer),
        ],
        [pages, kontrast, setScheme, setKontrast, developer],
    );

    return (
        <>
            <CommandPaletteButton items={items} />
            {view && onViewChange ? (
                <>
                    <ViewWidthTabs
                        value={view}
                        onChange={onViewChange}
                        className="hidden sm:inline-flex"
                    />
                    {/* erscheint erst, wenn die Person es im Erscheinungsbild einschaltet (KONZEPT-TOKENS 4.3a) */}
                    <ViewAlignToggle
                        sideNav={sideNav}
                        className="hidden sm:inline-flex"
                    />
                </>
            ) : null}
            <ColorSchemeToggle value={scheme} onChange={setScheme} />
            <ContrastToggle value={kontrast} onChange={setKontrast} />
            <AppearanceButton
                defaults={defaults}
                themes={themes}
                styles={APPEARANCE_STYLES}
                defaultsLabel={`Vorgabe der Schule: ${themes.find((t) => t.key === defaults.theme)?.name ?? 'EduKSX - Orange'}, Klassisch, Normal.`}
            />
            <DeveloperMode allowed={developer} />
        </>
    );
}

/** Entwicklermodus und Gerätevorschau (#537, #550): Der Server gibt das Recht nur auf dev und test, nie in Produktion. */
function useDeveloper(): boolean {
    return usePage<SharedProps>().props.auth?.can['system.develop'] === true;
}

/**
 * Gerätevorschau für Entwickler (#550): zeigt die aktuelle Seite als Handy oder Tablet, mit derselben Freigabe wie der
 * Entwicklermodus. Steht neben dem Modulnamen (`brandActions` von `AppHeader`) bzw. in der Pfad-Leiste. Die Wahl liegt in
 * `sessionStorage` (`eduksx:geraetevorschau`), nur feste Werte.
 */
export function DeveloperPreview() {
    return <DevicePreview allowed={useDeveloper()} />;
}

/**
 * Vorgabe und wählbare Themes der Schule (#251, Administration › Einstellungen › Erscheinungsbild). Ohne Angabe gilt der
 * Standard von `@eduksx/ui` (Orange, alle Themes). Unbekannte Schlüssel fallen weg.
 */
function useSchoolAppearance(): {
    defaults: Appearance;
    themes: ThemeOption[];
} {
    const appearance = usePage<SharedProps>().props.appearance;

    return useMemo(() => {
        const allowed = appearance?.themes ?? [];
        const themes = APPEARANCE_THEMES.filter(
            (theme) => allowed.length === 0 || allowed.includes(theme.key),
        );
        const theme = themes.some((t) => t.key === appearance?.theme)
            ? (appearance?.theme as string)
            : APPEARANCE_DEFAULTS.theme;

        return {
            defaults: { ...APPEARANCE_DEFAULTS, theme },
            themes: themes.length > 0 ? themes : APPEARANCE_THEMES,
        };
    }, [appearance]);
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
    { label: 'Versionen', href: '/versionen' },
    { label: 'Datenschutz', href: '/datenschutz' },
    { label: 'Rechtliches', href: '/rechtliches' },
    { label: 'Impressum', href: '/impressum' },
    { label: 'API', href: '/api/docs' },
    { label: 'Entwickler', href: '/entwickler' },
    { label: 'KI-Hinweise', href: '/ki-hinweise' },
];
