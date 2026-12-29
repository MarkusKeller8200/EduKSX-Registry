import { describe, expect, it } from 'vite-plus/test';
import { needsClosing, roundState, splitRounds } from '@/lib/rounds';

describe('splitRounds', () => {
    it('stellt offene vor vorbereitete und trennt abgeschlossene ab', () => {
        const { current, earlier } = splitRounds([
            { id: 29, status: 'draft' },
            { id: 28, status: 'open' },
            { id: 27, status: 'closed' },
            { id: 26, status: 'closed' },
        ]);

        expect(current.map((r) => r.id)).toEqual([28, 29]);
        expect(earlier.map((r) => r.id)).toEqual([27, 26]);
    });
});

describe('needsClosing', () => {
    it('gilt nur für offene Einschulungen nach dem Ende des Zugangs', () => {
        expect(needsClosing({ status: 'open', access_ended: true })).toBe(true);
        expect(needsClosing({ status: 'open', access_ended: false })).toBe(
            false,
        );
        expect(needsClosing({ status: 'closed', access_ended: true })).toBe(
            false,
        );
    });
});

describe('roundState', () => {
    it('zeigt eine gesperrte Einschulung nicht als offen', () => {
        expect(roundState({ status: 'open', held_since: '2027-01-05' })).toBe(
            'held',
        );
        expect(roundState({ status: 'open', held_since: null })).toBe('open');
        expect(roundState({ status: 'draft', held_since: null })).toBe('draft');
        expect(roundState({ status: 'closed', held_since: null })).toBe(
            'closed',
        );
    });
});
