import { formatDate } from '@/types/shared';

/** Termin des Terminplans (#564), Daten als JJJJ-MM-TT; `until` nur bei einem Zeitraum. */
export type ScheduleEntry = {
    key: string;
    label: string;
    date: string;
    until: string | null;
};

export function formatRange(from: string, until: string | null): string {
    return until === null || until === from
        ? formatDate(from)
        : `${formatDate(from)} bis ${formatDate(until)}`;
}
