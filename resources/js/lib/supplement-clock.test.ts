import { describe, expect, it } from 'vite-plus/test';
import { supplementPhase } from './supplement-clock';

describe('supplementPhase', () => {
    const until = 900_000;

    it('warnt zwei Minuten vor dem Ende', () => {
        expect(supplementPhase(until, 0)).toBe('open');
        expect(supplementPhase(until, until - 120_001)).toBe('open');
        expect(supplementPhase(until, until - 120_000)).toBe('ending');
    });

    it('ist genau am Ende und nach dem Ruhezustand vorbei', () => {
        expect(supplementPhase(until, until - 1)).toBe('ending');
        expect(supplementPhase(until, until)).toBe('over');
        expect(supplementPhase(until, until + 3_600_000)).toBe('over');
    });

    it('ist ohne Restzeit sofort vorbei', () => {
        expect(supplementPhase(0, 0)).toBe('over');
    });
});
