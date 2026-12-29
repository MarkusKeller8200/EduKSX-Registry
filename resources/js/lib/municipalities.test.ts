import { describe, expect, it } from 'vite-plus/test';
import {
    findMunicipalities,
    MUNICIPALITY_LIMIT,
    searchMunicipalities,
} from './municipalities';

const LIST: Parameters<typeof findMunicipalities>[0] = [
    [
        'Musterhausen',
        'ZH',
        [
            ['8888', 'Musterhausen'],
            ['8889', 'Beispielwil'],
        ],
    ],
    ['Beispielwil', 'BE', [['3999', 'Beispielwil']]],
    ['Überdorf', 'AG', [['5999', 'Überdorf']]],
];

describe('Gemeinde für den Heimatort suchen', () => {
    it('findet über Anfangsbuchstaben, Ortschaft und PLZ', () => {
        const names = (query: string) =>
            findMunicipalities(LIST, query).map((o) => o.value);
        expect(names('beisp')).toEqual(['Beispielwil BE', 'Musterhausen ZH']);
        expect(names('888')).toEqual(['Musterhausen ZH']);
        expect(names('über')).toEqual(['Überdorf AG']);
        expect(names('hausen')).toEqual([]);
        expect(names('  ')).toEqual([]);
    });

    it('zeigt höchstens die festgelegte Zahl Treffer aus der ganzen Liste', async () => {
        expect(await searchMunicipalities('s')).toHaveLength(
            MUNICIPALITY_LIMIT,
        );
    });
});
