import type { NavGroup, NavLink } from '@eduksx/ui';

/**
 * Sitemap (#238, Regel EduKSX-Architektur#177 S1–S7). Gebaut aus denselben Menüdaten wie die Seitenleiste
 * (`sekNav`, `primaryNav`); von Hand gepflegt wird nur die Liste der Seiten ohne eigenen Menüpunkt (SITEMAP_PAGES).
 * Schnittstelle wie der geplante Baustein `EDX-UI:sitemap` (EduKSX-UI#206): sobald er veröffentlicht ist, kommen Typen
 * und `buildSitemap` von dort.
 *
 * Rechte (S3): Die Menüdaten sind schon nach Recht gefiltert; Seiten unter einem nicht sichtbaren Menüpunkt fallen weg.
 * Neue Seite? Hier eintragen, sonst scheitert tests/Feature/SitemapTest.php.
 */

/** 'menu' = echte Adresse eines Menüpunkts; sonst, wie man hinkommt */
export type SitemapReach = 'menu' | 'link' | 'flow' | 'mail';

export type SitemapPage = {
    /** Adresse mit Platzhaltern wie in routes/web.php, z. B. '/verwaltung/kinder/{student}' */
    path: string;
    label: string;
    reach: SitemapReach;
    /** Weg dorthin, z. B. «Klassen und Kinder › Klasse» */
    via?: string;
    /** Menü-ID der Einstiegsseite, wenn der Weg nicht über den Menüpunkt führt, unter dem die Seite steht */
    entry?: string;
};

/** Letzte Seite mit fester Adresse auf dem Weg zu einer Seite mit Platzhaltern */
export type SitemapEntry = { href: string; label: string };

export type SitemapNode = {
    id: string;
    label: string;
    /** nur bei Adressen ohne Platzhalter */
    href?: string;
    /** nur bei Adressen mit Platzhaltern: Ziel des Links statt `href` */
    entry?: SitemapEntry;
    /** echte Adresse (hinter einer festen Menüadresse bzw. mit Platzhaltern) */
    path?: string;
    reach: SitemapReach;
    via?: string;
    planned?: boolean;
    children: SitemapNode[];
};

export type SitemapSection = {
    id: string;
    label: string;
    description?: string;
    /** Farbe der Menügruppe (Token) */
    color?: string;
    nodes: SitemapNode[];
};

export const SITEMAP_REACH_LABELS: Record<SitemapReach, string> = {
    menu: 'Menü',
    link: 'über Seite',
    flow: 'Ablauf',
    mail: 'Mail/Brief',
};

const ROUND = '/verwaltung/einschulungen/{round}';

/**
 * Seiten ohne eigenen Menüpunkt je Menü-ID (bzw. Menüadresse in der Administration). Einträge mit `reach: 'menu'`
 * nennen nur die echte Adresse hinter einer festen Menüadresse (Weiterleitung auf die laufende Einschulung).
 */
