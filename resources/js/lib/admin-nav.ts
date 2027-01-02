/**
 * Menü der Administration (#39, KONZEPT-ADMIN §2) nach dem Vorbild des Glossary. Ein Eintrag erscheint nur mit dem
 * nötigen Recht; geprüft wird das Recht, nie der Rollenname. `ready: false` = Seite folgt (sichtbar, nicht anklickbar).
 */
export type AdminNavItem = {
    href: string;
    label: string;
    /** Recht aus config/eduksx.php (access); null = für alle mit «Administration öffnen». */
    recht: string | null;
    /** zweites nötiges Recht */
    auch?: string;
    ready: boolean;
    /** auch ohne «Administration öffnen» erreichbar */
    standalone?: boolean;
    /** Unterseiten (folgen mit den eigenen Issues). */
    children?: { href: string; label: string; recht: string }[];
};

// Statistik und Primarschulgemeinden stehen seit #155 unter Verwaltung › «Vorbereitung und Planung» (gleiche Rechte).
export const ADMIN_NAV: AdminNavItem[] = [
    { href: '/admin', label: 'Übersicht', recht: null, ready: true },
    {
        href: '/admin/einstellungen',
        label: 'Einstellungen',
        recht: 'settings.write',
        ready: true,
        children: [
            {
                href: '/admin/einstellungen',
                label: 'Einstellungen',
                recht: 'settings.write',
            },
            {
                href: '/admin/einstellungen/bestaetigungen',
                label: 'Bestätigungen',
                recht: 'settings.write',
            },
            { href: '/admin/system', label: 'System', recht: 'system.read' },
            // eigenes Recht, nicht system.read (KONZEPT-ADMIN AD12, Auflage 89); admin, nie in Produktion (2026-12-07)
            {
                href: '/admin/entwickler',
                label: 'Entwickler',
                recht: 'developer.read',
            },
            // Umgebungsvariablen (#311): Geheimnisse verborgen, frischer zweiter Faktor
            {
                href: '/admin/entwickler/umgebung',
                label: 'Umgebungsvariablen',
                recht: 'developer.read',
            },
        ],
    },
    // Standardwerte (#960): was EduKSX mitliefert und was die Schule angepasst hat
    {
        href: '/admin/standardwerte',
        label: 'Standardwerte',
        recht: 'settings.write',
        ready: true,
    },
    // Mail - Kommunikation (#315, Wunsch Markus 14.12.2026): alles rund um Mails an einem Ort
    {
        href: '/admin/mail',
        label: 'Mail - Kommunikation',
        recht: 'settings.write',
        ready: true,
        children: [
            {
                href: '/admin/mail/verbindungen',
                label: 'Verbindungen',
                recht: 'settings.write',
            },
            {
                href: '/admin/mail/versand',
                label: 'Versand nach Mailart',
                recht: 'settings.write',
            },
            {
                href: '/admin/mail/vorlagen',
                label: 'Vorlagen',
                recht: 'settings.write',
            },
            {
                href: '/admin/mail/dokumente',
                label: 'Dokumente',
                recht: 'settings.write',
            },
            {
                href: '/admin/mail/protokoll',
                label: 'Mail-Protokoll',
                recht: 'system.read',
            },
        ],
    },
    {
        href: '/admin/servicekonten',
        label: 'Servicekonten',
        recht: 'service_accounts.manage',
        ready: false,
    },
    {
        href: '/admin/benutzer',
        label: 'Benutzer',
        recht: 'users.manage',
        ready: true,
        children: [
            {
                href: '/admin/benutzer',
                label: 'Benutzer',
                recht: 'users.manage',
            },
        ],
    },
    // Liste aller erfassten Personen (#1024): nur mit der Zusatzrolle «Auskunft», auch ohne «Administration öffnen»
    {
        href: '/admin/personen',
        label: 'Personen und Auskunft',
        recht: 'subject_access.export',
        ready: true,
        standalone: true,
    },
    {
        href: '/admin/rollen',
        label: 'Rollen und Berechtigungen',
        recht: 'users.manage',
        ready: true,
        children: [
            {
                href: '/admin/rollen',
                label: 'Rollen und Rechte',
                recht: 'users.manage',
            },
            {
                href: '/admin/rollen/seiten',
                label: 'Zugriff je Seite',
                recht: 'users.manage',
            },
        ],
    },
    // Entscheid S4: auch die Schulleitung bestätigt Rollenanträge, ohne Benutzerverwaltung
    {
        href: '/admin/rollenantraege',
        label: 'Rollenanträge',
        recht: 'roles.confirm',
        ready: true,
    },
    // Ferien je Schuljahr (#966)
    {
        href: '/admin/ferien',
        label: 'Ferien',
        recht: 'settings.write',
        ready: true,
    },
    // Vorgaben vor echten Daten (#1070): auf einer neuen Instanz der erste Schritt
    {
        href: '/admin/vorgaben',
        label: 'Vorgaben',
        recht: 'settings.write',
        auch: 'users.manage',
        ready: true,
    },
    {
        href: '/admin/vorabkontrolle',
        label: 'Vorabkontrolle',
        recht: 'settings.write',
        auch: 'users.manage',
        ready: true,
    },
    // Betriebsvertrag (#1061)
    {
        href: '/admin/betriebsvertrag',
        label: 'Betriebsvertrag',
        recht: 'settings.write',
        auch: 'users.manage',
        ready: true,
    },
    // Länder und Sprachen (#965)
    {
        href: '/admin/listen',
        label: 'Länder und Sprachen',
        recht: 'settings.write',
        ready: true,
    },
    // Übersetzungen des Elternzugangs (#968)
    {
        href: '/admin/uebersetzungen',
        label: 'Übersetzungen',
        recht: 'settings.write',
        ready: true,
    },
    // Titelbilder (#655, #932): ohne Personendaten, darum ansehen nur mit «Administration öffnen»; austauschen mit `settings.write`
    {
        href: '/admin/titelbilder',
        label: 'Titelbilder',
        recht: null,
        ready: true,
    },
    // Sitemap (#238, #304) auch unter Administration: dieselbe Seite wie im Personenmenü (/sitemap, für alle Angemeldeten)
    { href: '/sitemap', label: 'Sitemap', recht: null, ready: true },
];

/**
 * Einträge, die die Person mit ihren Rechten sieht: mit dem Recht des Eintrags oder dem Recht mindestens einer
 * Unterseite (z. B. «Einstellungen» nur mit `system.read`). Unterseiten ohne Recht werden entfernt.
 */
export function visibleAdminNav(
    can: Record<string, boolean> | undefined,
): AdminNavItem[] {
    const allowed = (recht: string | null): boolean =>
        recht === null || can?.[recht] === true;
    const entries =
        can?.['administration.access'] === true
            ? ADMIN_NAV
            : ADMIN_NAV.filter((item) => item.standalone);

    return entries.flatMap((item) => {
        if (!allowed(item.auch ?? null)) {
            return [];
        }
        const children = item.children?.filter((child) => allowed(child.recht));
        if (!allowed(item.recht) && (children ?? []).length === 0) {
            return [];
        }

        return [{ ...item, children }];
    });
}
