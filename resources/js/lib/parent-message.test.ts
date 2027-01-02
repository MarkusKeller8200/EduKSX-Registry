import { describe, expect, it } from 'vite-plus/test';
import { acceptLabel, askBefore, hintsOf } from '@/lib/parent-message';
import type { ParentMessage } from '@/types/parent-reports';

const message = (more: Partial<ParentMessage> = {}): ParentMessage => ({
    id: 'm1',
    items: ['m1'],
    kind: 'person',
    url: '/verwaltung/elternmeldungen/m1',
    invited: false,
    without_letter: false,
    student_id: 's1',
    student: 'Lina Beispiel',
    class_name: '6a, Schulhaus Muster',
    label: 'Rufname',
    person: null,
    relation: null,
    reported_on: '2027-01-10',
    blocked: null,
    related: [],
    reveals: false,
    changes: [
        {
            field: 'call_name',
            label: 'Rufname',
            current: 'Lina',
            reported: 'Lili',
        },
    ],
    ...more,
});
const SAME = [
    { field: 'locality', label: 'Ort', current: 'Muster', reported: 'Muster' },
];

describe('Beschriftung des Entscheids', () => {
    it('ein Hinweis wird erledigt, alles andere übernommen', () => {
        expect(acceptLabel(message({ kind: 'note' }))).toBe('Erledigt');
        for (const kind of [
            'person',
            'address',
            'phone',
            'email',
            'second_guardian',
        ] as const) {
            expect(acceptLabel(message({ kind }))).toBe('Übernehmen');
        }
    });
});

describe('Hinweise vor dem Entscheid', () => {
    it('ohne Besonderheit keine', () => {
        expect(hintsOf(message())).toEqual([]);
    });

    it('gesperrt: nur der Grund, auch bei einem Hinweis oder gleichem Wert', () => {
        const blocked = 'Dafür fehlt das Recht.';
        expect(hintsOf(message({ blocked, changes: SAME }))).toEqual([blocked]);
        expect(hintsOf(message({ blocked, kind: 'note' }))).toEqual([blocked]);
    });

    it('Hinweis der Eltern ändert keine Personalien', () => {
        const hints = hintsOf(message({ kind: 'note' }));
        expect(hints).toHaveLength(1);
        expect(hints[0]).toContain('ändert keine Personalien');
    });

    it('gleicher Wert nur, wenn alle Felder gleich sind', () => {
        const text = 'Der gemeldete Wert steht bereits in den Personalien.';
        expect(hintsOf(message({ changes: SAME }))).toEqual([text]);
        expect(
            hintsOf(message({ changes: [...SAME, ...message().changes] })),
        ).toEqual([]);
    });

    it('neue E-Mail-Adresse muss die Person bestätigen', () => {
        expect(
            hintsOf(message({ kind: 'email', person: 'Eva Beispiel' })),
        ).toEqual(['Eva Beispiel muss die neue Adresse erneut bestätigen.']);
    });

    it('zweite Person erhält noch keinen Zugang', () => {
        const hints = hintsOf(message({ kind: 'second_guardian' }));
        expect(hints[0]).toContain('erziehungsberechtigt');
        expect(hints[1]).toContain(
            'Einen Elternzugang erhält sie damit noch nicht.',
        );
    });

    it('zweite Person immer mit Rückfrage, eingeladene mit Hinweis zu Link und Code', () => {
        const own = askBefore(message({ kind: 'second_guardian' }));
        expect(own?.text).not.toContain('Link und Code');
        const invited = askBefore(
            message({ kind: 'second_guardian', invited: true }),
        );
        expect(invited?.text).toContain('beweist nicht, wer sie ist');
        expect(askBefore(message({ kind: 'phone' }))).toBeNull();
        expect(
            askBefore(message({ kind: 'address', reveals: true })),
        ).not.toBeNull();
    });

    it('fehlt die Angabe beim Kind, weist die Meldung darauf hin', () => {
        const missing = hintsOf(
            message({
                kind: 'address',
                changes: [
                    { ...message({}).changes[0], current: null, reported: 'x' },
                ],
            }),
        );
        expect(missing[0]).toContain('ob sie absichtlich fehlt');
    });

    it('Adresse: wer danach mehr sieht, und was dazu noch gemeldet ist', () => {
        const child = hintsOf(message({ kind: 'address' }));
        expect(child).toHaveLength(1);
        expect(child[0]).toContain('nur diese Angabe gemeldet');

        const person = hintsOf(
            message({
                kind: 'address',
                person: 'Eva Beispiel',
                related: ['PLZ', 'Ort'],
                reveals: true,
            }),
        );
        expect(person[0]).toContain('neu an der gleichen Anschrift');
        expect(person[1]).toContain(
            'Zur Adresse von Eva Beispiel ist auch gemeldet: PLZ, Ort.',
        );
    });
});
