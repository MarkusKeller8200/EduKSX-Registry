import type { ReviewClass, ReviewMunicipality } from '@/types/class-review';
import { formatDate } from '@/types/shared';

/** Hinweis des Servers, der nicht sperrt */
const DOMAIN_ISSUE = 'Domain nicht freigegeben';

/** Zahl mit Einzahl oder Mehrzahl ausgeschrieben, z. B. «1 Einladung», «3 Einladungen» */
export function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

/** Adressen, die eine Bestätigung sperren (fehlt oder ungültig) */
export const brokenAddresses = (m: ReviewMunicipality) =>
    m.address_issues.filter((i) => i.issue !== DOMAIN_ISSUE);

/** Lehrpersonen mit nicht freigegebener Domain */
export const foreignDomains = (m: ReviewMunicipality) =>
    m.address_issues.filter((i) => i.issue === DOMAIN_ISSUE);

/** Hinweise zu Adressen einer Klasse ohne Namen, für Personen ohne das Recht für die Adressen */
export const issuesOfClass = (m: ReviewMunicipality, klass: ReviewClass) => [
    ...new Set(
        m.address_issues
            .filter((i) => i.classes.split(', ').includes(klass.name))
            .map((i) => i.issue),
    ),
];

/** Dieselbe Ursache zählt einmal, z. B. eine Domain für mehrere Lehrpersonen. */
export function findings(m: ReviewMunicipality): {
    errors: number;
    hints: number;
} {
    return {
        errors: [
            m.unassigned_count > 0,
            m.classes_without_teacher.length > 0,
            brokenAddresses(m).length > 0,
        ].filter(Boolean).length,
        hints:
            // ohne das Recht für die Adressen sind die Domains nicht bekannt, nur dass es welche gibt
            (m.domains.length || Math.min(1, foreignDomains(m).length)) +
            m.duplicates.length +
            Math.min(1, m.parent_address_count),
    };
}

export type Check = { key: string; ok: boolean; error: boolean; text: string };

/** Alle Prüfungen einer Schulgemeinde mit Ergebnis */
export function checks(m: ReviewMunicipality): Check[] {
    const empty = m.classes_without_teacher.length;
    const broken = brokenAddresses(m).length;
    const foreign = foreignDomains(m).length;
    const check = (key: string, count: number, good: string, bad: string) => ({
        key,
        ok: count === 0,
        error: ['students', 'classes', 'addresses'].includes(key),
        text: count === 0 ? good : bad,
    });

    return [
        check(
            'students',
            m.unassigned_count,
            'Alle Kinder in einer Klasse',
            plural(
                m.unassigned_count,
                'Kind ohne Klasse',
                'Kinder ohne Klasse',
            ),
        ),
        check(
            'classes',
            empty,
            'Alle Klassen besetzt',
            plural(empty, 'Klasse ohne Lehrperson', 'Klassen ohne Lehrperson'),
        ),
        check(
            'addresses',
            broken,
            'Adressen gültig',
            plural(
                broken,
                'Adresse fehlt oder ist ungültig',
                'Adressen fehlen oder sind ungültig',
            ),
        ),
        check(
            'domains',
            foreign,
            'Domains freigegeben',
            plural(
                foreign,
                'Adresse mit nicht freigegebener Domain',
                'Adressen mit nicht freigegebener Domain',
            ),
        ),
        check(
            'duplicates',
            m.duplicates.length,
            'Keine Dubletten',
            plural(
                m.duplicates.length,
                'mögliche Dublette',
                'mögliche Dubletten',
            ),
        ),
        check(
            'parents',
            m.parent_address_count,
            'Elternadressen unauffällig',
            `Elternadressen bei ${plural(m.parent_address_count, 'Kind', 'Kindern')} prüfen`,
        ),
    ];
}

/** «Geprüft am 27.12.2026 von …», oder null ohne Bestätigung */
export function reviewedText({ review }: ReviewMunicipality): string | null {
    return review.reviewed_at === null
        ? null
        : `am ${formatDate(review.reviewed_at)}${review.reviewer ? ` von ${review.reviewer}` : ''}`;
}

/** Warum sich (noch) nicht bestätigen lässt, oder null */
export function confirmBlocked(m: ReviewMunicipality): string | null {
    return m.status !== 'checked' && findings(m).errors > 0
        ? 'Bestätigen ist möglich, sobald die Fehler korrigiert sind.'
        : null;
}

export const LEGACY_CHANGES =
    'Bei dieser früheren Bestätigung ist nicht festgehalten, was sich sonst geändert hat. Bitte die ganze Schulgemeinde prüfen.';
