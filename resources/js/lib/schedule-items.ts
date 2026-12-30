import type { ValueColor } from '@eduksx/ui';
import type { Holiday } from '@/components/month-calendar';
import { isDeadline } from '@/lib/schedule-dates';
import type { ScheduleEntry } from '@/lib/schedule-format';

/** Kategorien des Terminplans (#665): Farbe immer zusammen mit Text oder Symbol. */
export type ScheduleCategory =
    | 'termin'
    | 'frist'
    | 'zeitraum'
    | 'ferien'
    | 'ueberfaellig'
    | 'gespraech'
    | 'fenster'
    | 'schulferien'
    | 'kollision';

export const CATEGORIES: Record<
    ScheduleCategory,
    { label: string; filter: string; color: ValueColor }
> = {
    termin: { label: 'Termin', filter: 'Termine', color: 'teal' },
    frist: { label: 'Frist', filter: 'Fristen', color: 'orange' },
    zeitraum: { label: 'Zeitraum', filter: 'Zeiträume', color: 'sky' },
    ferien: {
        label: 'Ferien',
        filter: 'Schulferien und Feiertage',
        color: 'violet',
    },
    ueberfaellig: {
        label: 'Überfällig',
        filter: 'Überfällige Aufgaben',
        color: 'rose',
    },
    // nur im Terminplan der Klassenlehrperson (#676); Violett gehört dort den Gesprächen, die Ferien sind grau
    gespraech: {
        label: 'Gespräch',
        filter: 'Meine Gespräche',
        color: 'violet',
    },
    fenster: {
        label: 'Freies Fenster',
        filter: 'Freie Gesprächsfenster',
        color: 'amber',
    },
    schulferien: { label: 'Ferien', filter: 'Schulferien', color: 'slate' },
    kollision: {
        label: 'Kollision',
        filter: 'Terminkollisionen',
        color: 'rose',
    },
};

/** Kategorien im Terminplan der Verwaltungen. */
export const OFFICE_CATEGORIES: ScheduleCategory[] = [
    'termin',
    'frist',
    'zeitraum',
    'ferien',
    'ueberfaellig',
];

/** Schritt im Ablauf zu einem Termin, vom Server (App\Transition\Overview\ScheduleSteps). */
export type ScheduleStep = {
    label: string;
    /** null: Der Stand ist für diese Person nicht sichtbar. */
    state_label: string | null;
    overdue: boolean;
    link: { href: string; label: string } | null;
};

/** Termin oder Zeitraum, der in die Ferien oder auf ein Wochenende fällt (#666). */
export type ScheduleCheck = {
    key: string;
    label: string;
    date: string;
    until: string | null;
    message: string;
    /** Prüfwert über Termin und Ferien; bestätigt wird genau dieser Stand */
    fingerprint: string;
    /** nach der gesetzlichen Frist (#828): lässt sich nicht bestätigen */
    statutory: boolean;
    confirmed: boolean;
};

/** Termin, Frist, Zeitraum oder Ferien in Kalender und Liste. */
export type ScheduleItem = ScheduleEntry & { category: ScheduleCategory };

export const endDate = (item: { date: string; until: string | null }): string =>
    item.until ?? item.date;

export function scheduleItems(
    entries: ScheduleEntry[],
    holidays: Holiday[],
    steps: Record<string, ScheduleStep> = {},
): ScheduleItem[] {
    return [
        ...entries.map((entry) => ({
            ...entry,
            category: categoryOf(entry, steps[entry.key]),
        })),
        ...holidays.map((h) => ({
            key: `ferien-${h.from}-${h.name}`,
            label: h.name,
            date: h.from,
            until: h.until === h.from ? null : h.until,
            category: 'ferien' as const,
        })),
    ].sort((a, b) => a.date.localeCompare(b.date));
}

