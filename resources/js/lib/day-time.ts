import { addDays, weekday } from '@/lib/ics-busy';

/** Raster für Klick und Drag & Drop im Wochenkalender (Wunsch Markus: 15 Minuten) */
export const SNAP_MINUTES = 15;

/** Minuten ab Mitternacht als «08:15». */
export const clock = (minutes: number): string =>
    [Math.floor(minutes / 60), minutes % 60]
        .map((n) => String(n).padStart(2, '0'))
        .join(':');

export function minutesOf(time: string): number {
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
}

/** Heutiges Datum (Ortszeit der Schule) als JJJJ-MM-TT. */
export const today = (): string =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Zurich' }).format(
        new Date(),
    );

/** Jetzt in Minuten ab Mitternacht (Ortszeit der Schule). */
export const nowMinutes = (): number =>
    minutesOf(
        new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Europe/Zurich',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).format(new Date()),
    );

export const mondayOf = (date: string): string => addDays(date, -weekday(date));

/** Kalenderwoche nach ISO 8601. */
export function isoWeek(monday: string): number {
    const first = mondayOf(`${addDays(monday, 3).slice(0, 4)}-01-04`);

    return (
        Math.round((Date.parse(monday) - Date.parse(first)) / 604_800_000) + 1
    );
}