export const SITEMAP_PAGES: Record<string, SitemapPage[]> = {
    // Übertritt
    vorbereitung: [
        {
            path: ROUND,
            label: 'Einschulung (Übersicht, Terminplan, Einstellungen)',
            reach: 'link',
            via: 'Vorbereitung und Planung › Einschulung öffnen',
        },
    ],
    schulen: [
        {
            path: '/verwaltung/schulen/{municipality}',
            label: 'Primarschulgemeinde (Konten, Lieferungen)',
            reach: 'link',
            via: 'Schulgemeinde › Dossier öffnen',
        },
        {
            path: '/verwaltung/schulen/{municipality}/importprofil',
            label: 'Importprofil der Schulgemeinde',
            reach: 'link',
            via: 'Primarschulgemeinde › Importprofil',
        },
        {
            path: '/verwaltung/schulen/{municipality}/freigaben',
            label: 'Freigaben für die Listen der Schulgemeinde',
            reach: 'link',
            via: 'Primarschulgemeinde › Freigaben für die Listen',
        },
    ],
    ablauf: [{ path: `${ROUND}/ablauf`, label: 'Ablauf', reach: 'menu' }],
    import: [
        {
            path: `${ROUND}/import`,
            label: 'Klassenlisten importieren',
            reach: 'menu',
        },
        {
            path: '/verwaltung/importe/{run}/zuordnung',
            label: 'Import: Spalten zuordnen',
            reach: 'flow',
            via: 'nach dem Hochladen der Liste',
        },
        {
            path: '/verwaltung/importe/{run}/vorschau',
            label: 'Import: Daten prüfen und importieren',
            reach: 'flow',
            via: 'nach der Zuordnung der Spalten',
        },
        {
            path: '/verwaltung/importe/{run}/ergebnis',
            label: 'Import: Ergebnis und Protokoll',
            reach: 'flow',
            via: 'nach dem Importieren',
        },
    ],
    'zuteilung-pruefliste': [
        {
            path: `${ROUND}/pruefliste`,
            label: 'Klassenlisten prüfen',
            reach: 'menu',
        },
    ],
    'zuteilung-klassen': [
        {
            path: `${ROUND}/klassen`,
            label: 'Klassen und Zugänge',
            reach: 'menu',
        },
        {
            path: '/verwaltung/klassen/{class}',
            label: 'Klasse (Einladungen, Zugänge)',
            reach: 'link',
            via: 'Klassen und Zugänge › Klasse',
        },
        {
            // nur mit eingeschalteter Beilage ohne Konto (#1044)
            path: '/verwaltung/klassen/{class}/beilage',
            label: 'Beilage «Fördermassnahmen» ohne Konto (einschalten, Code nennen)',
            reach: 'link',
            via: 'Klasse › Beilage «Fördermassnahmen» ohne Konto',
        },
        {
            path: '/verwaltung/kinder/{student}',
            label: 'Kind (Unterschriften, PDFs, Scans)',
            reach: 'link',
            via: 'Klasse, Zuteilungsentscheide, Wünsche, Papier, Scan oder Lernende einteilen › Kind',
        },
        {
            path: '/verwaltung/kinder/{student}/auskunft',
            label: 'Auskunft zum Kind oder zu den Eltern (nur Zusatzrolle «Auskunft»)',
            reach: 'link',
            via: 'Kind › Auskunft erstellen',
        },
    ],
    briefe: [
        {
            path: '/verwaltung/briefe/{key}',
            label: 'Vorlage prüfen (Vorschau, offene Punkte)',
            reach: 'link',
            via: 'Korrespondenzvorlagen › Prüfen',
        },
    ],
    formulare: [
        {
            path: '/verwaltung/formulare/{form}',
            label: 'Übertrittsformular bearbeiten (Felder, Fassungen)',
            reach: 'link',
            via: 'Übertrittsformulare › Bearbeiten',
        },
    ],
    elternzugaenge: [
        {
            path: `${ROUND}/elternzugaenge`,
            label: 'Elternzugänge',
            reach: 'menu',
        },
    ],
    vorschlaege: [
        {
            path: `${ROUND}/vorschlaege`,
            label: 'Vorgeschlagene Zugänge (nur mit Zugängen über EduKSX-Ident)',
            reach: 'menu',
        },
    ],
    elternmeldungen: [
        {
            path: `${ROUND}/elternmeldungen`,
            label: 'Rückmeldungen der Eltern',
            reach: 'menu',
        },
    ],
    // Zuteilung
    'zuteilung-ze1': [
        {
            path: `${ROUND}/pruefstand`,
            label: 'Zuteilungsentscheid 1',
            reach: 'menu',
        },
    ],
    abschluss: [
        {
            path: '/verwaltung/unterschriebene-entscheide',
            label: 'Unterschriebene Entscheide',
            reach: 'link',
            via: 'Abschluss und Datenübernahme › Unterschriebene Entscheide',
        },
    ],
    'unterschriebene-entscheide': [
        {
            path: `${ROUND}/unterschriebene-entscheide`,
            label: 'Unterschriebene Entscheide',
            reach: 'menu',
        },
    ],
    'zuteilung-ze2': [
        { path: `${ROUND}/ze2`, label: 'Zweitgespräche & ZE2', reach: 'menu' },
    ],
    'zuteilung-schulpflege': [
        {
            path: `${ROUND}/schulpflege`,
            label: 'Schulpflege und Rekurse',
            reach: 'menu',
        },
    ],
    'zuteilung-wuensche': [
        {
            path: `${ROUND}/zuteilungswuensche`,
            label: 'Zuteilungswünsche',
            reach: 'menu',
        },
    ],
    // Klasseneinteilung
    'sek-klassen': [
        {
            path: `${ROUND}/sek-klassen`,
            label: 'Klassen der Sekundarschule',
            reach: 'menu',
        },
    ],
    'schulhaus-regeln': [
        {
            path: `${ROUND}/schulhaus-regeln`,
            label: 'Schulhausregeln',
            reach: 'menu',
        },
    ],
    'klasseneinteilung-liste': [
        {
            path: `${ROUND}/klasseneinteilung`,
            label: 'Lernende einteilen: Listenansicht',
            reach: 'menu',
        },
        {
            path: '/verwaltung/sek-klassen/{class}/liste',
            label: 'Klassenliste einer Klasse der Sekundarschule',
            reach: 'link',
            via: 'Stand der Einteilung › Klasse',
            entry: 'einteilung-stand',
        },
        {
            path: `${ROUND}/klasseneinteilung/briefe`,
            label: 'Briefe an die Eltern zur Klassenzuteilung',
            reach: 'link',
            via: 'Lernende einteilen, nach dem Abschluss der Einteilung',
        },
        {
            path: `${ROUND}/klasseneinteilung/elternzugang`,
            label: 'Klassenzuteilung im Elternzugang',
            reach: 'link',
            via: 'Lernende einteilen, nach dem Abschluss der Einteilung, nur mit dem Schalter in den Einstellungen',
        },
    ],
    klassenplaner: [
        {
            path: `${ROUND}/klasseneinteilung/planer`,
            label: 'Lernende einteilen: Visuelle Einteilung',
            reach: 'menu',
        },
        {
            path: `${ROUND}/klasseneinteilung/varianten`,
            label: 'Varianten der Klasseneinteilung vergleichen',
            reach: 'link',
            via: 'Lernende einteilen › Varianten',
        },
    ],
    'einteilung-stand': [
        {
            path: `${ROUND}/klasseneinteilung/uebersicht`,
            label: 'Stand der Einteilung',
            reach: 'menu',
        },
    ],
    // Schullaufbahn und Escola
    schullaufbahn: [
        {
            path: '/verwaltung/schullaufbahn/{learner}',
            label: 'Schullaufbahn einer Person',
            reach: 'link',
            via: 'Schullaufbahn › Übersicht › Person',
        },
        {
            path: '/verwaltung/schullaufbahn/{learner}/auskunft',
            label: 'Auskunft zu Lernenden (Schullaufbahn), nur Zusatzrolle «Auskunft»',
            reach: 'link',
            via: 'Person › Auskunft erstellen',
        },
    ],
    uebernahme: [
        {
            path: '/verwaltung/schullaufbahn/uebernahme/{round}/vorschau',
            label: 'Vorschau der Übernahme',
            reach: 'link',
            via: 'Übernahme aus der Einschulung › Vorschau öffnen',
        },
    ],
    'escola-uebersicht': [
        {
            path: '/verwaltung/escola/kinder/{student}',
            label: 'Kind an Escola übertragen',
            reach: 'link',
            via: 'Escola › Übersicht › Kind',
        },
    ],
    'escola-sammellauf': [
        {
            path: '/verwaltung/escola/einschulungen/{round}/sammellauf',
            label: 'Sammellauf',
            reach: 'menu',
        },
    ],
    // Administration (Schlüssel = Menüadresse, weil die ID von den erlaubten Unterseiten abhängt)
    '/admin': [
        {
            path: '/admin/bestaetigen',
            label: 'Bestätigen mit zweitem Faktor (Administration)',
            reach: 'flow',
            via: 'vor heiklen Aktionen in der Administration',
        },
    ],
    '/admin/personen': [
        {
            path: '/admin/personen/{kind}/{person}/auskunft',
            label: 'Auskunft zu Personen ohne Konto (nur Zusatzrolle «Auskunft»)',
            reach: 'link',
            via: 'Personen und Auskunft › Auskunft starten',
        },
    ],
    '/admin/benutzer': [
        {
            path: '/admin/benutzer/klassenlehrpersonen',
            label: 'Benutzer: Klassenlehrpersonen',
            reach: 'link',
            via: 'Benutzer › Klassenlehrpersonen',
        },
        {
            path: '/admin/benutzer/eltern',
            label: 'Benutzer: Eltern (nur mit Elternzugang)',
            reach: 'link',
            via: 'Benutzer › Eltern',
        },
        {
            path: '/admin/benutzer/{user}',
            label: 'Benutzer (Detail)',
            reach: 'link',
            via: 'Benutzer › Person',
        },
        {
            path: '/admin/benutzer/{user}/auskunft',
            label: 'Auskunft zum Konto',
            reach: 'link',
            via: 'Benutzer › Person › Auskunft zum Konto, mit Geschäftsnummer',
        },
        {
            path: '/admin/benutzer/ident-zuordnung',
            label: 'Zuordnung zu Ident (nur Organisations-Admin)',
            reach: 'link',
            via: 'Benutzer › Zuordnung zu Ident',
        },
    ],
    '/admin/mail/vorlagen': [
        {
            path: '/admin/mail/vorlagen/{key}/{variant?}',
            label: 'Mail-Vorlage bearbeiten',
            reach: 'link',
            via: 'Vorlagen › Mail',
        },
    ],
    '/admin/standardwerte': [
        {
            path: '/admin/standardwerte/vergleich/{item}',
            label: 'Vergleich mit dem aktuellen Standard',
            reach: 'link',
            via: 'Standardwerte › Vergleichen',
        },
        {
            path: '/admin/standardwerte/ausgeben',
            label: 'Standardwerte als Datei ausgeben',
            reach: 'link',
            via: 'Standardwerte › Als Datei ausgeben',
        },
        {
            path: '/admin/standardwerte/einlesen',
            label: 'Standardwerte einlesen',
            reach: 'link',
            via: 'Standardwerte › Datei einlesen',
        },
        {
            path: '/admin/standardwerte/eildatei',
            label: 'Eildatei von EduKSX',
            reach: 'link',
            via: 'Standardwerte › Eildatei',
        },
    ],
    '/admin/mail/dokumente': [
        {
            path: '/admin/mail/dokumente/{key}',
            label: 'Dokumentvorlage bearbeiten',
            reach: 'link',
            via: 'Dokumente › Vorlage',
        },
        {
            path: '/admin/mail/dokumente/briefpapier',
            label: 'Briefpapier',
            reach: 'link',
            via: 'Dokumente › Briefpapier',
        },
    ],
    // Schulverwaltung Primar: feste Menüadressen /primar/aktuell/… leiten auf den Lieferauftrag mit der nächsten Frist
    'primar-kinder': [
        {
            path: '/primar/einschulungen/{round}/kinder',
            label: 'Lernende prüfen',
            reach: 'menu',
        },
        {
            path: '/primar/einschulungen/{round}/kinder/neu',
            label: 'Kind erfassen',
            reach: 'link',
            via: 'Lernende › Kind erfassen',
        },
        {
            path: '/primar/einschulungen/{round}/kinder/{student}',
            label: 'Kind bearbeiten',
            reach: 'link',
            via: 'Lernende › Kind',
        },
    ],
    'primar-klassen': [
        {
            path: '/primar/einschulungen/{round}/klassen',
            label: 'Schulhäuser und Klassen',
            reach: 'menu',
        },
    ],
    'primar-liste': [
        {
            path: '/primar/einschulungen/{round}/liste',
            label: 'Klassenlisten importieren',
            reach: 'menu',
        },
        {
            path: '/primar/importe/{run}/zuordnung',
            label: 'Liste: Spalten zuordnen',
            reach: 'flow',
            via: 'nach dem Hochladen',
        },
        {
            path: '/primar/importe/{run}/vorschau',
            label: 'Liste: Daten prüfen und importieren',
            reach: 'flow',
            via: 'nach der Zuordnung der Spalten',
        },
        {
            path: '/primar/importe/{run}/ergebnis',
            label: 'Liste: Ergebnis und Protokoll',
            reach: 'flow',
            via: 'nach dem Importieren',
        },
    ],
};

