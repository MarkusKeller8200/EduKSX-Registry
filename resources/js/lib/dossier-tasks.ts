import type { DossierProps } from '@/types/dossier';

export const DOSSIER_TABS = [
    'uebersicht',
    'personalien',
    'eltern',
    'zuteilung',
    'dokumente',
    'verwaltung',
] as const;
export type DossierTab = (typeof DOSSIER_TABS)[number];

export type DossierTask = {
    id: string;
    text: string;
    tab: DossierTab;
    /** Kennung der Überschrift, zu der die Aufgabe führt */
    anchor: string;
};

type SignatureKind = 'form' | 'ze2' | 'special_needs';

/** Was die angemeldete Person hier tun darf; eine Aufgabe ohne das Recht dazu wäre keine. */
export type DossierRights = {
    review: boolean;
    contacts: boolean;
    decideWishes: boolean;
    board: boolean;
    signatures: (kind: SignatureKind) => boolean;
    /** Deepsign eingeschaltet: Ein gescheiterter Versand lässt sich wiederholen */
    deepsign: boolean;
};

type Source = Pick<
    DossierProps,
    | 'review'
    | 'wishes'
    | 'class_assignment'
    | 'signatures'
    | 'social_security_number'
    | 'similar_addresses'
    | 'contact_protected'
    | 'board'
    | 'not_entering'
    | 'form_paper_confirmed_on'
    | 'paper_confirmed'
    | 'decisions'
    | 'round_closed'
>;

const REVIEW_TEXT: Partial<Record<Source['review']['state'], string>> = {
    unreviewed: 'Formular prüfen',
    answered: 'Antwort auf die Rückfrage prüfen',
    changed: 'Geändertes Formular erneut prüfen',
};

/** Schon vor Ort oder auf Papier unterschrieben? Dann braucht es digital nichts mehr, auch wenn ein früherer Versand gescheitert ist. */
export function signedElsewhere(
    source: Pick<
        Source,
        | 'signatures'
        | 'form_paper_confirmed_on'
        | 'paper_confirmed'
        | 'decisions'
    >,
    kind: SignatureKind,
): boolean {
    if (source.signatures[kind]?.onsite_signed_on) {
        return true;
    }
    if (kind === 'form') {
        return source.form_paper_confirmed_on !== null;
    }

    return kind === 'special_needs'
        ? source.paper_confirmed
        : (source.decisions ?? []).some(
              (d) => d.stage === 2 && d.paper_received_on !== null,
          );
}

/**
 * Offene Aufgaben eines Dossiers (#999) in der Reihenfolge der Register. Berechnet aus dem, was die Seite ohnehin zeigt; nichts
 * davon wird gespeichert. Wartet das Dossier auf jemand anderen, z. B. auf eine Antwort, ist das keine Aufgabe.
 */
export function dossierTasks(
    source: Source,
    rights: DossierRights,
): DossierTask[] {
    if (source.not_entering.at !== null) {
        return [];
    }
    const tasks: DossierTask[] = [];
    const ssn = source.social_security_number;
    if (
        ssn.editable &&
        (ssn.problem !== null || ssn.duplicates.length > 0 || ssn.note !== null)
    ) {
        tasks.push({
            id: 'ahv',
            text: 'AHV-Nummer prüfen',
            tab: 'personalien',
            anchor: 'ahv-heading',
        });
    }
    if (
        rights.contacts &&
        source.contact_protected === false &&
        source.similar_addresses.length > 0
    ) {
        tasks.push({
            id: 'address',
            text: 'Ähnliche Adressen vergleichen',
            tab: 'personalien',
            anchor: 'contact-heading',
        });
    }
    if (source.board !== null && rights.board) {
        const text =
            source.board.referred_on === null
                ? 'Überweisung an die Schulpflege erfassen'
                : source.board.decided_on !== null &&
                    source.board.notified_on === null
                  ? 'Eröffnung des Entscheids der Schulpflege erfassen'
                  : null;
        if (text !== null) {
            tasks.push({
                id: 'board',
                text,
                tab: 'zuteilung',
                anchor: 'board-heading',
            });
        }
    }
    if (source.class_assignment?.division_changed) {
        tasks.push({
            id: 'class',
            text: 'Klasseneinteilung prüfen, die Abteilung hat geändert',
            tab: 'zuteilung',
            anchor: 'class-assignment-heading',
        });
    }
    const wishes = rights.decideWishes
        ? (source.wishes ?? []).filter((w) => w.outcome === 'open').length
        : 0;
    if (wishes > 0) {
        tasks.push({
            id: 'wishes',
            text:
                wishes === 1
                    ? 'Offenen Wunsch prüfen'
                    : `${wishes} offene Wünsche prüfen`,
            tab: 'zuteilung',
            anchor: 'wishes-heading',
        });
    }
    for (const kind of ['form', 'ze2', 'special_needs'] as const) {
        const signature = source.signatures[kind];
        const solvable =
            signature?.withdrawable ||
            (rights.deepsign && !source.round_closed);
        if (
            signature?.failure &&
            solvable &&
            rights.signatures(kind) &&
            !signedElsewhere(source, kind)
        ) {
            tasks.push({
                id: `signature-${kind}`,
                text: `Unterschrift prüfen: ${signature.label}`,
                tab: 'dokumente',
                anchor: 'signature-heading',
            });
        }
    }
    const review = REVIEW_TEXT[source.review.state];
    if (rights.review && review) {
        tasks.push({
            id: 'review',
            text: review,
            tab: 'verwaltung',
            anchor: 'review-heading',
        });
    }

    return tasks;
}
