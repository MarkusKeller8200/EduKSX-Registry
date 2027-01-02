import type { NavGroup, NavLink } from '@eduksx/ui';
import {
    BadgeCheck,
    Archive,
    ArrowRightLeft,
    BookOpen,
    Building2,
    CalendarDays,
    CalendarRange,
    ChartColumn,
    ClipboardCheck,
    Code,
    FileCheck,
    FolderSync,
    FileSignature,
    FileText,
    Eye,
    House,
    ShieldCheck,
    User,
    ClipboardPenLine,
    MessageCircleMore,
    Images,
    Gavel,
    Grid3x3,
    Import,
    KeyRound,
    Handshake,
    ShieldQuestion,
    Languages,
    Layers,
    LayoutDashboard,
    LayoutList,
    Mail,
    List,
    ListChecks,
    MessageSquareText,
    MessageSquareHeart,
    MessagesSquare,
    Network,
    PackageCheck,
    Plug,
    ScanLine,
    ScrollText,
    Route,
    School,
    Send,
    Server,
    Upload,
    Settings,
    SlidersHorizontal,
    Table2,
    Trash2,
    UserCheck,
    UserSearch,
    Users,
    Variable,
    Workflow,
    Scale,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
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
    '/admin/einstellungen/bestaetigungen': BadgeCheck,
    '/admin/standardwerte': PackageCheck,
    '/admin/system': Server,
    '/admin/entwickler': Code,
    '/admin/mail': Mail,
    '/admin/mail/verbindungen': Plug,
    '/admin/mail/versand': Route,
    '/admin/mail/vorlagen': FileText,
    '/admin/mail/dokumente': FileSignature,
    '/admin/mail/protokoll': ScrollText,
    '/admin/entwickler/umgebung': Variable,
    '/admin/servicekonten': KeyRound,
    '/admin/benutzer': Users,
    '/admin/personen': UserSearch,
    '/admin/rollen': ShieldCheck,
    '/admin/rollen/seiten': Table2,
    '/admin/rollenantraege': UserCheck,
    '/admin/titelbilder': Images,
    '/admin/listen': Languages,
    '/admin/uebersetzungen': MessageSquareText,
    '/admin/ferien': CalendarDays,
    '/admin/vorgaben': ListChecks,
    '/admin/vorabkontrolle': ShieldQuestion,
    '/admin/betriebsvertrag': Handshake,
    '/sitemap': Network,
};

/**
 * Menüs der Seitenleiste (#165, EDX-UI:menue, KONZEPT-BAUSTEINE §2.17a). Ein Eintrag erscheint nur mit dem Recht, das
 * auch die Route verlangt (routes/web.php); geprüft wird das Recht, nie der Rollenname. Farben nur aus Tokens. `short` ist
 * das Kurzwort der eingeklappten Leiste, nötig bei Namen über 11 Zeichen.
 */
type Can = Record<string, boolean> | undefined;
/** Ruhende Bereiche (App\Support\Features): fehlt die Angabe, gilt der Bereich als aus. */
type Features = Record<string, boolean> | null | undefined;

/** Schulhäuser der Sek: Regeln braucht es erst ab zwei aktiven (#709). */
type Houses = { active: boolean }[] | undefined;

const has = (can: Can, ...rechte: string[]): boolean =>
    rechte.every((recht) => can?.[recht] === true);

/** Elternseiten in der Reihenfolge des Elternzugangs, Beschriftung wie dort */
const parentPages = (wishes: boolean): NavLink[] => [
    {
        id: 'elternansicht-uebersicht',
        label: 'Übersicht',
        href: '/verwaltung/elternansicht/uebersicht',
        icon: icon(House),
    },
    {
        id: 'elternansicht-angaben',
        label: 'Angaben',
        href: '/verwaltung/elternansicht/angaben',
        icon: icon(User),
    },
    {
        id: 'elternansicht-termin',
        label: 'Termin',
        href: '/verwaltung/elternansicht/termin',
        icon: icon(CalendarDays),
    },
    {
        id: 'elternansicht-rueckmeldung',
        label: 'Rückmeldung',
        href: '/verwaltung/elternansicht/rueckmeldung',
        icon: icon(MessageCircleMore),
    },
    ...(wishes
        ? [
              {
                  id: 'elternansicht-gesuch',
                  label: 'Einteilungsgesuch',
                  href: '/verwaltung/elternansicht/gesuch',
                  icon: icon(ClipboardPenLine),
              },
          ]
        : []),
    {
        id: 'elternansicht-datenschutz',
        label: 'Datenschutz in Kürze',
        href: '/verwaltung/elternansicht/datenschutz',
        icon: icon(ShieldCheck),
    },
];