const hasPlaceholder = (path: string): boolean => path.includes('{');

/** Unterseiten zu einem Menüeintrag: nach ID, sonst nach Menüadresse */
function pagesFor(
    link: NavLink,
    pages: Record<string, SitemapPage[]>,
): SitemapPage[] {
    return pages[link.id] ?? (link.href ? pages[link.href] : undefined) ?? [];
}

/** Menüpunkt als Einstieg; geplante Menüpunkte haben noch keine Seite */
const entryOf = (link: NavLink | undefined): SitemapEntry | undefined =>
    link?.href && !link.planned
        ? { href: link.href, label: link.label }
        : undefined;

/** Alle sichtbaren Menüpunkte nach ID */
function linksById(
    links: NavLink[],
    found: Map<string, NavLink> = new Map(),
): Map<string, NavLink> {
    for (const link of links) {
        found.set(link.id, link);
        linksById(link.items ?? [], found);
    }

    return found;
}

function toNode(
    link: NavLink,
    pages: Record<string, SitemapPage[]>,
    links: Map<string, NavLink>,
): SitemapNode {
    const own = pagesFor(link, pages);
    const real = own.find((page) => page.reach === 'menu');
    const entryFor = (page: SitemapPage): SitemapEntry | undefined =>
        entryOf(page.entry ? links.get(page.entry) : undefined) ??
        entryOf(link);

    return {
        id: link.id,
        label: link.label,
        href: link.planned ? undefined : link.href,
        path: real?.path ?? link.href,
        reach: 'menu',
        planned: link.planned,
        children: [
            ...(link.items ?? []).map((item) => toNode(item, pages, links)),
            ...own
                .filter((page) => page.reach !== 'menu')
                .map((page) => pageNode(page, true, entryFor(page))),
        ],
    };
}

