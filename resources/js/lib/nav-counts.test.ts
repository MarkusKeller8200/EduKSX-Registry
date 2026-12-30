import { describe, expect, it } from 'vite-plus/test';
import { withNavCounts } from '@/lib/nav-counts';

const groups = [
    {
        id: 'zuteilung',
        label: 'Zuteilung',
        items: [
            { id: 'meldungen', label: 'Rückmeldungen der Eltern' },
            { id: 'liste', label: 'Prüfliste' },
        ],
    },
    { id: 'hilfe', label: 'Hilfe', href: '/hilfe' },
];

describe('withNavCounts', () => {
    it('lässt das Menü ohne Zahlen unverändert', () => {
        expect(withNavCounts(groups, undefined)).toBe(groups);
    });

    it('setzt die Anzahl nur beim passenden Eintrag', () => {
        const [first, second] = withNavCounts(groups, {
            meldungen: 3,
            unbekannt: 9,
        });
        expect(first?.items?.map((item) => item.count)).toEqual([3, undefined]);
        expect(first?.items?.[0]?.label).toBe('Rückmeldungen der Eltern');
        expect(second?.items).toBeUndefined();
    });

    it('ändert die Einträge für Pfad, Suche und Sitemap nicht', () => {
        withNavCounts(groups, { meldungen: 3 });
        expect(groups[0]?.items?.[0]).not.toHaveProperty('count');
    });
});
