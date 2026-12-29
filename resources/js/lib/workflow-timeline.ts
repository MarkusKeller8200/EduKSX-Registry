import type { ScheduleEntry } from '@/lib/schedule-format';
import { formatRange } from '@/lib/schedule-format';
import { formatDate } from '@/types/shared';

/** Farbe und Symbol eines Schritts; `null` = bevorstehend oder nur zur Information. */
export type TimelineTone = 'done' | 'action' | 'overdue';

/** Schritt der gemeinsamen Zeitachse (#901). Was die Person sehen darf, bestimmt allein der Server. */
export type TimelineStep = {
    key: string;
    number: number;
    label: string;
    office: string;
    own: boolean;
    dates: ScheduleEntry[];
    state: {
        tone: TimelineTone;
        label: string;
        link: { href: string; label: string } | null;
    } | null;
};

/** Termin in Kurzform für die zugeklappte Zeile: «bis …» bei einer Frist, «ab …» bei mehreren Terminen. */
export function shortDate(dates: ScheduleEntry[]): string | null {
    if (dates.length === 0) {
        return null;
    }
    const first = [...dates].sort((a, b) => a.date.localeCompare(b.date))[0];
    if (dates.length > 1) {
        return `ab ${formatDate(first.date)}`;
    }

    return first.until === null && first.key.endsWith('_due_on')
        ? `bis ${formatDate(first.date)}`
        : formatRange(first.date, first.until);
}

/** Zu Beginn aufgeklappt: die eigene offene Aufgabe, sonst der nächste Schritt, dessen Termine nicht vorbei sind. */
export function currentStep(
    steps: TimelineStep[],
    today: string,
): string | null {
    const own = steps.find((s) => s.state !== null && s.state.tone !== 'done');
    const next = steps.find(
        (s) =>
            s.state === null &&
            s.dates.some((d) => (d.until ?? d.date) >= today),
    );

    return (own ?? next)?.key ?? null;
}
