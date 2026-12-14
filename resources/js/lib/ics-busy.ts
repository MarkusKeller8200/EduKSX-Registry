/**
 * Belegte Zeiten aus einer .ics-Datei (Kalenderexport aus Outlook), nur im Browser (#290, Paket L4, Auflage 1140):
 *
 * - Ausgewertet werden nur DTSTART, DTEND bzw. DURATION, die Wiederholung (RRULE, EXDATE, RECURRENCE-ID, UID),
 *   TRANSP und STATUS von VEVENT sowie FREEBUSY-Zeilen; Erinnerungen (VALARM) werden übersprungen. Titel, Beschreibung, Ort, Teilnehmende usw. werden beim Lesen verworfen und nie gespeichert.
 * - Ergebnis nur im Speicher der Seite (React-Zustand): kein Local-/Session-Storage, kein Versand an den Server.
 * - Zeiten mit TZID gelten als Ortszeit der Schule (Europe/Zurich); Zeiten mit «Z» werden umgerechnet. Ganztägige
 *   Einträge belegen den ganzen Tag. Durchsichtige Einträge (TRANSP:TRANSPARENT, «frei») und abgesagte zählen nicht.
 * - Grenzen: Wiederholungen nur täglich und wöchentlich (MONTHLY/YEARLY nur das erste Vorkommen); jede TZID gilt als
 *   Ortszeit der Schule.
 */

export type BusyBlock = {
    /** Datum YYYY-MM-DD (Ortszeit der Schule) */
    date: string;
    /** Minuten ab Mitternacht */
    start: number;
    end: number;
};

/** Grösste Datei, die gelesen wird (Schutz vor sehr grossen Exporten) */
export const MAX_ICS_BYTES = 5 * 1024 * 1024;

/** Höchstzahl erzeugter Wiederholungen je Eintrag */
const MAX_OCCURRENCES = 500;

const TIME_ZONE = 'Europe/Zurich';

type Moment = { date: string; minutes: number; allDay: boolean };

/** Zeilen entfalten (RFC 5545: Fortsetzungszeilen beginnen mit Leerzeichen oder Tab). */
function unfold(text: string): string[] {
    return text
        .replace(/\r\n|\r/g, '\n')
        .replace(/\n[ \t]/g, '')
        .split('\n');
}

function pad(n: number): string {
    return String(n).padStart(2, '0');
}

/** Datum YYYY-MM-DD aus Jahr, Monat (1–12), Tag. */
function isoDate(y: number, m: number, d: number): string {
    return `${y}-${pad(m)}-${pad(d)}`;
}

/** Tage zu einem Datum YYYY-MM-DD addieren (in UTC gerechnet, ohne Zeitzonen-Effekte). */
export function addDays(date: string, days: number): string {
    const [y, m, d] = date.split('-').map(Number);
    const t = new Date(Date.UTC(y, m - 1, d + days));

    return isoDate(t.getUTCFullYear(), t.getUTCMonth() + 1, t.getUTCDate());
}

/** Wochentag 0 = Montag … 6 = Sonntag. */
export function weekday(date: string): number {
    const [y, m, d] = date.split('-').map(Number);

    return (new Date(Date.UTC(y, m - 1, d)).getUTCDay() + 6) % 7;
}

/** UTC-Zeitpunkt in Ortszeit der Schule. */
function zurich(utc: Date): Moment {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-GB', {
            timeZone: TIME_ZONE,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(utc)
            .map((p) => [p.type, p.value]),
    );

    return {
        date: `${parts.year}-${parts.month}-${parts.day}`,
        minutes: Number(parts.hour) * 60 + Number(parts.minute),
        allDay: false,
    };
}

/** Wert einer Datums-Eigenschaft (DTSTART, DTEND, EXDATE, UNTIL) lesen; null bei unbekanntem Format. */
function parseMoment(value: string, params: string): Moment | null {
    const v = value.trim();
    const date = /^(\d{4})(\d{2})(\d{2})$/.exec(v);
    if (date || /VALUE=DATE(;|$)/i.test(params)) {
        const m = date ?? /^(\d{4})(\d{2})(\d{2})/.exec(v);

        return m
            ? { date: isoDate(+m[1], +m[2], +m[3]), minutes: 0, allDay: true }
            : null;
    }
    const dt = /^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})?(Z)?$/.exec(v);
    if (!dt) {
        return null;
    }
    if (dt[7] === 'Z') {
        return zurich(
            new Date(Date.UTC(+dt[1], +dt[2] - 1, +dt[3], +dt[4], +dt[5])),
        );
    }

    // mit TZID oder ohne Angabe («floating»): Ortszeit der Schule
    return {
        date: isoDate(+dt[1], +dt[2], +dt[3]),
        minutes: +dt[4] * 60 + +dt[5],
        allDay: false,
    };
}

