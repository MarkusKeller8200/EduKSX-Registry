/** Eingaben der Auskunft nach § 20 IDG (#1021); `subject` ist in der Schullaufbahn immer `learner`. */
export type RequestInput = {
    subject: string;
    requester: string | null;
    reference: string;
    confirmed: boolean;
    authority: boolean;
    copies: boolean;
    copiesConfirmed: boolean;
};

/** Nummer des Bereichs auf der Seite */
export type PartNumber = 1 | 2 | 3 | 4;

/** Bei der Auskunft über eine erziehungsberechtigte Person stellt sie das Gesuch selbst; Befugnis und Kopien entfallen. */
export const isGuardian = (subject: string): boolean =>
    subject.startsWith('guardian_');

/** wie im Server: 3 bis 50 Zeichen, mindestens eine Ziffer, keine Namen mit Umlauten oder Komma */
export const validReference = (value: string): boolean =>
    /^[A-Za-z0-9./\- ]{3,50}$/.test(value.trim()) && /[0-9]/.test(value);

/** Was vor Vorschau und Download noch fehlt. Massgebend prüft der Server. */
export function missingSteps(
    input: RequestInput,
): { part: PartNumber; text: string }[] {
    const own = isGuardian(input.subject);
    const checks: [PartNumber, boolean, string][] = [
        [1, own || input.requester !== null, 'gesuchstellende Person'],
        [2, validReference(input.reference), 'Geschäftsnummer'],
        [2, input.confirmed, 'Gesuch und Identität geprüft'],
        [
            2,
            own || input.authority,
            'Vertretungsbefugnis bzw. Urteilsfähigkeit geprüft',
        ],
        [
            3,
            own || !input.copies || input.copiesConfirmed,
            'Prüfung der Kopien bestätigt',
        ],
    ];

    return checks
        .filter(([, done]) => !done)
        .map(([part, , text]) => ({ part, text }));
}

const PART_OF: Record<string, PartNumber> = {
    subject: 1,
    requester: 1,
    reference: 2,
    confirmed: 2,
    authority_confirmed: 2,
    free_text: 3,
    copies: 3,
    copies_confirmed: 3,
    format: 4,
};

/** Bereiche mit Prüffehlern; ohne Fehler der erste. */
export function openAtStart(errors: string[]): PartNumber[] {
    const parts = errors
        .map((key) => PART_OF[key])
        .filter((part) => part !== undefined);

    return parts.length > 0 ? [...new Set(parts)] : [1];
}
