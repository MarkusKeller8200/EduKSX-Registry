import { describe, expect, it } from 'vite-plus/test';
import { clampSize, readSize, sizeLimits } from '@/lib/split-size';

describe('readSize', () => {
    it('übernimmt nur brauchbare Zahlen', () => {
        expect(readSize('42.5')).toBe(42.5);
        for (const bad of [null, '', 'abc', '0', '-5', '120', 'Infinity']) {
            expect(readSize(bad)).toBeNull();
        }
    });
});

describe('sizeLimits', () => {
    it('hält auf breiten Seiten 20 bis 70 Prozent ein', () => {
        expect(sizeLimits(2400, 480)).toEqual({ min: 20, max: 70 });
    });

    it('lässt Eingabe und Liste ihre Mindestbreite', () => {
        expect(sizeLimits(1000, 480)).toEqual({ min: 32, max: 52 });
    });

    it('bleibt auch ohne Platz widerspruchsfrei', () => {
        const { min, max } = sizeLimits(500, 480);
        expect(min).toBeLessThanOrEqual(max);
    });
});

describe('clampSize', () => {
    it('rundet auf Zehntel und bleibt in den Grenzen', () => {
        const limits = { min: 20, max: 70 };
        expect(clampSize(33.333, limits)).toBe(33.3);
        expect(clampSize(5, limits)).toBe(20);
        expect(clampSize(95, limits)).toBe(70);
    });
});