/** Dauer nach RFC 5545 (z. B. PT1H30M, P1D) in Minuten. */
function parseDuration(value: string): number | null {
    const m =
        /^([+-])?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/.exec(
            value.trim(),
        );
    if (!m) {
        return null;
    }

    return (
        (+(m[2] ?? 0) * 7 + +(m[3] ?? 0)) * 1440 +
        +(m[4] ?? 0) * 60 +
        +(m[5] ?? 0)
    );
}

/** Zeitraum (Beginn, Dauer) in Tagesblöcke zerlegen. */
function toBlocks(start: Moment, minutes: number, out: BusyBlock[]): void {
    let date = start.date;
    let from = start.minutes;
    let rest = Math.max(minutes, 0);
    for (let guard = 0; rest > 0 && guard < 60; guard++) {
        const until = Math.min(1440, from + rest);
        out.push({ date, start: from, end: until });
        rest -= until - from;
        date = addDays(date, 1);
        from = 0;
    }
}

type Rule = {
    freq: string;
    interval: number;
    count: number | null;
    until: Moment | null;
    byDay: number[];
};

const DAYS: Record<string, number> = {
    MO: 0,
    TU: 1,
    WE: 2,
    TH: 3,
    FR: 4,
    SA: 5,
    SU: 6,
};

function parseRule(value: string): Rule | null {
    const p = Object.fromEntries(
        value.split(';').map((kv) => {
            const [k, ...rest] = kv.split('=');

            return [k.toUpperCase(), rest.join('=')];
        }),
    );
    if (!['DAILY', 'WEEKLY'].includes(p.FREQ)) {
        return null;
    }

    return {
        freq: p.FREQ,
        interval: Math.max(1, Number(p.INTERVAL ?? 1) || 1),
        count: p.COUNT ? Number(p.COUNT) : null,
        until: p.UNTIL ? parseMoment(p.UNTIL, '') : null,
        // BYDAY ohne Zahl davor (z. B. «MO,WE»); Formen wie «1MO» gibt es nur bei MONTHLY/YEARLY
        byDay: p.BYDAY
            ? p.BYDAY.split(',')
                  .map((d: string) => DAYS[d.slice(-2)])
                  .filter((d: number | undefined) => d !== undefined)
            : [],
    };
}

/** Beginn-Daten einer Wiederholung (inkl. erstes Vorkommen), höchstens bis `horizon`. */
function occurrences(first: Moment, rule: Rule, horizon: string): string[] {
    const out: string[] = [];
    const until = rule.until?.date ?? horizon;
    const last = until < horizon ? until : horizon;
    if (rule.freq === 'DAILY') {
        for (
            let date = first.date;
            date <= last && out.length < MAX_OCCURRENCES;
            date = addDays(date, rule.interval)
        ) {
            out.push(date);
            if (rule.count !== null && out.length >= rule.count) {
                break;
            }
        }

        return out;
    }
    // WEEKLY: Wochen ab der Woche des ersten Vorkommens, je Woche die Tage aus BYDAY (sonst der Tag des Beginns)
    const days =
        rule.byDay.length > 0
            ? [...rule.byDay].sort((a, b) => a - b)
            : [weekday(first.date)];
    const monday = addDays(first.date, -weekday(first.date));
    for (
        let week = monday;
        week <= last && out.length < MAX_OCCURRENCES;
        week = addDays(week, 7 * rule.interval)
    ) {
        for (const d of days) {
            const date = addDays(week, d);
            if (date < first.date || date > last) {
                continue;
            }
            out.push(date);
            if (rule.count !== null && out.length >= rule.count) {
                return out;
            }
        }
    }

    return out;
}

/**
 * Belegte Zeiten aus dem Text einer .ics-Datei. `horizon` begrenzt Wiederholungen ohne Ende (Datum YYYY-MM-DD).
 */
