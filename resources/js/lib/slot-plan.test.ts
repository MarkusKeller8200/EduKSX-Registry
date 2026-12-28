import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    inTime,
    nextFreeStart,
    problemsOf,
    seriesStarts,
    slotState,
    suggestSlots,
} from '@/lib/slot-plan';
import type { Slot, SlotContext } from '@/lib/slot-plan';

// Montag, 11.01.2027, 08:00 in Zürich
const NOW = new Date('2027-01-11T07:00:00Z');
const MONDAY = '2027-01-18';

const slot = (fields: Partial<Slot> = {}): Slot => ({
    id: 'a',
    date: MONDAY,
    time: '14:00',
    duration: 20,
    place: null,
    released: true,
    booked_by: null,
    series: null,
    lock_version: 1,
    ...fields,
});

const context = (fields: Partial<SlotContext> = {}): SlotContext => ({
    slots: [],
    talks: [],
    busy: [],
    holidays: [],
    ...fields,
});

const at = (start: number, duration = 20) => ({
    date: MONDAY,
    start,
    duration,
});

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(NOW);
});
afterEach(() => {
    vi.useRealTimers();
});

describe('Kollisionen', () => {
    it('meldet ein anderes Fenster, nicht aber das eigene', () => {
        const taken = context({ slots: [slot()] });
        expect(problemsOf(at(14 * 60 + 10), taken)).toEqual([
            { text: 'Überschneidet ein anderes Fenster', blocking: true },
        ]);
        expect(problemsOf(at(14 * 60 + 10), taken, ['a'])).toEqual([]);
    });

    it('lässt aneinandergrenzende Fenster zu', () => {
        const taken = context({ slots: [slot()] });
        expect(problemsOf(at(14 * 60 + 20), taken)).toEqual([]);
        expect(problemsOf(at(13 * 60 + 40), taken)).toEqual([]);
    });

    it('sperrt Vergangenes und über Mitternacht hinaus', () => {
        expect(
            problemsOf(
                { date: '2027-01-08', start: 600, duration: 20 },
                context(),
            )[0],
        ).toEqual({ text: 'In der Vergangenheit', blocking: true });
        expect(problemsOf(at(24 * 60 - 10), context())[0].blocking).toBe(true);
    });

    it('weist auf Gespräch, eigenen Kalender und Ferien nur hin', () => {
        const problems = problemsOf(
            at(14 * 60),
            context({
                talks: [
                    {
                        name: 'Muster',
                        date: MONDAY,
                        time: '14:00',
                        duration: 20,
                    },
                ],
                busy: [{ date: MONDAY, start: 840, end: 900 }],
                holidays: [
                    { name: 'Sportferien', from: MONDAY, until: MONDAY },
                ],
            }),
        );
        expect(problems).toHaveLength(3);
        expect(problems.every((p) => !p.blocking)).toBe(true);
    });
});

describe('Serie', () => {
    it('rechnet Pausen und zusätzliche Pausen ein', () => {
        expect(seriesStarts(840, 20, 3, 5)).toEqual([840, 865, 890]);
        expect(seriesStarts(840, 20, 3, 5, { 0: 30 })).toEqual([840, 890, 915]);
    });

    it('endet vor Mitternacht', () => {
        expect(seriesStarts(23 * 60, 30, 5, 0)).toEqual([1380, 1410]);
    });
});

describe('Nächste freie Zeit', () => {
    it('überspringt belegte Zeit am selben Tag', () => {
        const next = nextFreeStart(
            { date: MONDAY, start: 840 },
            [0, 20],
            20,
            context({ slots: [slot()] }),
        );
        expect(next).toEqual({ date: MONDAY, start: 870 });
    });

    it('weicht über das Wochenende auf den nächsten Werktag aus', () => {
        // Freitag, ab 18:50 hat ein Gespräch von 20 Minuten keinen Platz mehr
        expect(
            nextFreeStart(
                { date: '2027-01-22', start: 18 * 60 + 50 },
                [0],
                20,
                context(),
            ),
        ).toBeNull();
        expect(
            nextFreeStart(
                { date: '2027-01-22', start: 840 },
                [0],
                20,
                context({
                    holidays: [
                        {
                            name: 'Brücke',
                            from: '2027-01-22',
                            until: '2027-01-22',
                        },
                    ],
                }),
            ),
        ).toEqual({ date: '2027-01-25', start: 840 });
    });
});

describe('Vorschlag', () => {
    const plan = {
        from: MONDAY,
        until: '2027-01-29',
        availability: { 0: { from: 840, to: 900 } },
        duration: 20,
        pause: 0,
        perDay: 2,
        count: 3,
    };

    it('füllt nur verfügbare Wochentage bis zur Höchstzahl je Tag', () => {
        expect(suggestSlots(plan, context())).toEqual([
            { date: MONDAY, start: 840, duration: 20 },
            { date: MONDAY, start: 860, duration: 20 },
            { date: '2027-01-25', start: 840, duration: 20 },
        ]);
    });

    it('macht nach einer Kollision auf dem Raster weiter', () => {
        const starts = suggestSlots(
            { ...plan, count: 1 },
            context({ slots: [slot({ duration: 15 })] }),
        );
        expect(starts[0].start).toBe(855);
    });

    it('bleibt bei Zwischenwerten beim Eintippen eines Datums schnell', () => {
        // Jahr 0002 und 20270: höchstens ein Jahr ab heute, nichts in der Vergangenheit
        const early = suggestSlots(
            { ...plan, from: '0002-01-18', until: '0002-01-29' },
            context(),
        );
        expect(early).toEqual([]);
        const wide = suggestSlots(
            {
                ...plan,
                from: '0002-01-18',
                until: '9999-12-31',
                count: 10_000,
            },
            context(),
        );
        expect(wide.length).toBeLessThanOrEqual(2 * 53);
        expect(wide[0].date >= '2027-01-11').toBe(true);
    });
});

describe('Status eines Fensters', () => {
    it('unterscheidet gebucht, verborgen, frei, zu nahe und vorbei', () => {
        expect(slotState(slot({ booked_by: 'Muster' }), 48)).toBe('booked');
        expect(slotState(slot({ released: false }), 48)).toBe('hidden');
        expect(slotState(slot(), 48)).toBe('available');
        expect(slotState(slot({ date: '2027-01-12' }), 48)).toBe('closed');
        expect(slotState(slot({ date: '2027-01-08' }), 48)).toBe('past');
    });

    it('zählt die Frist ab jetzt', () => {
        expect(inTime(slot({ date: '2027-01-13', time: '08:00' }), 48)).toBe(
            false,
        );
        expect(inTime(slot({ date: '2027-01-13', time: '08:05' }), 48)).toBe(
            true,
        );
    });
});
