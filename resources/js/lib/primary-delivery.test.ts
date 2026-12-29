import { describe, expect, it } from 'vite-plus/test';
import {
    deliveryHint,
    mainAction,
    otherActions,
    type PrimaryDelivery,
} from './primary-delivery';

const base: PrimaryDelivery = {
    round: { id: 'r', name: 'Einschulung SJ 2027/28' },
    state: 'not_started',
    due_on: '2027-01-27',
    delivered_on: null,
    completed_on: null,
    classes: null,
    students: null,
    unassigned: null,
    bista_incomplete: null,
    expired: false,
    continue_url: null,
    upload_url: '/liste',
    students_url: '/kinder',
    classes_url: '/klassen',
};
const delivered = {
    ...base,
    delivered_on: '2026-12-01',
    classes: 2,
    students: 30,
    unassigned: 0,
    bista_incomplete: 0,
};

describe('mainAction', () => {
    it.each<[string, PrimaryDelivery, string, string]>([
        ['noch nicht begonnen', base, 'Klassenlisten importieren', '/liste'],
        [
            'angefangener Import',
            { ...base, state: 'in_progress', continue_url: '/weiter' },
            'Daten ergänzen',
            '/weiter',
        ],
        [
            'ohne Klasse',
            { ...delivered, state: 'in_progress', unassigned: 2 },
            'Daten ergänzen',
            '/kinder#ohne',
        ],
        [
            'alles vollständig',
            { ...delivered, state: 'in_progress' },
            'Lieferung abschliessen',
            '/kinder#abschliessen',
        ],
        [
            'unvollständig',
            { ...delivered, state: 'incomplete', bista_incomplete: 3 },
            'Fehlende Angaben prüfen',
            '/kinder?fehlend=1',
        ],
        [
            'Frist überschritten',
            { ...delivered, state: 'overdue' },
            'Lieferung abschliessen',
            '/kinder#abschliessen',
        ],
        [
            'Frist überschritten mit Lücken',
            { ...delivered, state: 'overdue', bista_incomplete: 3 },
            'Fehlende Angaben prüfen',
            '/kinder?fehlend=1',
        ],
        [
            'Frist überschritten, nichts geliefert',
            { ...base, state: 'overdue' },
            'Klassenlisten importieren',
            '/liste',
        ],
        [
            'abgeschlossen',
            { ...delivered, state: 'completed', completed_on: '2026-12-24' },
            'Lernende prüfen',
            '/kinder',
        ],
    ])('%s', (_name, delivery, label, href) => {
        expect(mainAction(delivery)).toMatchObject({ label, href });
    });
});

describe('otherActions', () => {
    it('zeigt mit der Hauptaktion genau die drei Hauptfunktionen', () => {
        for (const d of [base, delivered]) {
            expect(
                [mainAction(d), ...otherActions(d)].map((a) => a.kind).sort(),
            ).toEqual(['classes', 'import', 'students']);
        }
    });

    it('fragt beim erneuten Import nur nach einem Abschluss nach', () => {
        const asks = (d: PrimaryDelivery) =>
            otherActions(d).find((a) => a.kind === 'import')?.asks;
        expect(asks({ ...delivered, state: 'incomplete' })).toBe(false);
        expect(
            asks({
                ...delivered,
                state: 'completed',
                completed_on: '2026-12-24',
            }),
        ).toBe(true);
    });

    it('bietet nach Ablauf der Frist keinen Import mehr an', () => {
        const d = { ...delivered, state: 'expired' as const, expired: true };
        expect(otherActions(d).map((a) => a.kind)).toEqual(['classes']);
    });
});

it('nennt fehlende Angaben und Lernende ohne Klasse', () => {
    expect(
        deliveryHint({
            ...delivered,
            state: 'incomplete',
            bista_incomplete: 1,
            unassigned: 2,
        }),
    ).toBe('Bei 1 lernenden Person fehlen Angaben. 2 ohne Klasse.');
});
