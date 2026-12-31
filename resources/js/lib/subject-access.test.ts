import { describe, expect, it } from 'vite-plus/test';
import { missingSteps, openAtStart, validReference } from './subject-access';
import type { RequestInput } from './subject-access';

const complete: RequestInput = {
    subject: 'student',
    requester: 'guardian_1',
    reference: 'DS-2027/4',
    confirmed: true,
    authority: true,
    copies: false,
    copiesConfirmed: false,
};
const parts = (change: Partial<RequestInput>) =>
    missingSteps({ ...complete, ...change }).map((step) => step.part);

describe('Auskunft nach § 20 IDG', () => {
    it('gibt den Download erst nach allen Pflichtangaben frei', () => {
        expect(parts({})).toEqual([]);
        expect(parts({ requester: null })).toEqual([1]);
        expect(parts({ reference: '' })).toEqual([2]);
        expect(parts({ confirmed: false, authority: false })).toEqual([2, 2]);
        expect(parts({ copies: true })).toEqual([3]);
        expect(parts({ copies: true, copiesConfirmed: true })).toEqual([]);
    });

    it('verlangt bei Eltern über sich selbst weder Person noch Befugnis', () => {
        expect(
            parts({
                subject: 'guardian_2',
                requester: null,
                authority: false,
                copies: true,
            }),
        ).toEqual([]);
        expect(parts({ subject: 'guardian_2', confirmed: false })).toEqual([2]);
    });

    it('prüft die Geschäftsnummer wie der Server', () => {
        expect(validReference('DS-2027/4')).toBe(true);
        expect(validReference('Muster')).toBe(false);
        expect(validReference('Müller 7')).toBe(false);
        expect(validReference(' 1 ')).toBe(false);
    });

    it('öffnet nach einem Prüffehler die betroffenen Bereiche', () => {
        expect(openAtStart([])).toEqual([1]);
        expect(openAtStart(['reference', 'confirmed', 'copies'])).toEqual([
            2, 3,
        ]);
    });
});
