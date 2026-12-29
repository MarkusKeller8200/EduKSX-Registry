import type { HearingCase } from '@/components/board-hearing';

export type Option = { value: string; label: string };

export type StepKey =
    | 'referral'
    | 'hearing'
    | 'decision'
    | 'notice'
    | 'appeal'
    | 'appeal_decision';

export type BoardStep = {
    key: StepKey;
    label: string;
    /** `skipped`: entschieden, ohne dass eine Anhörung festgehalten ist */
    state: 'done' | 'current' | 'upcoming' | 'skipped';
    date: string | null;
    /** lässt sich jetzt erfassen oder ändern */
    open: boolean;
};

/** Gespeicherte Angaben der Stufe 3 (`BoardCases::values`) */
export type BoardValues = {
    /** nur mit dem Recht zu erfassen */
    lock_version?: number;
    referred_on: string | null;
    decided_on: string | null;
    division: string | null;
    levels: Record<string, string>;
    levels_label: string;
    decision_reference: string | null;
    notified_on: string | null;
    appeal_filed_on: string | null;
    appeal_decided_on: string | null;
    appeal_outcome: string | null;
    appeal_outcome_label: string | null;
    appeal_division: string | null;
    appeal_levels: Record<string, string>;
    appeal_levels_label: string;
    appeal_reference: string | null;
};

export type DecisionLetter = {
    id: string;
    name: string;
    /** eigene Adresse erfasst */
    address: boolean;
    /** vor dem Zustellen klären, ob die Person den Entscheid erhält */
    clarify: boolean;
};

/** Verfahren eines Kindes; Angaben zur Anhörung nur mit dem Recht, sie zu erfassen. */
export type BoardCase = HearingCase & {
    display_name: string;
    class: string;
    status: string;
    status_label: string;
    steps: BoardStep[];
    current_step: StepKey | null;
    board: BoardValues;
    placement: string | null;
    hearing_held_on?: string | null;
    /** Entscheid ohne Anhörung: Grund (#830) */
    hearing_absence?: string | null;
    /** Einschulung war abgeschlossen: Vermerke zum Elternzugang sind gelöscht (#771) */
    letters_access_gone?: boolean;
    /** Entscheid als Word, je erziehungsberechtigte Person (#740); leer ohne Entscheid */
    decision_letters?: DecisionLetter[];
};

export type SchoolModel = {
    divisions: Option[];
    subjects: Option[];
    levels: Option[];
};
