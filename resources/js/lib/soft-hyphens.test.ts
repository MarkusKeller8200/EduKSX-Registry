import { describe, expect, it } from 'vite-plus/test';
import { softHyphens } from '@/lib/soft-hyphens';

const shown = (name: string) => softHyphens(name).replaceAll('\u00AD', '|');

describe('softHyphens', () => {
    it('trennt lange Schulhausnamen an den Wortfugen', () => {
        expect(shown('Sekundarschulhaus Musterberg')).toBe(
            'Sekundar|schul|haus Musterberg',
        );
        expect(shown('PRIMARSCHULANLAGE Muster')).toBe(
            'PRIMAR|SCHUL|ANLAGE Muster',
        );
        expect(shown('Schulhaus Muster')).toBe('Schul|haus Muster');
    });

    it('lässt andere Namen und den sichtbaren Text unverändert', () => {
        expect(softHyphens('Musterberg 2')).toBe('Musterberg 2');
        expect(
            softHyphens('Oberschulzentrum Muster').replaceAll('\u00AD', ''),
        ).toBe('Oberschulzentrum Muster');
    });
});