/** Seitenleiste der Verwaltung Sek und der Administration: ein Modul, ein Menü. */
export function sekNav(
    can: Can,
    features?: Features,
    houses?: Houses,
    /** Einteilungsgesuche im Elternzugang erlaubt (#746) */
    parentWishes?: boolean,
): NavGroup[] {
    // Klasseneinteilung ruht in der Januar-Fassung (#344): Schulhäuser, Klassen und Regel bleiben
    const classAssignment = features?.class_assignment === true;
    const groups: NavGroup[] = [];

    // Überblick (#564): erster Hauptmenüpunkt
    const overview = (
        [
            has(can, 'transition_statistics.read') && {
                id: 'dashboard',
                label: 'Dashboard',
                href: '/verwaltung/dashboard',
                icon: icon(LayoutDashboard),
            },
            has(can, 'transition_statistics.read') && {
                id: 'statistik',
                label: 'Statistik',
                href: '/verwaltung/statistik',
                icon: icon(ChartColumn),
            },
            has(can, 'transition_rounds.read') && {
                id: 'ablauf',
                label: 'Ablauf',
                href: '/verwaltung/einschulung/ablauf',
                icon: icon(Workflow),
            },
            has(can, 'transition_rounds.read') && {
                id: 'terminplan',
                label: 'Terminplan',
                href: '/verwaltung/terminplan',
                icon: icon(CalendarDays),
            },
        ] as (NavLink | false)[]
    ).filter((item): item is NavLink => item !== false);
    if (overview.length > 0) {
        groups.push({
            id: 'ueberblick',
            label: 'Überblick',
            icon: icon(ChartColumn),
            color: 'var(--chart-2)',
            items: overview,
        });
    }

    const transition = (
        [
            // Reihenfolge nach Wunsch Markus (26.12.2026): Vorbereitung und Planung, Schulgemeinde, Klassenlisten importieren.
            // Feste Adressen /verwaltung/einschulung/… leiten auf die laufende Einschulung weiter: jede Eingabeseite
            // hat einen Menüpunkt (Wunsch Markus 11.12.2026)
            has(can, 'transition_rounds.read') && {
                id: 'vorbereitung',
                label: 'Vorbereitung und Planung',
                // zu den Karten je Schuljahr (Entscheid Markus 29.12.2026, #925), vorher direkt zur laufenden Einschulung
                href: '/verwaltung/einschulungen',
                icon: icon(CalendarRange),
            },
            has(can, 'organizations.write') && {
                id: 'schulen',
                label: 'Schulgemeinde',
                href: '/verwaltung/schulen',
                icon: icon(School),
            },
            has(can, 'transition_rounds.read', 'imports.write') && {
                id: 'import',
                label: 'Klassenlisten importieren',
                href: '/verwaltung/einschulung/import',
                icon: icon(Upload),
            },
            // Prüfung vor den Einladungen (#690, vorher unter «Zuteilung»); Adresse und Kennung unverändert
            has(can, 'transition_rounds.read', 'placement_decisions.read') && {
                id: 'zuteilung-pruefliste',
                label: 'Klassenlisten prüfen',
                href: '/verwaltung/zuteilung/pruefliste',
                icon: icon(ListChecks),
            },
            // Klassen der Primarschule mit Lehrpersonen, Zugängen und Stand (#572; vorher «Zuteilung › Klassen und Kinder»)
            has(can, 'transition_rounds.read', 'placement_decisions.read') && {
                id: 'zuteilung-klassen',
                label: 'Klassen und Zugänge',
                href: '/verwaltung/zuteilung/klassen',
                icon: icon(Users),
            },
            // Vorschläge abgebender Schulgemeinden (#510; Anzahl offener: `navCounts`): Recht fehlt, solange die Zugänge aus sind
            has(
                can,
                'transition_rounds.read',
                'transition_proposals.decide',
            ) && {
                id: 'vorschlaege',
                label: 'Vorgeschlagene Zugänge',
                href: '/verwaltung/einschulung/vorschlaege',
                icon: icon(UserCheck),
            },
            // Elternzugänge (#224 E1c): Recht fehlt in den gemeinsamen Angaben, solange der Elternzugang aus ist
            has(can, 'transition_rounds.read', 'parent_access.write') && {
                id: 'elternzugaenge',
                label: 'Elternzugänge',
                href: '/verwaltung/einschulung/elternzugaenge',
                icon: icon(KeyRound),
            },
            // Rückmeldungen der Eltern (#225 E2, #658; Anzahl offener: `navCounts`): nur mit eingeschaltetem Elternzugang (Recht sonst false)
            has(can, 'transition_rounds.read', 'parent_reports.write') && {
                id: 'elternmeldungen',
                label: 'Rückmeldungen der Eltern',
                href: '/verwaltung/einschulung/elternmeldungen',
                icon: icon(MessageSquareText),
            },
            // Seiten des Elternzugangs mit einer erfundenen Familie (#913): öffnen ohne Seitenleiste, wie bei den Eltern
            has(can, 'parent_access.write') && {
                id: 'elternansicht',
                label: 'Ansicht der Eltern',
                href: '/verwaltung/elternansicht/uebersicht',
                icon: icon(Eye),
                items: parentPages(parentWishes === true),
            },
            // Vorinformationen und Terminplan als Word oder PDF (#579)
            has(can, 'transition_rounds.write') && {
                id: 'briefe',
                label: 'Korrespondenzvorlagen',
                href: '/verwaltung/briefe',
                icon: icon(Mail),
            },
            // Formulare V8 ansehen und eigene Fassungen hochladen (#933)
            has(can, 'transition_rounds.write') && {
                id: 'formulare',
                label: 'Übertrittsformulare',
                href: '/verwaltung/formulare',
                icon: icon(FileText),
            },
            // Rechtsstand auf den Zuteilungsentscheiden je Einschulung (#832)
            has(can, 'transition_rounds.write') && {
                id: 'rechtsgrundlagen',
                label: 'Rechtsgrundlagen',
                href: '/verwaltung/rechtsgrundlagen',
                icon: icon(Scale),
            },
            // Dateien und Abschluss einer Einschulung (#572, #644): Rechte wie die Route
            has(
                can,
                'transition_rounds.read',
                'transition_students.export',
                'placement_decisions.read_sensitive',
            ) && {
                id: 'abschluss',
                label: 'Abschluss und Datenübernahme',
                href: '/verwaltung/abschluss',
                icon: icon(FolderSync),
            },
            // Unterschriebene Entscheide (#732): eigener Eintrag für Schulleitung und Sekretariat, sonst über «Abschluss»
            has(
                can,
                'transition_rounds.read',
                'signed_decisions.export',
                'transition_students.read_personal',
            ) &&
                !has(
                    can,
                    'transition_students.export',
                    'placement_decisions.read_sensitive',
                ) && {
                    id: 'unterschriebene-entscheide',
                    label: 'Unterschriebene Entscheide',
                    href: '/verwaltung/unterschriebene-entscheide',
                    icon: icon(FileSignature),
                },
            // Zugänge abgebender Schulgemeinden (#510): Recht fehlt, solange es keine gibt und der Schalter aus ist
            has(can, 'transition_assignments.grant') && {
                id: 'uebertritt-zugaenge',
                label: 'Zugänge im Übertritt',
                href: '/verwaltung/uebertritt-zugaenge',
                icon: icon(KeyRound),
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
                id: 'zuteilung-ze1',
                label: 'Zuteilungsentscheid 1',
                href: '/verwaltung/zuteilung/ze1',
                icon: icon(FileCheck),
            },
            // Zweitgespräche & ZE2 (#702): Fälle bzw. Liste der Lehrpersonen, je Register ein eigenes Recht
            (has(
                can,
                'transition_rounds.read',
                'second_talks.write',
                'placement_decisions.read_sensitive',
            ) ||
                has(
                    can,
                    'transition_rounds.read',
                    'second_talk_teachers.write',
                )) && {
                id: 'zuteilung-ze2',
                label: 'Zweitgespräche & ZE2',
                href: '/verwaltung/zuteilung/ze2',
                icon: icon(MessagesSquare),
            },
            has(
                can,
                'transition_rounds.read',
                'placement_decisions.read_sensitive',
            ) && {
                id: 'zuteilung-schulpflege',
                label: 'Schulpflege und Rekurse',
                href: '/verwaltung/zuteilung/schulpflege',
                icon: icon(Gavel),
            },
            has(can, 'transition_rounds.read', 'placement_wishes.write') && {
                id: 'zuteilung-wuensche',
                label: 'Zuteilungswünsche',
                href: '/verwaltung/zuteilung/wuensche',
                icon: icon(MessageSquareHeart),
            },
            // Papier zuordnen (#199) und Scan einlesen (#231) als Register einer Seite (#707)
            has(can, 'transition_rounds.read', 'signature_requests.write') && {
                id: 'dokumenteneingang',
                label: 'Dokumenteneingang',
                href: '/verwaltung/zuteilung/dokumenteneingang',
                icon: icon(ScanLine),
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

    // Klasseneinteilung der Sekundarschule (#31, Paket K)
    const assignment = (
        [
            has(
                can,
                'transition_rounds.read',
                'class_assignments.write',
                'placement_decisions.read_sensitive',
            ) && {
                id: 'sek-klassen',
                label: 'Klassen der Sekundarschule',
                href: '/verwaltung/einschulung/sek-klassen',
                icon: icon(School),
            },
            // Schulhausregeln (#223, #709), optional; ab zwei aktiven Schulhäusern
            (houses ?? []).filter((h) => h.active).length > 1 &&
                has(
                    can,
                    'transition_rounds.read',
                    'class_assignments.write',
                    'placement_decisions.read_sensitive',
                ) && {
                    id: 'schulhaus-regeln',
                    label: 'Schulhausregeln',
                    href: '/verwaltung/einschulung/schulhaus-regeln',
                    icon: icon(ArrowRightLeft),
                },
            classAssignment &&
                has(
                    can,
                    'transition_rounds.read',
                    'class_assignments.write',
                    'placement_decisions.read_sensitive',
                ) && {
                    id: 'klasseneinteilung',
                    label: 'Lernende einteilen',
                    href: '/verwaltung/einschulung/klasseneinteilung',
                    icon: icon(Users),
                    items: [
                        {
                            id: 'klasseneinteilung-liste',
                            label: 'Listenansicht',
                            href: '/verwaltung/einschulung/klasseneinteilung',
                            icon: icon(List),
                        },
                        // Klassenplaner mit den Varianten (#756, #757)
                        {
                            id: 'klassenplaner',
                            label: 'Visuelle Einteilung',
                            href: '/verwaltung/einschulung/klassenplaner',
                            icon: icon(Grid3x3),
                        },
                    ],
                },
            classAssignment &&
                has(can, 'transition_rounds.read') && {
                    id: 'einteilung-stand',
                    label: 'Stand der Einteilung',
                    href: '/verwaltung/einschulung/einteilung-stand',
                    icon: icon(LayoutList),
                },
        ] as (NavLink | false)[]
    ).filter((item): item is NavLink => item !== false);
    if (assignment.length > 0) {
        groups.push({
            id: 'klasseneinteilung-gruppe',
            label: classAssignment
                ? 'Klasseneinteilung'
                : 'Schulhäuser und Klassen',
            short: 'Klassen',
            icon: icon(Grid3x3),
            color: 'var(--chart-5)',
            items: assignment,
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
        // Löschvorschlag (#256, R9): ausgetretene Personen nach Ablauf der Frist, nur mit learners.delete
        if (has(can, 'learners.delete')) {
            career.push({
                id: 'loeschvorschlag',
                label: 'Löschvorschlag',
                href: '/verwaltung/schullaufbahn/loeschvorschlag',
                icon: icon(Trash2),
            });
        }
        groups.push({
            id: 'schullaufbahn-gruppe',
            label: 'Schullaufbahn',
            short: 'Laufbahn',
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
            items: [
                {
                    id: 'escola-uebersicht',
                    label: 'Übersicht',
                    href: '/verwaltung/escola',
                    icon: icon(LayoutDashboard),
                },
                {
                    id: 'escola-zuordnung',
                    label: 'Personenzuordnung',
                    href: '/verwaltung/escola/zuordnung',
                    icon: icon(UserCheck),
                },
                {
                    id: 'escola-sammellauf',
                    label: 'Sammellauf',
                    href: '/verwaltung/einschulung/escola-sammellauf',
                    icon: icon(Send),
                },
                {
                    id: 'escola-protokoll',
                    label: 'Übertragungsprotokoll',
                    href: '/verwaltung/escola/protokoll',
                    icon: icon(ScrollText),
                },
                {
                    id: 'escola-status',
                    label: 'Schnittstellenstatus',
                    href: '/verwaltung/escola/status',
                    icon: icon(Plug),
                },
            ],
        });
    }

    // Halt im Sicherheitsprotokoll (#415): Seiten des Core, sichtbar nach den Zuweisungen dort, nicht nach der Rolle
    const audit = (
        [
            has(can, 'audit_holds.open') && {
                id: 'halt',
                label: 'Halt',
                href: '/verwaltung/rechte/protokoll/halt',
                icon: icon(Archive),
            },
            has(can, 'access_assignments.open') && {
                id: 'zuweisungen',
                label: 'Zuweisungen',
                href: '/verwaltung/rechte/zuweisungen',
                icon: icon(UserCheck),
            },
            has(can, 'access_reviews.open') && {
                id: 'zuweisungen-ueberpruefung',
                label: 'Überprüfung',
                href: '/verwaltung/rechte/ueberpruefung',
                icon: icon(ListChecks),
            },
            // nur für das Schulpräsidium (#1048)
            has(can, 'access_authority.open') && {
                id: 'schulpraesidium',
                label: 'Schulpräsidium',
                href: '/verwaltung/rechte/schulpraesidium',
                icon: icon(ShieldCheck),
            },
            // nur solange das neue Rollenmodell vorbereitet wird oder gilt (#322)
            has(can, 'access_proposals.open') && {
                id: 'rollen-vorschlaege',
                label: 'Vorschläge',
                href: '/verwaltung/rechte/vorschlaege',
                icon: icon(Users),
            },
            has(can, 'access_mapping.open') && {
                id: 'rollen-zuordnung',
                label: 'Zuordnung',
                href: '/verwaltung/rechte/zuordnung',
                icon: icon(Settings),
            },
            has(can, 'access_release.open') && {
                id: 'rechte-freigabe',
                label: 'Freigabe',
                href: '/verwaltung/rechte-freigabe',
                icon: icon(UserCheck),
            },
        ] as (NavLink | false)[]
    ).filter((item): item is NavLink => item !== false);
    if (audit.length > 0) {
        groups.push({
            id: 'sicherheitsprotokoll',
            label: 'Sicherheitsprotokoll',
            short: 'Sicherheit',
            icon: icon(ScrollText),
            color: 'var(--muted-foreground)',
            items: audit,
        });
    }

    const administration = visibleAdminNav(can);
    if (administration.length > 0) {
        groups.push({
            id: 'administration',
            label: 'Administration',
            short: 'Admin',
            icon: icon(Settings),
            // Neutrale Gruppe. Abweichung von §2.17a (`--sidebar-border`): damit erreichen die Symbole in der
            // eingeklappten Leiste keine 3:1 (WCAG 1.4.11); Meldung an EduKSX-UI (#165)
            color: 'var(--muted-foreground)',
            items: administration.map((item) => {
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
            id: 'primar-ueberblick',
            label: 'Überblick',
            icon: icon(ChartColumn),
            color: 'var(--chart-2)',
            items: [
                {
                    id: 'primar-statistik',
                    label: 'Statistik',
                    href: '/primar/statistik',
                    icon: icon(ChartColumn),
                },
                {
                    id: 'primar-ablauf',
                    label: 'Ablauf',
                    href: '/primar/ablauf',
                    icon: icon(Workflow),
                },
                {
                    id: 'primar-terminplan',
                    label: 'Terminplan',
                    href: '/primar/terminplan',
                    icon: icon(CalendarDays),
                },
            ],
        },
        {
            id: 'primar',
            label: 'Schulverwaltung',
            short: 'Schule',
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
                    id: 'primar-kinder',
                    label: 'Lernende',
                    href: '/primar/aktuell/kinder',
                    icon: icon(Users),
                },
                {
                    id: 'primar-klassen',
                    label: 'Schulhäuser und Klassen',
                    href: '/primar/aktuell/klassen',
                    icon: icon(School),
                },
                {
                    id: 'primar-liste',
                    label: 'Klassenlisten importieren',
                    href: '/primar/aktuell/liste',
                    icon: icon(Upload),
                },
                {
                    id: 'primar-gemeinde',
                    label: 'Schulgemeinde',
                    href: '/primar/gemeinde',
                    icon: icon(Building2),
                },
            ],
        },
    ];
}

/** Hauptmenü «Zuteilung» der Klassenlehrperson und darin die geöffnete Person (#919) */
export const TEACHER_PLACEMENT = 'klp-zuteilung-bereich';
export const TEACHER_STUDENT = 'klp-kind';

/**
 * Seitenleiste der Klassenlehrperson (#673, #919): nur ihre Aufgaben, keine Seite der Verwaltung. «Zuteilung» ist ein eigener
 * Bereich; die Schritte der geöffneten Person ergänzt `withFormSteps`. Terminfenster und Elterninfo nur mit eingeschaltetem
 * Elternzugang.
 */
export function teacherNav(parents: boolean): NavGroup[] {
    return [
        {
            id: 'klp-uebertritt',
            label: 'Übertritt',
            icon: icon(ArrowRightLeft),
            color: 'var(--chart-1)',
            items: [
                {
                    id: 'klp-start',
                    label: 'Übersicht',
                    href: '/uebertritt/uebersicht',
                    icon: icon(LayoutDashboard),
                },
                {
                    id: 'klp-statistik',
                    label: 'Statistik',
                    href: '/uebertritt/statistik',
                    icon: icon(ChartColumn),
                },
                {
                    id: 'klp-ablauf',
                    label: 'Ablauf',
                    href: '/uebertritt/ablauf',
                    icon: icon(Workflow),
                },
                {
                    id: 'klp-terminplan',
                    label: 'Terminplan',
                    href: '/uebertritt/terminplan',
                    icon: icon(CalendarDays),
                },
            ],
        },
        {
            id: TEACHER_PLACEMENT,
            label: 'Zuteilung',
            icon: icon(Layers),
            color: 'var(--chart-1)',
            items: [
                {
                    id: 'klp-zuteilung',
                    label: 'Provisorische Zuteilung',
                    href: '/uebertritt/zuteilung',
                    icon: icon(ListChecks),
                },
            ],
        },
        ...(parents
            ? [
                  {
                      id: 'klp-terminfenster',
                      label: 'Terminfenster',
                      href: '/uebertritt/terminfenster',
                      icon: icon(CalendarRange),
                      color: 'var(--chart-1)',
                  },
                  {
                      id: 'klp-eltern',
                      label: 'Elterninfo',
                      href: '/uebertritt/eltern',
                      icon: icon(Mail),
                      color: 'var(--chart-1)',
                  },
              ]
            : []),
        {
            id: 'klp-gespraeche',
            label: 'Gespräche planen',
            href: '/uebertritt/gespraeche',
            icon: icon(MessagesSquare),
            color: 'var(--chart-1)',
        },
        {
            id: 'klp-leitfaden',
            label: 'Leitfaden',
            href: '/uebertritt/leitfaden',
            icon: icon(BookOpen),
            color: 'var(--chart-1)',
        },
    ];
}

/** Treffer für die aktuelle Seite: Eintrag und Pfad von der Gruppe bis zum Eintrag. */
/**
 * Seiten ohne eigenen Menüeintrag, die fachlich unter einem Eintrag liegen (Pfad und markierter Eintrag, §2.17):
 * Klasse und Kind gehören zu «Klassen und Zugänge», Importe zu «Klassenlisten importieren», Klassenlisten der Sek zu
 * «Listenansicht».
 */
const ALIASES: Record<string, string[]> = {
    'zuteilung-klassen': ['/verwaltung/klassen', '/verwaltung/kinder'],
    import: ['/verwaltung/importe'],
    'klasseneinteilung-liste': ['/verwaltung/sek-klassen'],
    'primar-start': ['/primar/einschulungen'],
    'primar-liste': ['/primar/importe'],
    'klp-start': ['/uebertritt/unterschriften'],
    'klp-zuteilung': ['/uebertritt/kinder'],
};

/**
 * Seiten einer Einschulung, die unter «Zuteilung» stehen (#192): Adresse mit Einschulungs-ID, darum als Muster. Der
 * Treffer ist länger als «/verwaltung/einschulungen» und gewinnt damit vor «Vorbereitung und Planung».
 */
const ROUND_PAGE = '^/verwaltung/einschulungen/[0-9a-f-]{36}/';
const PATTERN_ALIASES: Record<string, RegExp[]> = {
    ablauf: [new RegExp(`${ROUND_PAGE}ablauf(/|$)`)],
    abschluss: [new RegExp(`${ROUND_PAGE}unterschriebene-entscheide(/|$)`)],
    // eigener Eintrag nur, wenn «Abschluss» fehlt (#732)
    'unterschriebene-entscheide': [
        new RegExp(`${ROUND_PAGE}unterschriebene-entscheide(/|$)`),
    ],
    import: [new RegExp(`${ROUND_PAGE}import(/|$)`)],
    'zuteilung-klassen': [new RegExp(`${ROUND_PAGE}klassen(/|$)`)],
    'zuteilung-pruefliste': [new RegExp(`${ROUND_PAGE}pruefliste(/|$)`)],
    vorschlaege: [new RegExp(`${ROUND_PAGE}vorschlaege(/|$)`)],
    elternzugaenge: [new RegExp(`${ROUND_PAGE}elternzugaenge(/|$)`)],
    elternmeldungen: [new RegExp(`${ROUND_PAGE}elternmeldungen(/|$)`)],
    'zuteilung-ze1': [new RegExp(`${ROUND_PAGE}pruefstand(/|$)`)],
    'zuteilung-ze2': [new RegExp(`${ROUND_PAGE}ze2(/|$)`)],
    'zuteilung-schulpflege': [new RegExp(`${ROUND_PAGE}schulpflege(/|$)`)],
    'zuteilung-wuensche': [new RegExp(`${ROUND_PAGE}zuteilungswuensche(/|$)`)],
    'sek-klassen': [new RegExp(`${ROUND_PAGE}sek-klassen(/|$)`)],
    'schulhaus-regeln': [new RegExp(`${ROUND_PAGE}schulhaus-regeln(/|$)`)],
    // Liste, Planer und «Stand der Einteilung»: der längere Treffer (…/planer, …/uebersicht) gewinnt
    'klasseneinteilung-liste': [
        new RegExp(`${ROUND_PAGE}klasseneinteilung(/|$)`),
    ],
    klassenplaner: [
        new RegExp(`${ROUND_PAGE}klasseneinteilung/(planer|varianten)(/|$)`),
    ],
    'einteilung-stand': [
        new RegExp(`${ROUND_PAGE}klasseneinteilung/uebersicht(/|$)`),
    ],
    'escola-sammellauf': [
        new RegExp(
            '^/verwaltung/escola/einschulungen/[0-9a-f-]{36}/sammellauf(/|$)',
        ),
    ],
    'primar-kinder': [
        new RegExp('^/primar/einschulungen/[0-9a-f-]{36}/kinder(/|$)'),
    ],
    'primar-klassen': [
        new RegExp('^/primar/einschulungen/[0-9a-f-]{36}/klassen(/|$)'),
    ],
    'primar-liste': [
        new RegExp('^/primar/einschulungen/[0-9a-f-]{36}/liste(/|$)'),
    ],
};

export type NavMatch = {
    id: string;
    /** Adresse des Eintrags */
    href: string;
    trail: { label: string; href?: string }[];
};

/** Pfad für `matchNav`; ein Kind im Prüfmodus gehört zu der Prüfliste, aus der es geöffnet wurde, statt zu den Klassen. */
export function navPath({
    url,
    props,
}: {
    url: string;
    props: { [key: string]: unknown };
}): string {
    const queue = props.review_queue as { list_url: string } | null | undefined;

    return (queue?.list_url ?? url).split('?')[0];
}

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
