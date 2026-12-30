import { describe, expect, it } from 'vite-plus/test';
import {
    changedKeys,
    duplicateColumns,
    normalizeColumn,
    placedFields,
    searchFields,
} from '@/lib/import-profile';
import type { ProfileArea } from '@/lib/import-profile';

const field = (key: string, label: string, column = '') => ({
    key,
    label,
    column,
    recognized: false,
});
const areas: ProfileArea[] = [
    {
        key: 'student',
        label: 'Lernende',
        restricted: false,
        groups: [
            {
                label: 'Kontakt und Adresse',
                fields: [
                    field('mobile_phone', 'Telefon mobil', 'Mobil'),
                    field('street_address', 'Adresse'),
                ],
            },
        ],
    },
    {
        key: 'guardian1',
        label: 'Erziehungsberechtigte Person 1',
        restricted: false,
        groups: [
            {
                label: 'Kontakt und Adresse',
                fields: [field('guardian1_mobile_phone', 'Mobile')],
            },
        ],
    },
];
const fields = placedFields(areas);
const saved = { mobile_phone: 'Mobil' };
const keys = (list: { key: string }[]) => list.map((f) => f.key);

describe('Importprofil', () => {
    it('vergleicht Spaltennamen wie der Import', () => {
        expect(normalizeColumn(' Schüler-ID ')).toBe('schuelerid');
        expect(normalizeColumn('KLP E-Mail')).toBe('klpemail');
    });

    it('meldet einen Spaltennamen bei mehreren Feldern, leere Felder nie', () => {
        expect(duplicateColumns(fields, saved)).toEqual([]);
        const found = duplicateColumns(fields, {
            ...saved,
            guardian1_mobile_phone: ' mobil ',
        });
        expect(found).toHaveLength(1);
        expect(found[0]?.column).toBe('Mobil');
        expect(keys(found[0]?.fields ?? [])).toEqual([
            'mobile_phone',
            'guardian1_mobile_phone',
        ]);
    });

    it('sucht über alle Bereiche, auch im Spaltennamen', () => {
        expect(keys(searchFields(fields, saved, 'mobil'))).toEqual([
            'mobile_phone',
            'guardian1_mobile_phone',
        ]);
        expect(keys(searchFields(fields, saved, 'person 1 mobil'))).toEqual([
            'guardian1_mobile_phone',
        ]);
        expect(
            keys(searchFields(fields, { street_address: 'Straße' }, 'stra')),
        ).toEqual(['street_address']);
        expect(searchFields(fields, saved, '  ')).toEqual([]);
        expect(searchFields(fields, saved, 'xyz')).toEqual([]);
    });

    it('zählt nur echte Änderungen', () => {
        expect(changedKeys(fields, { mobile_phone: 'Mobil ' })).toEqual([]);
        expect(
            changedKeys(fields, { mobile_phone: '', street_address: 'Adr' }),
        ).toEqual(['mobile_phone', 'street_address']);
    });
});