/**
 * Seite ohne Menüpunkt (bzw. aus einem eigenen Abschnitt). Eine Adresse mit Platzhaltern lässt sich nicht direkt öffnen;
 * dann führt der Link auf den Einstieg, die letzte Seite mit fester Adresse auf dem Weg dorthin.
 */
export function pageNode(
    page: SitemapPage,
    linkable = true,
    entry?: SitemapEntry,
): SitemapNode {
    return {
        id: page.path,
        label: page.label,
        href: linkable && !hasPlaceholder(page.path) ? page.path : undefined,
        entry: linkable && hasPlaceholder(page.path) ? entry : undefined,
        path: page.path,
        reach: page.reach,
        via: page.via,
        children: [],
    };
}

/**
 * Baum aus den Menüdaten (schon nach Rechten gefiltert) und den Seiten ohne Menüpunkt. Reihenfolge = Menü; ein
 * Untermenü mit nur sich selbst als Untereintrag (z. B. «Einstellungen › Einstellungen») wird nicht doppelt gezeigt.
 */
export function buildSitemap(
    groups: NavGroup[],
    pages: Record<string, SitemapPage[]> = SITEMAP_PAGES,
): SitemapSection[] {
    const links = linksById(groups.flatMap((group) => group.items ?? []));

    return groups
        .map((group) => ({
            id: group.id,
            label: group.label,
            color: group.color,
            nodes: (group.items ?? []).map((item) => {
                const node = toNode(item, pages, links);
                const [first, ...rest] = node.children;
                if (
                    first &&
                    first.href === node.href &&
                    first.reach === 'menu'
                ) {
                    // erster Untereintrag = Eintrag selbst: dessen Unterseiten hochziehen
                    return { ...node, children: [...first.children, ...rest] };
                }

                return node;
            }),
        }))
        .filter((section) => section.nodes.length > 0);
}

