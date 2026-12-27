import { hearingLabel, hearingNoticeState } from '@/components/board-hearing';
import type { BoardCase, BoardStep, StepKey } from '@/types/board-case';

/** Überschrift über den Eingaben eines Schritts */
export const STEP_TITLES: Record<StepKey, string> = {
    referral: 'Überweisung erfassen',
    hearing: 'Anhörung planen',
    decision: 'Entscheid erfassen',
    notice: 'Eröffnung erfassen',
    appeal: 'Rekurseingang erfassen',
    appeal_decision: 'Rekursentscheid erfassen',
};

export const isAppeal = (key: StepKey) =>
    key === 'appeal' || key === 'appeal_decision';

/** Anhörung noch zu planen oder festzuhalten */
export const hearingPending = (c: BoardCase) => c.current_step === 'hearing';

export const FILTERS = {
    all: { label: 'Alle Fälle', matches: () => true },
    hearing: { label: 'Anhörung offen', matches: hearingPending },
    appeal: {
        label: 'Rekurse',
        matches: (c: BoardCase) => c.board.appeal_filed_on !== null,
    },
} satisfies Record<
    string,
    { label: string; matches: (c: BoardCase) => boolean }
>;

export type FilterKey = keyof typeof FILTERS;

export const FILTER_KEYS = Object.keys(FILTERS) as FilterKey[];

/** Filter der Seite; «Anhörung offen» nur mit dem Recht, Anhörungen zu sehen */
export const filterKeys = (canWrite: boolean) =>
    FILTER_KEYS.filter((key) => canWrite || key !== 'hearing');

const joined = (...parts: (string | null | false)[]) =>
    parts.filter(Boolean).join(' · ') || null;

/** Zusatz unter dem Schritt, z. B. Termin der Anhörung oder zugeteilte Abteilung */
export function stepDetail(c: BoardCase, { key }: BoardStep): string | null {
    const b = c.board;
    switch (key) {
        case 'hearing':
            return c.hearing && !c.hearing_held_on
                ? joined(hearingLabel(c.hearing), hearingNoticeState(c.hearing))
                : null;
        case 'decision':
            return joined(
                b.division !== null && `Abteilung ${b.division}`,
                b.levels_label,
                b.decision_reference !== null && `Nr. ${b.decision_reference}`,
            );
        case 'appeal':
            return b.appeal_reference !== null
                ? `Nr. ${b.appeal_reference}`
                : null;
        case 'appeal_decision':
            return joined(
                b.appeal_outcome_label,
                b.appeal_division !== null && `Abteilung ${b.appeal_division}`,
                b.appeal_levels_label,
            );
        default:
            return null;
    }
}
