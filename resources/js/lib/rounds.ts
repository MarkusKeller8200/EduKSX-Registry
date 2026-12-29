/** Einschulung in der Liste der Schuljahre (`TransitionRoundController::index`) */
export type RoundSummary = {
    id: string;
    name: string;
    school_year: string;
    submission_due_on: string;
    links_valid_until_on: string;
    status: string;
    status_label: string;
    access_ended: boolean;
    /** gesperrt nach dem Zurückspielen einer Sicherung (Auflage 1516) */
    held_since: string | null;
    classes_count: number;
    /** null, sobald die Übertrittsdaten gelöscht werden (#669) */
    students_count: number | null;
};

/** Laufende Schuljahre (offene vor vorbereiteten) und abgeschlossene, je in der gelieferten Reihenfolge (#925). */
export function splitRounds<T extends Pick<RoundSummary, 'status'>>(
    rounds: T[],
): { current: T[]; earlier: T[] } {
    const by = (status: string) => rounds.filter((r) => r.status === status);

    return { current: [...by('open'), ...by('draft')], earlier: by('closed') };
}

/** Noch offen, obwohl das Sek-Schuljahr begonnen hat */
export const needsClosing = (
    round: Pick<RoundSummary, 'status' | 'access_ended'>,
): boolean => round.status === 'open' && round.access_ended;

/** Stand für das Kennzeichen; eine gesperrte Einschulung verlangt eine Handlung, auch wenn sie offen ist. */
export const roundState = (
    round: Pick<RoundSummary, 'status' | 'held_since'>,
): 'draft' | 'open' | 'closed' | 'held' =>
    round.held_since !== null
        ? 'held'
        : round.status === 'open' || round.status === 'draft'
          ? round.status
          : 'closed';
