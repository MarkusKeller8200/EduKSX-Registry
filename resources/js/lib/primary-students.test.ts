import { describe, expect, it } from 'vite-plus/test';
import {
    bistaState,
    bistaText,
    filterStudents,
    NO_FILTER,
    sortStudents,
    type BistaField,
    type PrimaryStudent,
} from './primary-students';

const student = (
    id: string,
    part: Partial<PrimaryStudent> = {},
): PrimaryStudent => ({
    id,
    family_name: 'Muster',
    given_name: 'Lia',
    class_id: 'k1',
    class: '6a',
    school: 'Ahornweg',
    missing: [],
    invalid: [],
    ...part,
});
const list = [
    student('1', { family_name: 'Zeller', given_name: 'Noah' }),
    student('2', {
        class: '6b',
        school: 'Erlenhof',
        missing: ['social_security_number'],
    }),
    student('3', {
        family_name: 'Ärni',
        class_id: null,
        class: 'ohne Klasse',
        school: '',
        missing: ['gender', 'isr'],
    }),
];
const ids = (students: PrimaryStudent[]) => students.map((s) => s.id).join('');

describe('filterStudents', () => {
    it('sucht nach Vor- und Nachnamen in beiden Reihenfolgen', () => {
        for (const query of ['zeller noah', 'Noah Zeller', ' noah ']) {
            expect(ids(filterStudents(list, { ...NO_FILTER, query }))).toBe(
                '1',
            );
        }
    });

    it('verbindet Kennzahl, Klasse und fehlende Angaben', () => {
        const pick = (part: Partial<typeof NO_FILTER>) =>
            ids(filterStudents(list, { ...NO_FILTER, ...part }));
        expect(pick({ view: 'unassigned' })).toBe('3');
        expect(pick({ view: 'ahv' })).toBe('2');
        expect(pick({ details: 'offen' })).toBe('23');
        expect(pick({ details: 'offen', className: 'Erlenhof, 6b' })).toBe('2');
        expect(pick({ details: 'vollstaendig' })).toBe('1');
        expect(pick({ view: 'unassigned', className: 'Erlenhof, 6b' })).toBe(
            '',
        );
    });
});

describe('sortStudents', () => {
    it('sortiert nach Name mit Umlauten', () => {
        const sort = (direction: 'asc' | 'desc') =>
            ids(sortStudents(list, { key: 'family_name', direction }));
        expect(sort('asc')).toBe('321');
        expect(sort('desc')).toBe('123');
    });

    it('lässt «ohne Klasse» in jeder Richtung am Schluss', () => {
        const sort = (direction: 'asc' | 'desc') =>
            ids(sortStudents(list, { key: 'school', direction }));
        expect(sort('asc')).toBe('123');
        expect(sort('desc')).toBe('213');
    });
});

describe('BISTA-Stand', () => {
    const labels = {
        social_security_number: 'AHV-Nummer',
        gender: 'Geschlecht',
        isr: 'ISR',
    } as Record<BistaField, string>;

    it('nennt fehlende und ungültige Felder', () => {
        expect(bistaText(list[0], labels)).toBe('Nichts nachzutragen');
        expect(bistaText(list[1], labels)).toBe('AHV-Nummer fehlt');
        expect(bistaText(list[2], labels)).toBe('Geschlecht, ISR fehlen');
        const wrong = student('4', {
            missing: ['social_security_number', 'isr'],
            invalid: ['social_security_number'],
        });
        expect(bistaText(wrong, labels)).toBe('AHV-Nummer ungültig; ISR fehlt');
        expect([list[0], list[1], wrong].map(bistaState)).toEqual([
            'complete',
            'incomplete',
            'invalid',
        ]);
    });
});
