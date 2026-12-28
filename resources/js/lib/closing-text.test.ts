import { describe, expect, it } from 'vite-plus/test';
import { closingLists } from '@/lib/closing-text';

const lists = (
    students: number | null,
    signatures = 0,
    until: string | null = null,
) =>
    closingLists({
        open_students_count: students,
        running_signatures_count: signatures,
        class_announcement_until: until,
    });
const items = (result: ReturnType<typeof lists>, title: string) =>
    result.find((list) => list.title === title)?.items ?? [];

describe('closingLists', () => {
    it('lässt «Noch offen» weg, wenn nichts offen oder die Zahl unbekannt ist', () => {
        for (const students of [0, null]) {
            expect(lists(students).map((list) => list.title)).toEqual([
                'Endet sofort',
                'Wird endgültig gelöscht',
            ]);
        }
    });

    it('nennt offene Punkte in Einzahl und Mehrzahl', () => {
        const one = items(lists(1, 1), 'Noch offen');
        expect(one[0]).toBe('1 Kind ohne abgeschlossenes Formular');
        expect(one[1]).toMatch(/^1 laufende digitale Unterschrift,/);
        const many = items(lists(3, 2), 'Noch offen');
        expect(many[0]).toBe('3 Kinder ohne abgeschlossenes Formular');
        expect(many[1]).toMatch(/^2 laufende digitale Unterschriften,/);
    });

    it('nennt das Ende der Klassenzuteilung im Elternzugang nur, wenn sie läuft', () => {
        const text = (until: string | null) =>
            items(lists(0, 0, until), 'Endet sofort').join(' ');
        expect(text('2027-07-15')).toContain('15.07.2027');
        expect(text(null)).not.toContain('Klassenzuteilung');
    });
});
