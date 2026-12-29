import { describe, expect, it } from 'vite-plus/test';
import {
    type Entry,
    type Placement,
    type Widget,
    collisions,
    fit,
    openEntries,
    recognise,
    samePlacement,
} from './form-placement';

const entry = (id: string, more: Partial<Entry> = {}): Entry => ({
    id,
    key: id.slice(2),
    page: Number(id[0]),
    kind: 'text',
    label: `Feld ${id}`,
    group: 'Kind',
    required: false,
    ...more,
});
const spot = (page: number, x: number, y: number, w = 40, h = 5) => ({
    page,
    x,
    y,
    w,
    h,
});
const widget = (name: string, at: ReturnType<typeof spot>, box = false) =>
    ({ ...at, name, label: '', box }) satisfies Widget;

const entries = [
    entry('1.family_name', { label: 'Kind: Name', required: true }),
    entry('1.agreed', { kind: 'box' }),
    entry('1.remarks', { kind: 'area' }),
    entry('1.header_name', { group: 'Kopf und Fuss' }),
];
const before: Placement = {
    fields: {
        '1.family_name': spot(1, 10, 50),
        '1.agreed': spot(1, 10, 80, 4, 4),
        '1.remarks': spot(1, 10, 100, 100, 20),
        '1.header_name': spot(1, 10, 10),
    },
    signatures: { teacher: spot(1, 10, 200, 60, 18) },
    code: { 1: { x: 174, y: 21 }, 2: { x: 174, y: 21 } },
    omitted: [],
};

describe('recognise', () => {
    it('lässt ohne Formularfelder alles an seiner Stelle', () => {
        expect(recognise(entries, before, [])).toEqual({
            placement: before,
            found: 0,
            missing: 0,
        });
    });

    it('nimmt zuerst den Namen, dann das nächste Feld derselben Art, und lässt den Rest offen', () => {
        const result = recognise(entries, before, [
            // mit Namen, weit weg von der bisherigen Stelle
            widget('Kind: Name', spot(1, 120, 240, 50, 6)),
            // ein Textfeld an der Stelle des Kästchens zählt nicht
            widget('x', spot(1, 10, 80, 4, 4)),
            widget('y', spot(1, 12, 82, 5, 4), true),
        ]);
        expect(result.placement.fields).toEqual({
            '1.family_name': spot(1, 120, 240, 50, 6),
            '1.agreed': spot(1, 12, 82, 4, 4),
            '1.header_name': before.fields['1.header_name'],
        });
        expect([result.found, result.missing]).toEqual([2, 1]);
        expect(openEntries(entries, result.placement).map((e) => e.id)).toEqual(
            ['1.remarks'],
        );
    });
});

describe('fit', () => {
    it('hält das Feld auf dem Blatt und mindestens so gross wie nötig', () => {
        expect(fit(spot(1, 209, -3, 1, 1), [5, 2.5])).toEqual(
            spot(1, 205, 0, 5, 2.5),
        );
    });
});

describe('collisions', () => {
    const check = (placement: Placement) =>
        collisions(entries, { teacher: 'Lehrperson' }, placement, {
            w: 25.5,
            h: 25.7,
        });

    it('meldet Felder auf Unterschrift und Code, je Seite', () => {
        expect(check(before)).toEqual([]);
        expect(
            check({
                ...before,
                fields: { '1.family_name': spot(1, 150, 30, 40, 5) },
                signatures: { teacher: spot(2, 170, 30, 30, 18) },
            }),
        ).toEqual([
            'Seite 1: «Kind: Name» liegt auf «Dokumentcode».',
            'Seite 2: «Dokumentcode» und «Unterschrift: Lehrperson» überdecken sich.',
        ]);
    });
});

describe('samePlacement', () => {
    const base: Placement = {
        fields: {
            '1.a': { page: 1, x: 1, y: 2, w: 3, h: 4 },
            '1.b': { page: 1, x: 5, y: 2, w: 3, h: 4 },
        },
        signatures: {},
        code: { 1: { x: 1, y: 1 }, 2: { x: 1, y: 1 } },
        omitted: ['1.c', '1.d'],
    };

    it('vergleicht den Inhalt, nicht die Reihenfolge', () => {
        const { '1.a': a, '1.b': b } = base.fields;
        const other = {
            ...base,
            fields: { '1.b': { h: 4, w: 3, y: 2, x: 5, page: 1 }, '1.a': a },
            omitted: ['1.d', '1.c'],
        };
        expect(samePlacement(base, other)).toBe(true);
        expect(
            samePlacement(base, {
                ...base,
                fields: { '1.a': { ...a, x: 1.5 }, '1.b': b },
            }),
        ).toBe(false);
    });
});
