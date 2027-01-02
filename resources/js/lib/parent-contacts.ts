import type { StateTone } from '@/components/state-badge';
import type { Guardian } from '@/types/parent-info';

/** Erreichbarkeit einer erziehungsberechtigten Person; jede zählt genau einmal. */
export type Reach =
    | 'open'
    | 'requested'
    | 'confirmed'
    | 'no_email'
    | 'no_delivery'
    | 'excluded';

export const REACH: Record<Reach, { label: string; tone: StateTone }> = {
    open: { label: 'nicht bestätigt', tone: 'yellow' },
    requested: { label: 'angefragt', tone: 'blue' },
    confirmed: { label: 'bestätigt', tone: 'green' },
    no_email: { label: 'ohne E-Mail', tone: 'gray' },
    no_delivery: { label: 'keine Zustellung', tone: 'gray' },
    excluded: { label: 'kein Elternzugang', tone: 'gray' },
};

/** Immer sichtbar; die übrigen erst, wenn sie vorkommen */
const ALWAYS: Reach[] = ['open', 'requested', 'confirmed'];

export function reachOf(guardian: Guardian): Reach {
    if (guardian.no_access) {
        return 'excluded';
    }
    if (guardian.no_delivery) {
        return 'no_delivery';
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
        (g) => !['no_email', 'no_delivery', 'excluded'].includes(reachOf(g)),
    );
    const done = (test: (g: Guardian) => boolean) =>
        eligible.filter(test).length;

    return {
        total: eligible.length,
        confirm: done((g) => g.confirmed),
        letter: done(
            (g) =>
                g.confirmed &&
                (g.has_code || (g.without_letter && g.state !== 'blocked')),
        ),
        link: done((g) => g.confirmed && g.link_active),
    };
}

const SHORT: Record<string, string> = {
    'Neuen Link senden …': 'Neuer Link …',
    'Bestätigung anfordern': 'Anfrage senden',
    'Ohne Brief anmelden …': 'Ohne Brief …',
    'Ohne Brief neu bestätigen …': 'Neu bestätigen …',
    'Auf Brief umstellen …': 'Auf Brief …',
    'Zugang widerrufen …': 'Widerrufen …',
    'Widerruf aufheben …': 'Aufheben …',
};

export type ContactAction =
    | 'confirm'
    | 'send'
    | 'letter'
    | 'new_code'
    | 'revoke'
    | 'restore'
    | 'without_letter'
    | 'with_letter'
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
 * Was bei dieser Person möglich ist; höchstens ein nächster Schritt. Bei gesperrtem oder widerrufenem Zugang
 * und bei «keine Zustellung» gibt es keinen: Dort entscheidet die Lehrperson selbst. «…» am Ende: Es folgt eine Rückfrage.
 */
export function contactActions(g: Guardian): ContactActionItem[] {
    if (g.no_access) {
        return [];
    }
    const revoked = g.state === 'revoked';
    const settled = g.locked || revoked || g.no_delivery;
    const next: ContactAction | null = settled
        ? null
        : g.state === 'blocked'
          ? g.without_letter_email !== null
              ? 'without_letter'
              : 'with_letter'
          : g.has_email && !g.confirmed
            ? 'confirm'
            : !g.has_code && !g.without_letter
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
            // widerrufen: zuerst den Widerruf aufheben (#694)
            g.has_email && !g.confirmed && !revoked,
        ],
        [
            'letter',
            g.confirmed ? 'Codebrief drucken' : 'Brief ohne Code',
            !g.has_code && !g.without_letter && !g.no_delivery && !revoked,
        ],
        [
            'send',
            g.link_active ? 'Neuen Link senden …' : 'Link senden',
            g.confirmed &&
                !g.locked &&
                !g.no_delivery &&
                !revoked &&
                g.state !== 'blocked',
        ],
        ['new_code', 'Neuer Code …', g.has_code && !g.no_delivery && !revoked],
        [
            'without_letter',
            g.without_letter
                ? 'Ohne Brief neu bestätigen …'
                : 'Ohne Brief anmelden …',
            g.without_letter_email !== null,
        ],
        ['with_letter', 'Auf Brief umstellen …', g.without_letter],
        [
            'revoke',
            'Zugang widerrufen …',
            g.link_active || g.has_code || g.without_letter,
        ],
        ['restore', 'Widerruf aufheben …', revoked],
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

    if (g.no_delivery) {
        return 'Weder E-Mail noch Brief, so vermerkt von der Verwaltung.';
    }

    if (g.locked) {
        return 'Entsperren kann nur die Verwaltung der Sekundarschule.';
    }

    if (g.state === 'blocked') {
        return g.without_letter_email !== null
            ? 'Die Anmeldung ohne Brief gilt 90 Tage und ist abgelaufen. Bitte neu bestätigen.'
            : 'Die Anmeldung ohne Brief ist zurzeit nicht möglich. Bitte verwenden Sie den Brief.';
    }

    return g.state === 'revoked'
        ? 'Für einen neuen Zugang zuerst den Widerruf aufheben.'
        : null;
}
