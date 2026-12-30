import { describe, expect, it } from 'vite-plus/test';
import {
    careerRows,
    currentAssignment,
    currentEvent,
    type CareerEvent,
    type ClassAssignment,
} from '@/lib/career-timeline';

const event = (
    id: string,
    event_type: string,
    occurred_on: string,
    school_year: string,
    more: Partial<CareerEvent> = {},
): CareerEvent => ({
    id,
    event_type,
    type_label: event_type,
    occurred_on,
    school_year,
    school_level: 'secondary',
    grade: 1,
    placement: 'Sek 1',
    origin_school: null,
    destination_school: null,
    lock_version: 0,
    ...more,
});
const period = (
    id: string,
    starts_on: string,
    ends_on: string | null,
    school_year: string,
    school_house_name = 'Ahorn',
    class_name: string | null = '1a',
): ClassAssignment => ({
    id,
    school_year,
    starts_on,
    ends_on,
    school_house_name,
    class_name,
});

describe('Zeitleiste der Schullaufbahn', () => {
    it('zeigt das Neueste zuerst und ordnet Zuteilungen dem Ereignis zu', () => {
        const rows = careerRows(
            [
                event('e', 'entry', '2025-08-18', '25/26'),
                event('p', 'promotion', '2026-08-17', '26/27', {
                    placement: 'Sek 2',
                }),
            ],
            [
                period('b', '2026-08-17', null, '26/27', 'Ahorn', '2a'),
                period('a', '2025-08-01', '2026-08-16', '25/26'),
            ],
        );
        expect(rows.map((r) => [r.kind, r.assignment?.id])).toEqual([
            ['promotion', 'b'],
            ['entry', 'a'],
        ]);
        expect(rows[0].from.placement).toBe('Sek 1');
        expect(rows[1].from.placement).toBeNull();
    });

    it('macht aus einem Wechsel ohne Ereignis einen eigenen Punkt', () => {
        const rows = careerRows(
            [event('e', 'entry', '2025-08-18', '25/26')],
            [
                period('a', '2025-08-18', '2025-09-09', '25/26'),
                // nahe beim Eintritt, der hat seine Zuteilung aber schon
                period('b', '2025-09-10', '2026-02-01', '25/26', 'Birke', '1b'),
                period('c', '2026-02-02', null, '25/26', 'Birke', '1c'),
            ],
        );
        expect(rows.map((r) => r.label)).toEqual([
            'Klassenwechsel',
            'Schulhauswechsel',
            'entry',
        ]);
        expect(rows[1].previous?.id).toBe('a');
    });

    it('zeigt einen Schulhauswechsel kurz nach einer Promotion als eigenen Punkt', () => {
        const rows = careerRows(
            [
                event('e', 'entry', '2025-08-18', '25/26'),
                event('p', 'promotion', '2026-08-17', '26/27'),
            ],
            [
                // von Hand zugeordnet, läuft über das Schuljahr hinaus
                period('a', '2025-08-18', '2026-09-06', '25/26'),
                period('b', '2026-09-07', null, '26/27', 'Birke', '2b'),
            ],
        );
        expect(rows.map((r) => r.label)).toEqual([
            'Schulhauswechsel',
            'promotion',
            'entry',
        ]);
        expect(rows[1].continued?.id).toBe('a');
    });

    it('hängt eine Zuteilung nie an einen Austritt', () => {
        const rows = careerRows(
            [
                event('e', 'entry', '2025-08-18', '25/26'),
                event('x', 'exit', '2026-01-31', '25/26', { placement: null }),
            ],
            [period('a', '2026-01-31', null, '25/26')],
        );
        expect(rows.find((r) => r.kind === 'exit')?.assignment).toBeNull();
        expect(rows.find((r) => r.kind === 'placement')?.key).toBe('a');
    });

    it('nennt eine Umstufung nur mit bekannter Abteilung', () => {
        const changed = (divisions: boolean) =>
            careerRows(
                [
                    event(
                        'e',
                        'entry',
                        '2025-08-18',
                        '25/26',
                        divisions ? { division: 'B' } : {},
                    ),
                    event(
                        'c',
                        'change',
                        '2025-12-01',
                        '25/26',
                        divisions ? { division: 'A' } : {},
                    ),
                ],
                [period('a', '2025-08-18', null, '25/26')],
            )[0];
        expect(changed(true).kind).toBe('restream');
        expect(changed(true).from.division).toBe('B');
        expect(changed(false).kind).toBe('change');
        expect(changed(false).continued?.id).toBe('a');
    });

    it('beginnt nach einem Austritt neu', () => {
        const rows = careerRows(
            [
                event('e', 'entry', '2023-08-18', '23/24'),
                event('x', 'exit', '2024-01-31', '23/24', { placement: null }),
                event('w', 'entry', '2025-08-18', '25/26', {
                    placement: 'Sek 3',
                }),
            ],
            [],
        );
        expect(rows[0].from.placement).toBeNull();
    });

    it('nimmt für heute nur, was heute gilt', () => {
        const events = [
            event('e', 'entry', '2025-08-18', '25/26'),
            event('p', 'promotion', '2026-08-17', '26/27', {
                placement: 'Sek 2',
            }),
        ];
        const periods = [
            period('b', '2026-08-17', null, '26/27'),
            period('a', '2025-08-18', '2026-08-16', '25/26'),
        ];
        expect(currentEvent(events, '2026-06-01')?.id).toBe('e');
        expect(currentAssignment(periods, '2026-06-01')?.id).toBe('a');
        expect(currentAssignment(periods, '2024-06-01')).toBeNull();
    });
});
