import { DEADLINE_NOTE_FIELDS, SCHEDULE_FIELDS } from '@/components/round-form';
import type { ScheduleEntry } from '@/lib/schedule-format';

/** Ein Feld des Terminplans oder eine Frist der Einschulung. */
export type DateField = { key: string; label: string; hint?: string };

export const DATE_FIELDS: DateField[] = [
    ...SCHEDULE_FIELDS,
    ...DEADLINE_NOTE_FIELDS,
];

/** Zeiträume wie App\Transition\Process\RoundSchedule::RANGES: «von» → «bis» */
const RANGES: Record<string, string> = {
    transfer_talks_from_on: 'transfer_talks_to_on',
    placement_from_on: 'placement_to_on',
};

const RANGE_LABELS: Record<string, string> = {
    transfer_talks_from_on: 'Übertrittsgespräche',
    placement_from_on: 'Einteilung durch die Sekundarschule',
};

const startOf = (key: string): string =>
    Object.keys(RANGES).find((k) => k === key || RANGES[k] === key) ?? key;

/** Feld «bis» zu einem Zeitraum, der mit `key` beginnt. */
export const endOf = (key: string): string | undefined => RANGES[key];

export const rangeLabel = (key: string): string | undefined =>
    RANGE_LABELS[startOf(key)];

/** Diese zwei Fristen braucht jede Einschulung. */
export const isRequired = (key: string): boolean =>
    key === 'submission_due_on' || key === 'links_valid_until_on';

/** Was beim Speichern mit einer abweichenden Reihenfolge geschieht, wie RoundScheduleController::assertDates. */
export function orderRule(key: string): string {
    if (rangeLabel(key)) {
        return '«Bis» darf nicht vor «von» liegen. Weicht sonst etwas vom Ablauf ab, erscheint nur ein Hinweis.';
    }
    if (key === 'submission_due_on') {
        return 'Liegt nicht nach der Frist Zuteilungsentscheid 2 und nicht nach «Zugänge gültig bis».';
    }
    if (key === 'second_submission_due_on' || key === 'links_valid_until_on') {
        return 'Liegt nicht vor der Frist Zuteilungsentscheid 1.';
    }

    return 'Weicht die Reihenfolge ab, erscheint ein Hinweis; gespeichert wird trotzdem.';
}

/** Felder, die zusammen bearbeitet werden: bei einem Zeitraum «von» und «bis». */
export function fieldsOf(key: string): DateField[] {
    const from = startOf(key);
    const keys = RANGES[from] ? [from, RANGES[from]] : [key];

    return DATE_FIELDS.filter((field) => keys.includes(field.key));
}

/** Frist: Bis dann muss etwas vorliegen. Prüfungsentscheide des Kantons zählen nicht dazu. */
export function isDeadline(key: string): boolean {
    return key.endsWith('_due_on') || key === 'links_valid_until_on';
}

export const isPast = (entry: ScheduleEntry, today: string): boolean =>
    (entry.until ?? entry.date) < today;

/** Monate als JJJJ-MM, lückenlos vom ersten bis zum letzten Termin. */
export function monthsOf(entries: ScheduleEntry[]): string[] {
    const months = entries.map((e) => e.date.slice(0, 7)).sort();
    const result: string[] = [];
    let current = months[0];
    while (current !== undefined && current <= months[months.length - 1]) {
        result.push(current);
        const [year, month] = current.split('-').map(Number);
        current = new Date(Date.UTC(year, month, 1)).toISOString().slice(0, 7);
    }

    return result;
}
