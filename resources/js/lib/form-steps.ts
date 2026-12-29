import { DOCUMENT_PATH } from '@/lib/document-path';

/**
 * Schritte des Übertrittsformulars (#193, #919). «zweitgespraech» und «ze2» gibt es nur bei «nicht einverstanden» im ZE1,
 * «sonderpaedagogik» nur mit Beilage in der Einschulung und «Ja» im Schritt «Daten prüfen» (#293 L7).
 */
export const FORM_STEPS = [
    { id: 'daten', label: 'Daten prüfen', to: 'zu «Daten prüfen»' },
    { id: 'gespraech', label: 'Gespräch', to: 'zum Gespräch' },
    { id: 'ze1', label: 'Zuteilungsentscheid 1', to: 'zum Entscheid 1' },
    { id: 'zweitgespraech', label: 'Zweitgespräch', to: 'zum Zweitgespräch' },
    { id: 'ze2', label: 'Zuteilungsentscheid 2', to: 'zum Entscheid 2' },
    {
        id: 'sonderpaedagogik',
        label: 'Sonderpädagogische Massnahmen',
        to: 'zu den Massnahmen',
    },
    { id: 'abschluss', label: 'Abschluss', to: 'zum Abschluss' },
] as const;

export type FormStep = (typeof FORM_STEPS)[number];
export type StepId = FormStep['id'];
export type FormProgress = Record<StepId, boolean>;

export const STEP_PREFIX = '#schritt=';

/** Kurzzeichen im Fragment: Es steht im Verlauf und nennt Zweitgespräch und Zuteilungsentscheid 2 darum nicht (#716, 2317) */
const NEUTRAL: Partial<Record<StepId, string>> = {
    ze1: DOCUMENT_PATH.ze1,
    ze2: DOCUMENT_PATH.ze2,
    zweitgespraech: 'c',
    sonderpaedagogik: 'd',
};

export function isStep(value: string): value is StepId {
    return FORM_STEPS.some((s) => s.id === value);
}

export const stepHash = (id: string): string =>
    STEP_PREFIX + ((isStep(id) ? NEUTRAL[id] : undefined) ?? id);

/** Schritt aus einem URL-Fragment, sonst der erste. */
export function stepFromHash(hash: string): StepId {
    return FORM_STEPS.find((s) => stepHash(s.id) === hash)?.id ?? 'daten';
}

/** Schritte dieses Kindes. */
export function visibleSteps(
    secondTalk: boolean,
    specialNeeds: boolean,
): FormStep[] {
    return FORM_STEPS.filter(
        (s) =>
            (secondTalk || (s.id !== 'ze2' && s.id !== 'zweitgespraech')) &&
            (specialNeeds || s.id !== 'sonderpaedagogik'),
    );
}

/**
 * Gewählter Schritt, sofern es ihn bei diesem Kind gibt; sonst der Schritt, in dem darüber entschieden wird (z. B. nach dem
 * Wechsel zu einer Person ohne Zweitgespräch).
 */
export function availableStep(wanted: StepId, steps: FormStep[]): StepId {
    if (steps.some((s) => s.id === wanted)) {
        return wanted;
    }

    return wanted === 'sonderpaedagogik' ? 'daten' : 'ze1';
}

/** Felder von ZE2, die im Schritt «Zweitgespräch» stehen; die übrigen gehören zum Entscheid. */
const SECOND_TALK_FIELDS = [
    'conversation_held_on',
    'conversation_place',
    'guardians_present',
    'secondary_teacher_name',
    'secondary_teacher_email',
    'school_head_name',
    'school_head_email',
    'file_note',
];

const under = (key: string, section: string): boolean =>
    key === section || key.startsWith(`${section}.`);

/** Schritt eines Feldes (Fehler, «Noch offen»); null für Meldungen ohne Feld (z. B. Konflikt). */
export function stepOfField(key: string): StepId | null {
    if (
        under(key, 'personal') ||
        key.startsWith('guardians') ||
        key.startsWith('schooling') ||
        key === 'data_checked' ||
        // die Frage «Sonderpädagogische Massnahmen» steht in «Daten prüfen» (#293 L7)
        key === 'special_needs' ||
        key === 'special_needs_required'
    ) {
        return 'daten';
    }
    if (key.startsWith('preliminary_talk')) {
        return 'gespraech';
    }
    if (under(key, 'ze1')) {
        return 'ze1';
    }
    if (under(key, 'ze2')) {
        return SECOND_TALK_FIELDS.includes(key.split('.')[1] ?? '')
            ? 'zweitgespraech'
            : 'ze2';
    }

    return key.startsWith('remarks.') ? 'abschluss' : null;
}

/** Teil des Schritts «Daten prüfen» zu einem Feld: er klappt auf, wenn etwas darin fehlt oder falsch ist. */
export function partOfField(key: string): string | null {
    if (under(key, 'personal')) {
        return 'personal';
    }
    if (key.startsWith('guardians')) {
        return 'guardians';
    }
    if (key.startsWith('schooling')) {
        return 'schooling';
    }
    if (key.startsWith('special_needs')) {
        return 'special_needs';
    }
    if (key.startsWith('remarks')) {
        return 'remarks';
    }

    return key === 'data_checked' ? 'data_checked' : null;
}
