import { describe, expect, it } from 'vite-plus/test';
import { sameName } from '@/lib/same-name';

describe('sameName', () => {
    it('erkennt die Person trotz Reihenfolge, Schreibweise und Akzenten', () => {
        for (const typed of [
            'Zoë Muster-Beispiel',
            'muster beispiel zoe',
            'Z. Muster',
            'Muster',
            '  ZOË   MUSTER ',
        ]) {
            expect(sameName(typed, 'Zoë Muster-Beispiel'), typed).toBe(true);
        }
        expect(sameName('Anna Grossmuster', 'Anna Großmuster')).toBe(true);
    });

    it('meldet einen anderen Namen, auch bei gleichem Nachnamen', () => {
        for (const typed of ['Hans Muster', 'H. Muster', 'Petra Beispiel']) {
            expect(sameName(typed, 'Anna Muster'), typed).toBe(false);
        }
    });

    it('meldet eine Eingabe ohne Buchstaben', () => {
        expect(sameName('--', 'Anna Muster')).toBe(false);
        expect(sameName('12', 'Anna Muster')).toBe(false);
    });

    it('vergleicht ohne erfassten Namen nichts', () => {
        expect(sameName('Anna Muster', '')).toBe(true);
    });
});