/** Seiten gesamt und ohne eigenen Menüpunkt */
export function countSitemap(sections: SitemapSection[]): {
    total: number;
    withoutMenu: number;
} {
    let total = 0;
    let withoutMenu = 0;
    const walk = (nodes: SitemapNode[]): void => {
        for (const node of nodes) {
            total += 1;
            if (node.reach !== 'menu') {
                withoutMenu += 1;
            }
            walk(node.children);
        }
    };
    sections.forEach((section) => walk(section.nodes));

    return { total, withoutMenu };
}

/** Eigene Abschnitte ausserhalb der Seitenleiste, je nach Recht (S3) */
type Can = Record<string, boolean> | undefined;

export function extraSections(can: Can, ident = false): SitemapSection[] {
    const sections: SitemapSection[] = [];
    const info: SitemapPage[] = [
        { path: '/', label: 'Startseite', reach: 'menu' },
        { path: '/info', label: 'Info-Übersicht', reach: 'menu' },
        {
            path: '/info/eltern',
            label: 'Info für Eltern',
            reach: 'link',
            via: 'Info-Übersicht',
        },
        {
            path: '/info/lehrpersonen',
            label: 'Info für Lehrpersonen',
            reach: 'link',
            via: 'Info-Übersicht',
        },
        {
            path: '/info/schritte',
            label: 'Ablauf in Schritten',
            reach: 'link',
            via: 'Info-Übersicht',
        },
        {
            path: '/info/primarschulverwaltung',
            label: 'Info für die Schulverwaltung Primar',
            reach: 'link',
            via: 'Info-Übersicht',
        },
    ];
    if (can?.['transition_rounds.read'] === true) {
        info.push(
            {
                path: '/info/verwaltung',
                label: 'Info für die Verwaltung Sek',
                reach: 'link',
                via: 'Info-Übersicht',
            },
            {
                path: '/info/lehrpersonen/details',
                label: 'Info für Lehrpersonen, Details mit Leitfaden',
                reach: 'link',
                via: 'Info für Lehrpersonen',
            },
        );
    }
    info.push(
        { path: '/hilfe', label: 'Hilfe', reach: 'menu' },
        { path: '/rechtliches', label: 'Rechtliches', reach: 'menu' },
        {
            path: '/versionen',
            label: 'Versionen',
            reach: 'link',
            via: 'Fusszeile',
        },
        {
            path: '/datenschutz',
            label: 'Datenschutz',
            reach: 'link',
            via: 'Fusszeile',
        },
        {
            path: '/impressum',
            label: 'Impressum',
            reach: 'link',
            via: 'Fusszeile',
        },
        {
            path: '/api/docs',
            label: 'API-Beschreibung',
            reach: 'link',
            via: 'Fusszeile',
        },
        {
            path: '/entwickler',
            label: 'Entwicklerhinweise',
            reach: 'link',
            via: 'Fusszeile',
        },
        {
            path: '/ki-hinweise',
            label: 'KI-Hinweise',
            reach: 'link',
            via: 'Fusszeile',
        },
        // Eigene Rollen und Rechte (#530): im Personenmenü
        { path: '/konto/rechte', label: 'Rollen und Rechte', reach: 'menu' },
    );
    // Eigene Verknüpfung mit EduKSX-Ident (#430): im Personenmenü, nur wenn eingeschaltet oder verknüpft
    if (ident) {
        info.push({
            path: '/konto/ident',
            label: 'Anmeldung mit EduKSX-Ident',
            reach: 'menu',
        });
    }
    // Mit Administration steht die Sitemap dort im Menü (admin-nav.ts), sonst nur im Personenmenü
    if (can?.['administration.access'] !== true) {
        info.push({ path: '/sitemap', label: 'Sitemap', reach: 'menu' });
    }
    sections.push({
        id: 'info',
        label: 'Info, Hilfe und Rechtliches',
        description:
            'Öffentlich bis auf die Seiten für die Verwaltung. Erreichbar über die Startseite, die Fusszeile und das Personenmenü.',
        nodes: info.map((page) => pageNode(page)),
    });

    sections.push({
        id: 'anmeldung',
        label: 'Anmeldung und Bestätigung',
        description: 'Seiten in Abläufen, ohne eigenen Menüpunkt.',
        nodes: [
            {
                path: '/anmelden',
                label: 'Anmelden',
                reach: 'link',
                via: 'Startseite › Anmelden',
            },
            {
                path: '/anmelden/code',
                label: 'Code des zweiten Faktors',
                reach: 'flow',
                via: 'nach Benutzername und Passwort',
            },
            {
                path: '/anmelden/ident/abgemeldet',
                label: 'Abgemeldet, EduKSX-Ident antwortet nicht',
                reach: 'flow',
                via: 'nach dem Abmelden, wenn EduKSX-Ident nicht antwortet',
            },
            {
                path: '/anmelden/zwei-faktor',
                label: 'Zweiten Faktor einrichten',
                reach: 'flow',
                via: 'erste Anmeldung ohne eingerichteten Faktor',
            },
            {
                path: '/anmelden/zwei-faktor/codes',
                label: 'Wiederherstellungscodes',
                reach: 'flow',
                via: 'direkt nach dem Einrichten des zweiten Faktors',
            },
            {
                path: '/anmelden/passwort/{user}',
                label: 'Passwort setzen',
                reach: 'mail',
                via: 'Link aus der Einladung zum Konto',
            },
            {
                path: '/anmelden/bestaetigen/{user}',
                label: 'E-Mail-Adresse bestätigen',
                reach: 'mail',
                via: 'Link aus der Mail zum direkt angelegten Konto',
            },
            {
                path: '/bestaetigen',
                label: 'Bestätigen mit zweitem Faktor',
                reach: 'flow',
                via: 'vor heiklen Aktionen',
            },
            {
                path: '/bestaetigen/fertig',
                label: 'Bestätigt (neuer Tab)',
                reach: 'flow',
                via: 'nach der Bestätigung bei EduKSX-Ident',
            },
        ].map((page) => pageNode(page as SitemapPage, false)),
    });

    // Zugänge ohne Konto: nur für die Verwaltung Sek, die diese Personen betreut. Kein Link: die Seiten brauchen den
    // Zugang aus der Mail bzw. dem Brief.
    if (can?.['transition_rounds.read'] === true) {
        const klp: SitemapPage[] = [
            {
                path: '/uebertritt',
                label: 'Einstieg',
                reach: 'mail',
                via: 'Link aus der Einladungsmail',
            },
            {
                path: '/uebertritt/code',
                label: 'Code eingeben',
                reach: 'flow',
                via: 'nach dem Link aus der Mail; erneut vor der Unterschrift der Beilage «Fördermassnahmen»',
            },
            {
                path: '/uebertritt/uebersicht',
                label: 'Übersicht (Checkliste der Klasse)',
                reach: 'menu',
            },
            {
                path: '/uebertritt/unterschriften',
                label: 'Unterschriften',
                reach: 'link',
                via: 'Übersicht › Unterschriften',
            },
            {
                path: '/uebertritt/statistik',
                label: 'Statistik der Klasse',
                reach: 'menu',
            },
            {
                path: '/uebertritt/ablauf',
                label: 'Ablauf',
                reach: 'menu',
            },
            {
                path: '/uebertritt/terminplan',
                label: 'Terminplan',
                reach: 'menu',
            },
            {
                path: '/uebertritt/zuteilung',
                label: 'Zuteilung › Provisorische Zuteilung',
                reach: 'menu',
            },
            {
                path: '/uebertritt/terminfenster',
                label: 'Terminfenster (nur mit Elternzugang)',
                reach: 'menu',
            },
            {
                path: '/uebertritt/eltern',
                label: 'Elterninfo (nur mit Elternzugang)',
                reach: 'menu',
            },
            {
                path: '/uebertritt/gespraeche',
                label: 'Gespräche planen',
                reach: 'menu',
            },
            {
                path: '/uebertritt/kinder/{student}',
                label: 'Zuteilung › Übertrittsformular je Kind (Daten prüfen, Gespräch, Zuteilungsentscheid 1, Abschluss)',
                reach: 'link',
                via: 'Übersicht › Kind; danach im Menü «Zuteilung»',
            },
            {
                path: '/uebertritt/kinder/{student}/rueckseite',
                label: 'Beilage «Fördermassnahmen» (besondere Bedürfnisse)',
                reach: 'link',
                via: 'Kind › Beilage «Fördermassnahmen»',
            },
            {
                // nur im Zugang ohne Konto (#1044)
                path: '/uebertritt/kinder/{student}/rueckseite/code',
                label: 'Code der Sekundarschule für die Beilage eingeben',
                reach: 'flow',
                via: 'vor der Beilage «Fördermassnahmen» und nach 15 Minuten',
            },
            {
                // nur mit einem Konto aus EduKSX-Ident (#510)
                path: '/uebertritt/meine-angaben',
                label: 'Meine Angaben',
                reach: 'menu',
            },
            {
                path: '/uebertritt/leitfaden',
                label: 'Leitfaden',
                reach: 'menu',
            },
        ];
        sections.push({
            id: 'klassenlehrperson',
            label: 'Klassenlehrperson (Zugang ohne Konto)',
            description:
                'Seitenleiste. Zugang über den Link aus der Einladungsmail und einen Code; hier nur zur Orientierung, ohne Links.',
            nodes: klp.map((page) => pageNode(page, false)),
        });
    }
    if (can?.['parent_access.write'] === true) {
        const parents: SitemapPage[] = [
            {
                path: '/eltern',
                label: 'Einstieg',
                reach: 'mail',
                via: 'Adresse und QR-Code im Elternbrief',
            },
            {
                path: '/eltern/adresse',
                label: 'E-Mail-Adresse bestätigen',
                reach: 'mail',
                via: 'Link aus der E-Mail an die Eltern',
            },
            {
                path: '/eltern/code',
                label: 'Code eingeben',
                reach: 'flow',
                via: 'nach dem Einstieg',
            },
            {
                path: '/eltern/einmalcode',
                label: 'Code aus der E-Mail eingeben',
                reach: 'flow',
                via: 'nach dem Code vom Brief',
            },
            { path: '/eltern/uebersicht', label: 'Übersicht', reach: 'menu' },
            { path: '/eltern/angaben', label: 'Angaben', reach: 'menu' },
            { path: '/eltern/termin', label: 'Gesprächstermin', reach: 'menu' },
            {
                path: '/eltern/rueckmeldung',
                label: 'Rückmeldung',
                reach: 'menu',
            },
            {
                path: '/eltern/gesuch',
                label: 'Einteilungsgesuch',
                reach: 'menu',
            },
            {
                path: '/eltern/klasse',
                label: 'Klassenzuteilung',
                reach: 'flow',
                via: 'nach der Anmeldung, solange die Schule die Klassenzuteilung zeigt',
            },
            {
                path: '/eltern/einladung',
                label: 'Einladung einer zweiten Person',
                reach: 'mail',
                via: 'Link aus der E-Mail an die eingeladene Person, mit eingeschalteter Einladung',
            },
            {
                path: '/eltern/einladung/angaben',
                label: 'Angaben der eingeladenen Person',
                reach: 'flow',
                via: 'nach dem Code der Einladung',
            },
            {
                path: '/eltern/datenschutz',
                label: 'Datenschutz in Kürze',
                reach: 'link',
            },
            {
                path: '/eltern/abgemeldet',
                label: 'Abgemeldet',
                reach: 'flow',
                via: 'nach «Abmelden»',
            },
        ];
        sections.push({
            id: 'eltern',
            label: 'Eltern (Zugang ohne Konto)',
            description:
                'Menüleiste oben. Zugang über Brief bzw. E-Mail und Code; hier nur zur Orientierung, ohne Links.',
            nodes: parents.map((page) => pageNode(page, false)),
        });
    }
    if (can?.['administration.access'] === true) {
        sections.push({
            id: 'demo',
            label: 'Demo (nur Demo-Instanz)',
            nodes: [
                {
                    path: '/demo',
                    label: 'Demo-Einstieg',
                    reach: 'link',
                    via: 'Startseite › Demo',
                },
                {
                    path: '/demo/postfach',
                    label: 'Demo-Postfach',
                    reach: 'link',
                    via: 'Leiste des Demomodus › Postfach',
                },
                {
                    path: '/demo/postfach/{mail}',
                    label: 'Demo-Mail',
                    reach: 'link',
                    via: 'Demo-Postfach',
                },
                {
                    path: '/demo/interesse',
                    label: 'Ich habe Interesse',
                    reach: 'link',
                    via: 'Leiste des Demomodus › Ich habe Interesse',
                },
                {
                    path: '/demo/interesse/gesendet',
                    label: 'Interesse gesendet',
                    reach: 'link',
                    via: 'Ich habe Interesse › Senden',
                },
            ].map((page) => pageNode(page as SitemapPage, false)),
        });
    }

    return sections;
}
