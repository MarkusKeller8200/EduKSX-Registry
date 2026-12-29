import { describe, expect, it } from 'vite-plus/test';
import {
    bookingState,
    dateParts,
    longDate,
    nextStep,
    plainDate,
    slotsByDay,
    timeSpan,
    upcoming,
} from '@/lib/parent-portal';
import type { OverviewSections } from '@/lib/parent-portal';

const sections = (more: Partial<OverviewSections> = {}): OverviewSections => ({
    details: { confirmed_on: '2027-01-10', open_reports: 0 },
    booking: { online: false, free_slots: 0, waived: false },
    response: { given: true, editable: true },
    wishes: null,
    ...more,
});
const FUTURE = { past: false };

describe('nächster Schritt', () => {
    it('zuerst die Angaben, ausser eine Korrektur ist gemeldet', () => {
        const free = { online: false, free_slots: 3, waived: false };
        expect(
            nextStep(
                sections({
                    details: { confirmed_on: null, open_reports: 0 },
                    booking: free,
                }),
                null,
            ),
        ).toBe('details');
        expect(
            nextStep(
                sections({
                    details: { confirmed_on: null, open_reports: 1 },
                    booking: free,
                }),
                null,
            ),
        ).toBe('choose-date');
    });

    it('Verzicht: kein Termin zu wählen', () => {
        const waived = { online: false, free_slots: 3, waived: true };
        expect(nextStep(sections({ booking: waived }), null)).toBe('done');
    });

    it('offene Rückmeldung vor dem vereinbarten Termin', () => {
        const open = { given: false, editable: true };
        expect(nextStep(sections({ response: open }), FUTURE)).toBe('response');
        expect(nextStep(sections(), FUTURE)).toBe('view-date');
        expect(nextStep(sections({ response: null }), FUTURE)).toBe(
            'view-date',
        );
    });

    it('nach dem Gespräch ist nichts zu tun', () => {
        const closed = { given: false, editable: false };
        expect(nextStep(sections({ response: closed }), { past: true })).toBe(
            'done',
        );
        expect(nextStep(sections(), null)).toBe('done');
    });
});

describe('Zustand des Termins', () => {
    const state = (more: Partial<Parameters<typeof bookingState>[0]>) =>
        bookingState({
            appointment: null,
            booking: { online: false, changeable: false },
            waived: false,
            slots: 0,
            ...more,
        });

    it('unterscheidet alle Zustände', () => {
        expect(state({})).toBe('none');
        expect(state({ slots: 2 })).toBe('available');
        expect(state({ slots: 2, waived: true })).toBe('waived');
        expect(state({ appointment: FUTURE })).toBe('assigned');
        expect(
            state({
                appointment: FUTURE,
                booking: { online: true, changeable: true },
            }),
        ).toBe('booked');
        expect(
            state({
                appointment: FUTURE,
                booking: { online: true, changeable: false },
            }),
        ).toBe('locked');
        expect(state({ appointment: { past: true } })).toBe('past');
    });
});

describe('Anzeige', () => {
    it('gruppiert Zeiten nach Tagen', () => {
        const days = slotsByDay([
            { date: '2027-03-10', time: '14:00' },
            { date: '2027-03-10', time: '14:30' },
            { date: '2027-03-11', time: '16:00' },
        ]);
        expect(days.map((d) => [d.date, d.slots.length])).toEqual([
            ['2027-03-10', 2],
            ['2027-03-11', 1],
        ]);
    });

    it('rechnet das Ende aus der Dauer', () => {
        expect(timeSpan('14:30', 30)).toBe('14:30–15:00');
        expect(timeSpan('14:30', null)).toBe('14:30');
    });

    it('zeigt nur kommende und laufende Termine', () => {
        const dates = [
            { from: '2027-05-01', to: null },
            { from: '2027-01-01', to: null },
            { from: '2027-02-01', to: '2027-03-31' },
        ];
        expect(upcoming(dates, '2027-03-15').map((d) => d.from)).toEqual([
            '2027-02-01',
            '2027-05-01',
        ]);
    });

    it('schreibt das Datum aus', () => {
        expect(longDate('2027-03-10')).toBe('Mittwoch, 10. März 2027');
        expect(longDate('2027-03-10', 'sq')).toBe('e mërkurë, 10 mars 2027');
        expect(longDate('2027-03-10', 'uk')).toBe('середа, 10 березня 2027');
        expect(plainDate('2027-03-10')).toBe('10. März 2027');
        expect(plainDate('2027-03-10', 'sq')).toBe('10 mars 2027');
        expect(plainDate('2027-03-10', 'uk')).toBe('10 березня 2027');
        expect(dateParts('2027-03-05')).toEqual({
            day: '5',
            month: 'Mär',
            year: '2027',
        });
    });
});
