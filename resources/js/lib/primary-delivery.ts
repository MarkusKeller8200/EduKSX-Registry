import { formatDate } from '@/types/shared';

/** Stand der Datenlieferung aus Sicht der Primarschulgemeinde (`PrimaryDeliveryState`, #903) */
export type PrimaryDeliveryState =
    | 'not_started'
    | 'in_progress'
    | 'incomplete'
    | 'overdue'
    | 'completed'
    | 'expired';

export type PrimaryDelivery = {
    round: { id: string; name: string };
    state: PrimaryDeliveryState;
    due_on: string;
    delivered_on: string | null;
    completed_on: string | null;
    /** Zahlen erst nach der ersten Lieferung */
    classes: number | null;
    students: number | null;
    unassigned: number | null;
    bista_incomplete: number | null;
    /** Frist samt 30 Tagen abgelaufen: geschlossen, bis die Sekundarschule eine neue Frist setzt */
    expired: boolean;
    /** angefangener Import vor der ersten Lieferung */
    continue_url: string | null;
    upload_url: string;
    students_url: string;
    classes_url: string;
};

export type DeliveryAction = {
    kind: 'import' | 'students' | 'classes';
    label: string;
    href: string;
    /** öffnet eine abgeschlossene Lieferung wieder: zuerst nachfragen */
    asks?: boolean;
};

/** Hervorgehobene Aktion zum Stand: immer das, was als Nächstes zu tun ist. */
export function mainAction(d: PrimaryDelivery): DeliveryAction {
    const students = (label: string, suffix = ''): DeliveryAction => ({
        kind: 'students',
        label,
        href: d.students_url + suffix,
    });
    if (d.state === 'completed' || d.state === 'expired') {
        return students('Lernende prüfen');
    }
    if (d.delivered_on === null) {
        return d.continue_url !== null
            ? { kind: 'import', label: 'Daten ergänzen', href: d.continue_url }
            : {
                  kind: 'import',
                  label: 'Klassenlisten importieren',
                  href: d.upload_url,
              };
    }
    // auch nach der Frist: Mit Lücken lässt sich die Lieferung nicht abschliessen
    if ((d.bista_incomplete ?? 0) > 0) {
        return students('Fehlende Angaben prüfen', '?fehlend=1');
    }

    return d.state === 'in_progress' && (d.unassigned ?? 0) > 0
        ? students('Daten ergänzen', '#ohne')
        : students('Lieferung abschliessen', '#abschliessen');
}

/** Die übrigen Hauptfunktionen: Lernende, Schulhäuser und Klassen, Klassenlisten importieren. */
export function otherActions(d: PrimaryDelivery): DeliveryAction[] {
    const main = mainAction(d).kind;
    const actions: DeliveryAction[] = [
        {
            kind: 'students',
            label:
                d.delivered_on === null
                    ? 'Lernende von Hand erfassen'
                    : 'Lernende prüfen',
            href: d.students_url,
        },
        {
            kind: 'classes',
            label: 'Schulhäuser und Klassen',
            href: d.classes_url,
        },
    ];
    if (!d.expired) {
        actions.push({
            kind: 'import',
            label:
                d.delivered_on === null
                    ? 'Klassenlisten importieren'
                    : 'Klassenliste erneut importieren',
            href: d.upload_url,
            asks: d.completed_on !== null,
        });
    }

    return actions.filter((action) => action.kind !== main);
}

const lernende = (count: number) =>
    `${count} ${count === 1 ? 'lernenden Person' : 'Lernenden'}`;

/** Was zum Stand zu wissen ist, in einem oder zwei Sätzen; null = nichts zu sagen. */
export function deliveryHint(d: PrimaryDelivery): string | null {
    const open = [
        (d.bista_incomplete ?? 0) > 0
            ? `Bei ${lernende(d.bista_incomplete ?? 0)} fehlen Angaben.`
            : null,
        (d.unassigned ?? 0) > 0 ? `${d.unassigned} ohne Klasse.` : null,
    ].filter((text) => text !== null);
    switch (d.state) {
        case 'completed':
            return d.delivered_on === null
                ? null
                : `Liste geliefert am ${formatDate(d.delivered_on)}.`;
        case 'expired':
            return 'Die Lieferung ist geschlossen. Für Änderungen braucht es eine neue Frist der Sekundarschule.';
        case 'overdue':
            return [
                `Die Frist war am ${formatDate(d.due_on)}.`,
                ...open,
                d.delivered_on === null
                    ? 'Sie können die Liste trotzdem noch importieren.'
                    : open.length > 0
                      ? 'Bitte ergänzen und die Lieferung abschliessen.'
                      : 'Bitte schliessen Sie die Lieferung ab.',
            ].join(' ');
        case 'not_started':
            return 'Noch keine Liste geliefert.';
        case 'in_progress':
            return d.delivered_on === null
                ? 'Ein Import ist angefangen, aber noch nicht übernommen.'
                : open.length > 0
                  ? open.join(' ')
                  : 'Alle Angaben sind vollständig. Sie können die Lieferung abschliessen.';
        case 'incomplete':
            return open.join(' ');
    }
}
