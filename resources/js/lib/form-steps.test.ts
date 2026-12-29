import { describe, expect, it } from 'vite-plus/test';
import {
    availableStep,
    FORM_STEPS,
    partOfField,
    stepFromHash,
    stepHash,
    stepOfField,
    visibleSteps,
} from '@/lib/form-steps';

const ids = (secondTalk: boolean, specialNeeds: boolean) =>
    visibleSteps(secondTalk, specialNeeds).map((s) => s.id);

describe('Schritte des Übertrittsformulars', () => {
    it('zeigt vier Schritte und die übrigen nur, wenn sie nötig sind', () => {
        expect(ids(false, false)).toEqual([
            'daten',
            'gespraech',
            'ze1',
            'abschluss',
        ]);
        expect(ids(true, true)).toEqual([
            'daten',
            'gespraech',
            'ze1',
            'zweitgespraech',
            'ze2',
            'sonderpaedagogik',
            'abschluss',
        ]);
    });

    it('findet jeden Schritt aus seinem Fragment wieder', () => {
        for (const { id } of FORM_STEPS) {
            expect(stepFromHash(stepHash(id))).toBe(id);
        }
        expect(stepFromHash('')).toBe('daten');
        expect(stepFromHash('#schritt=unbekannt')).toBe('daten');
    });

    it('nennt Zweitgespräch, ZE2 und Massnahmen nicht in der Adresse', () => {
        for (const id of ['zweitgespraech', 'ze2', 'sonderpaedagogik']) {
            expect(stepHash(id)).toMatch(/^#schritt=[a-z]$/);
        }
    });

    it('behält beim Personenwechsel den Schritt, sofern es ihn gibt', () => {
        const short = visibleSteps(false, false);
        expect(availableStep('gespraech', short)).toBe('gespraech');
        expect(availableStep('zweitgespraech', short)).toBe('ze1');
        expect(availableStep('ze2', short)).toBe('ze1');
        expect(availableStep('sonderpaedagogik', short)).toBe('daten');
    });

    it('ordnet Felder dem Schritt zu', () => {
        expect(stepOfField('personal.reviewed')).toBe('daten');
        expect(stepOfField('special_needs')).toBe('daten');
        expect(stepOfField('preliminary_talk_on')).toBe('gespraech');
        expect(stepOfField('ze1.levels.mathematics')).toBe('ze1');
        expect(stepOfField('ze2.guardians_present')).toBe('zweitgespraech');
        expect(stepOfField('ze2.file_note')).toBe('zweitgespraech');
        expect(stepOfField('ze2.levels.mathematics')).toBe('ze2');
        expect(stepOfField('ze2.parent_consent')).toBe('ze2');
        expect(stepOfField('remarks.remarks')).toBe('abschluss');
        expect(stepOfField('lock_version')).toBeNull();
        expect(partOfField('guardians.1.email')).toBe('guardians');
        expect(partOfField('ze1.division')).toBeNull();
    });
});
