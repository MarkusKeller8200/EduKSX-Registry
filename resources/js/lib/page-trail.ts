import type { TrailItem } from '@/components/page-trail';

/**
 * Pfade der Layouts ohne Seitenleiste (#302). Reine Funktionen aus Adresse und Titel, damit sie ohne Browser prüfbar
 * sind. Die Seitenleisten-Bereiche (Verwaltung, Admin, Primar) leiten ihren Pfad aus dem Menü ab (`matchNav`).
 */

const START: TrailItem = { label: 'Start', href: '/' };
const INFO: TrailItem = { label: 'Info', href: '/info' };

/** Kurze Beschriftungen der Info-Seiten; die langen Seitentitel stehen im h1. */
const INFO_LABELS: Record<string, string> = {
    '/info/eltern': 'Eltern',
    '/info/lehrpersonen': 'Lehrpersonen',
    '/info/lehrpersonen/details': 'Leitfaden',
    '/info/primarschulverwaltung': 'Primarschulverwaltung',
    '/info/verwaltung': 'Verwaltung',
    '/info/schritte': 'Schritte',
};

/** Seitentitel ohne Anhang des Bereichs (« – Übertritt», « – Zugang Übertritt»). */
function short(title: string): string {
    return title.replace(/ – .*$/, '').trim();
}

/** Info-Seiten, Hilfe, Rechtliches und Demo (InfoLayout): Start › Info › … › Seite */
export function infoTrail(path: string, title: string): TrailItem[] {
    if (path === '/info') {
        return [START, { label: INFO.label }];
    }
    if (path === '/info/lehrpersonen/details') {
        return [
            START,
            INFO,
            { label: 'Lehrpersonen', href: '/info/lehrpersonen' },
            { label: INFO_LABELS[path] },
        ];
    }
    if (path.startsWith('/info/')) {
        return [START, INFO, { label: INFO_LABELS[path] ?? title }];
    }
    if (path === '/demo') {
        return [START, { label: 'Demo' }];
    }
    if (path.startsWith('/demo/postfach/')) {
        return [
            START,
            { label: 'Demo', href: '/demo' },
            { label: 'Postfach', href: '/demo/postfach' },
            { label: 'Mail' },
        ];
    }
    if (path.startsWith('/demo/')) {
        return [START, { label: 'Demo', href: '/demo' }, { label: title }];
    }

    return [START, { label: title }];
}

/** Menü eines Zugangs: Adresse, Beschriftung und Unteradressen, die zum Eintrag gehören. */
export type TrailNavItem = {
    href: string;
    label: string;
    also?: string | null;
};

/**
 * Lehrpersonenzugang (TransitionLayout): Übertritt › Menüpunkt bzw. Übertritt › Übersicht › Formular › Rückseite.
 * Unterseiten ohne eigenen Menüpunkt hängen unter «Übersicht», ihr letzter Eintrag ist der Seitentitel.
 */
export function transitionTrail(
    path: string,
    title: string,
    nav: TrailNavItem[],
): TrailItem[] {
    const root: TrailItem = { label: 'Übertritt', href: nav[0]?.href };
    const entry = nav.find((item) => item.href === path);
    if (entry) {
        return [root, { label: entry.label }];
    }
    const overview: TrailItem = {
        label: nav[0]?.label ?? 'Übersicht',
        href: nav[0]?.href,
    };
    const student = /^\/uebertritt\/kinder\/([^/]+)(\/.*)?$/.exec(path);
    if (student) {
        if (!student[2]) {
            return [root, overview, { label: 'Formular' }];
        }

        return [
            root,
            overview,
            { label: 'Formular', href: `/uebertritt/kinder/${student[1]}` },
            {
                label:
                    // fest, nie aus dem Titel: kein Kindername im Pfad (privacy-reviewer, IDG § 8)
                    student[2] === '/rueckseite' ? 'Rückseite' : 'Seite',
            },
        ];
    }
    const parent = nav.find((item) => path.startsWith(`${item.href}/`));
    if (parent) {
        return [
            root,
            { label: parent.label, href: parent.href },
            { label: title },
        ];
    }

    return [root, { label: title }];
}

/** Elternzugang (ParentLayout, nur angemeldet): Elternzugang › Menüpunkt */
export function parentTrail(
    path: string,
    title: string,
    nav: TrailNavItem[],
): TrailItem[] {
    const root: TrailItem = { label: 'Elternzugang', href: nav[0]?.href };
    const entry = nav.find((item) => item.href === path);

    return [root, { label: entry?.label ?? (short(title) || 'Seite') }];
}