export function parseIcsBusy(text: string, horizon: string): BusyBlock[] {
    const out: BusyBlock[] = [];
    type Event = {
        uid: string;
        start: Moment | null;
        end: Moment | null;
        duration: number | null;
        rule: Rule | null;
        excluded: string[];
        recurrenceOf: string | null;
        transparent: boolean;
        cancelled: boolean;
    };
    const events: Event[] = [];
    let event: Event | null = null;
    // verschachtelte Komponenten im Termin (VALARM): deren DURATION usw. nicht lesen
    let nested = 0;
    let inFreeBusy = false;

    for (const line of unfold(text)) {
        const colon = line.indexOf(':');
        if (colon < 0) {
            continue;
        }
        const head = line.slice(0, colon);
        const value = line.slice(colon + 1);
        const [name, ...paramList] = head.split(';');
        const key = name.toUpperCase();
        const params = paramList.join(';');
        const upper = value.trim().toUpperCase();

        if (key === 'BEGIN') {
            if (upper === 'VEVENT') {
                event = {
                    uid: '',
                    start: null,
                    end: null,
                    duration: null,
                    rule: null,
                    excluded: [],
                    recurrenceOf: null,
                    transparent: false,
                    cancelled: false,
                };
                nested = 0;
            } else if (upper === 'VFREEBUSY') {
                inFreeBusy = true;
            } else if (event) {
                nested++;
            }
            continue;
        }
        if (key === 'END') {
            if (upper === 'VEVENT' && event) {
                events.push(event);
                event = null;
            } else if (upper === 'VFREEBUSY') {
                inFreeBusy = false;
            } else if (event && nested > 0) {
                nested--;
            }
            continue;
        }
        if (
            inFreeBusy &&
            key === 'FREEBUSY' &&
            !/FBTYPE=FREE(;|$)/i.test(params)
        ) {
            for (const period of value.split(',')) {
                const [a, b] = period.split('/');
                const from = a ? parseMoment(a, '') : null;
                if (!from || !b) {
                    continue;
                }
                const to = b.startsWith('P') ? null : parseMoment(b, '');
                const minutes = to
                    ? minutesBetween(from, to)
                    : parseDuration(b);
                if (minutes !== null) {
                    toBlocks(from, minutes, out);
                }
            }
            continue;
        }
        if (!event || nested > 0) {
            continue;
        }
        // nur diese Eigenschaften; alles andere (SUMMARY, DESCRIPTION, LOCATION, ATTENDEE …) wird nicht gelesen
        switch (key) {
            case 'UID':
                event.uid = value.trim();
                break;
            case 'DTSTART':
                event.start = parseMoment(value, params);
                break;
            case 'DTEND':
                event.end = parseMoment(value, params);
                break;
            case 'DURATION':
                event.duration = parseDuration(value);
                break;
            case 'RRULE':
                event.rule = parseRule(value);
                break;
            case 'RECURRENCE-ID':
                event.recurrenceOf = parseMoment(value, params)?.date ?? null;
                break;
            case 'EXDATE':
                event.excluded = event.excluded.concat(
                    value
                        .split(',')
                        .map((v) => parseMoment(v, params)?.date)
                        .filter((d): d is string => d !== undefined),
                );
                break;
            case 'TRANSP':
                event.transparent = upper === 'TRANSPARENT';
                break;
            case 'STATUS':
                event.cancelled = upper === 'CANCELLED';
                break;
        }
    }

    // geänderte Einzeltermine (RECURRENCE-ID) ersetzen das Vorkommen der Serie mit derselben UID
    const moved = new Map<string, string[]>();
    for (const e of events) {
        if (e.recurrenceOf && e.uid) {
            moved.set(e.uid, [...(moved.get(e.uid) ?? []), e.recurrenceOf]);
        }
    }
    for (const e of events) {
        if (!e.start || e.transparent || e.cancelled) {
            continue;
        }
        const start = e.start;
        const minutes = e.end
            ? minutesBetween(start, e.end)
            : start.allDay
              ? 1440
              : (e.duration ?? 0);
        const skip = e.recurrenceOf
            ? []
            : [...e.excluded, ...(moved.get(e.uid) ?? [])];
        const dates =
            e.rule && !e.recurrenceOf
                ? occurrences(start, e.rule, horizon)
                : [start.date];
        for (const date of dates) {
            if (!skip.includes(date)) {
                toBlocks({ ...start, date }, minutes, out);
            }
        }
    }

    return out;
}

/** Minuten zwischen zwei Zeitpunkten (gleiche Ortszeit). */
function minutesBetween(a: Moment, b: Moment): number {
    let days = 0;
    for (let d = a.date; d < b.date && days < 400; d = addDays(d, 1)) {
        days++;
    }

    return days * 1440 + b.minutes - a.minutes;
}
