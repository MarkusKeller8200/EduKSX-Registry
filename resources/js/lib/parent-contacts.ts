import type { StateTone } from '@/components/state-badge';
import type { Guardian } from '@/types/parent-info';

/** Erreichbarkeit einer erziehungsberechtigten Person; jede zählt genau einmal. */
export type Reach =
    | 'open'
    | 'requested'
    | 'confirmed'
    | 'no_email'
    | 'excluded';

export const REACH: Record<Reach, { label: string; tone: StateTone }> = {
    open: { label: 'nicht bestätigt', tone: 'yellow' },
    requested: { label: 'angefragt', tone: 'blue' },
    confirmed: { label: 'bestätigt', tone: 'green' },
    no_email: { label: 'ohne E-Mail', tone: 'gray' },
    excluded: { label: 'kein Elternzugang', tone: 'gray' },
};

/** Immer sichtbar; die übrigen erst, wenn sie vorkommen */
const ALWAYS: Reach[] = ['open', 'requested', 'confirmed'];

export function reachOf(guardian: Guardian): Reach {
    if (guardian.no_access) {
        return 'excluded';
    }
    if (!guardian.has_email) {
        return 'no_email';
    }
    if (guardian.confirmed) {
        return 'confirmed';
    }

    return guardian.confirmation_pending ? 'requested' : 'open';
}

export function reachCounts(
    guardians: Guardian[],
): { reach: Reach; count: number }[] {
    return (Object.keys(REACH) as Reach[])
        .map((reach) => ({
            reach,
            count: guardians.filter((g) => reachOf(g) === reach).length,
        }))
        .filter(({ reach, count }) => count > 0 || ALWAYS.includes(reach));
}

/** Stand der drei Schritte; ohne E-Mail-Adresse oder mit Vermerk gibt es keinen Zugang */
export function accessSteps(guardians: Guardian[]) {
    const eligible = guardians.filter(
        (g) => !['no_email', 'excluded'].includes(reachOf(g)),
    );
    const done = (test: (g: Guardian) => boolean) =>
        eligible.filter(test).length;

    return {
        total: eligible.length,
        confirm: done((g) => g.confirmed),
        letter: done((g) => g.confirmed && g.has_code),
        link: done((g) => g.confirmed && g.link_active),
    };
}

const SHORT: Record<string, string> = {
    'Bestätigung anfordern': 'Anfrage senden',
    'Zugang widerrufen …': 'Widerrufen …',
};

export type ContactAction =
    | 'confirm'
    | 'send'
    | 'letter'
    | 'new_code'
    | 'revoke'
    | 'no_access';

export type ContactActionItem = {
    kind: ContactAction;
    label: string;
    /** kurze Form für die Knöpfe in «Klassisch» */
    short: string;
    /** nächster Schritt dieser Person, als Knopf in der Zeile */
    primary: boolean;
    destructive: boolean;
};

/**
 * Was bei dieser Person möglich ist; höchstens ein nächster Schritt. Bei gesperrtem oder widerrufenem Zugang gibt es keinen:
 * Dort entscheidet die Lehrperson selbst. «…» am Ende: Es folgt eine Rückfrage.
 */
export function contactActions(g: Guardian): ContactActionItem[] {
    if (g.no_access) {
        return [];
    }
    const settled = g.locked || g.state === 'revoked';
    const next: ContactAction | null = settled
        ? null
        : g.has_email && !g.confirmed
          ? 'confirm'
          : !g.has_code
            ? 'letter'
            : g.confirmed && !g.link_active
              ? 'send'
              : null;
    const items: [ContactAction, string, boolean][] = [
        [
            'confirm',
            g.confirmation_pending
                ? 'Erneut anfordern'
                : 'Bestätigung anfordern',
            g.has_email && !g.confirmed,
        ],
        [
            'letter',
            g.confirmed ? 'Codebrief drucken' : 'Brief ohne Code',
            !g.has_code,
        ],
        [
            'send',
            g.link_active ? 'Neuen Link senden' : 'Link senden',
            g.confirmed && !g.locked,
        ],
        ['new_code', 'Neuer Code …', g.has_code],
        ['revoke', 'Zugang widerrufen …', g.link_active || g.has_code],
        ['no_access', 'Kein Zugang …', true],
    ];

    return items
        .filter(([, , possible]) => possible)
        .map(([kind, label]) => ({
            kind,
            label,
            short: SHORT[label] ?? label,
            primary: kind === next,
            destructive: kind === 'revoke' || kind === 'no_access',
        }));
}

/** Warum es bei dieser Person nicht weitergeht, sonst null */
export function contactNote(g: Guardian): string | null {
    if (g.no_access) {
        return 'Den Vermerk entfernt die Schulverwaltung.';
    }

    return g.locked
        ? 'Entsperren kann nur die Verwaltung der Sekundarschule.'
        : null;
}
