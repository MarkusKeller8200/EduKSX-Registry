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
    /** wer die Akten überwiesen hat (#829) */
    referral_responsible: string | null;
    referral_responsible_label: string | null;
    referral_recorded_on: string | null;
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

export type ReferralState = 'open' | 'soon' | 'overdue' | 'done' | 'late';

/** Frist 30. April für Einigung oder Überweisung (#828, `Referrals::overview`) */
export type ReferralOverview = {
    deadline: string;
    passed: boolean;
    soon: boolean;
    /** Kinder ohne abgeschlossenen Entscheid */
    undecided: number;
    /** davon mit geführtem Zweitgespräch */
    talked: number;
    /** Überweisungen, die noch fehlen */
    open: number;
    /** nach der Frist geeinigt oder überwiesen */
    late: number;
    /** davon Einigungen, sie stehen in keiner Fallliste */
    agreed_late: { id: string; name: string; class: string }[];
    clarify: { id: string; name: string; class: string; reasons: string[] }[];
};

/** Verfahren eines Kindes; Angaben zur Anhörung nur mit dem Recht, sie zu erfassen. */
export type BoardCase = HearingCase & {
    display_name: string;
    class: string;
    status: string;
    status_label: string;
    /** gesetzliche Frist für die Überweisung (#828) */
    referral: { state: ReferralState; label: string };
    /** Schulleitung laut Zuteilungsentscheid 2 */
    referral_head?: string | null;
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
    /** Kontaktangaben geschützt: ohne Briefe an die Eltern (#1012) */
    contacts_hidden?: boolean;
};

export type SchoolModel = {
    divisions: Option[];
    subjects: Option[];
    levels: Option[];
};
