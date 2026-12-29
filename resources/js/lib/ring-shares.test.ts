import { describe, expect, it } from 'vite-plus/test';
import { ringShares } from '@/lib/ring-shares';

describe('ringShares', () => {
    it('rundet auf eine Nachkommastelle', () => {
        expect(ringShares([75, 3])).toEqual(['96,2 %', '3,8 %']);
    });

    it('ergibt zusammen immer 100 %', () => {
        expect(ringShares([1, 1, 1])).toEqual(['33,4 %', '33,3 %', '33,3 %']);
        expect(ringShares([78, 0])).toEqual(['100 %', '0 %']);
    });

    it('ohne Lernende kein Teilen durch null', () => {
        expect(ringShares([0, 0])).toEqual(['0 %', '0 %']);
    });
});