function categoryOf(
    entry: ScheduleEntry,
    step: ScheduleStep | undefined,
): ScheduleCategory {
    if (step?.overdue) {
        return 'ueberfaellig';
    }
    if (entry.until !== null) {
        return 'zeitraum';
    }

    return isDeadline(entry.key) ? 'frist' : 'termin';
}

/** Eine überfällige Frist bleibt eine Frist. */
export const inCategory = (
    item: ScheduleItem,
    category: ScheduleCategory,
): boolean =>
    item.category === category ||
    (category === 'frist' && item.category === 'ueberfaellig');

/** Monat als JJJJ-MM, um `by` Monate verschoben. */
export function shiftMonth(month: string, by: number): string {
    const [year, number] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number - 1 + by, 1))
        .toISOString()
        .slice(0, 7);
}

export const inMonth = (
    item: { date: string; until: string | null },
    month: string,
): boolean =>
    item.date.slice(0, 7) <= month && endDate(item).slice(0, 7) >= month;

/** Der laufende Monat; liegt er ausserhalb des Terminplans, der nächstliegende mit einem Termin. */
export function startMonth(entries: ScheduleEntry[], today: string): string {
    const month = today.slice(0, 7);
    if (entries.length === 0) {
        return month;
    }
    const first = entries.map((e) => e.date).sort()[0];
    const last = entries.map(endDate).sort()[entries.length - 1];

    return month < first.slice(0, 7)
        ? first.slice(0, 7)
        : month > last.slice(0, 7)
          ? last.slice(0, 7)
          : month;
}

/** Wochen eines Monats von Montag bis Sonntag, mit den Tagen der Nachbarmonate. */
export function weeksOf(month: string): string[][] {
    const [year, number] = month.split('-').map(Number);
    const offset =
        (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 6) % 7;
    const days = new Date(Date.UTC(year, number, 0)).getUTCDate();

    return Array.from({ length: Math.ceil((offset + days) / 7) }, (_, week) =>
        Array.from({ length: 7 }, (_, day) =>
            new Date(Date.UTC(year, number - 1, 1 - offset + week * 7 + day))
                .toISOString()
                .slice(0, 10),
        ),
    );
}

export type WeekBar = {
    item: ScheduleItem;
    /** Spalte 0 bis 6 */
    column: number;
    span: number;
    lane: number;
    /** beginnt in einer früheren Woche */
    before: boolean;
    /** geht in der nächsten Woche weiter */
    after: boolean;
};

/** Balken einer Woche: längste zuerst, jeder in der obersten freien Zeile. */
export function weekBars(items: ScheduleItem[], week: string[]): WeekBar[] {
    const bars: WeekBar[] = [];
    const lanes: number[] = [];
    items
        .filter((i) => i.date <= week[6] && endDate(i) >= week[0])
        .map((item) => {
            const from = item.date < week[0] ? 0 : week.indexOf(item.date);
            const to =
                endDate(item) > week[6] ? 6 : week.indexOf(endDate(item));

            return {
                item,
                column: from,
                span: to - from + 1,
                before: item.date < week[0],
                after: endDate(item) > week[6],
            };
        })
        .sort((a, b) => a.column - b.column || b.span - a.span)
        .forEach((bar) => {
            const free = lanes.findIndex((end) => end <= bar.column);
            const lane = free === -1 ? lanes.length : free;
            lanes[lane] = bar.column + bar.span;
            bars.push({ ...bar, lane });
        });

    return bars;
}

const WEEKDAY = new Intl.DateTimeFormat('de-CH', {
    weekday: 'long',
    timeZone: 'UTC',
});

export const weekday = (date: string): string =>
    WEEKDAY.format(new Date(`${date}T00:00:00Z`));

/** Kalendertage eines Zeitraums, erster und letzter Tag eingeschlossen. */
export const daysBetween = (from: string, until: string): number =>
    Math.round(
        (Date.parse(`${until}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
            86_400_000,
    ) + 1;
