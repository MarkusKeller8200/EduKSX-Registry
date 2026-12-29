import { describe, expect, it } from 'vite-plus/test';
import { formatNumber, numberState } from './social-security-number';

describe('AHV-Nummer beim Eintippen', () => {
    it('gliedert die Ziffern und lässt den Rest weg', () => {
        expect(formatNumber('7569217 0769-85x9')).toBe('756.9217.0769.85');
        expect(formatNumber('7569')).toBe('756.9');
        expect(formatNumber('abc')).toBe('');
    });

    it('meldet Land, Länge und Prüfziffer', () => {
        expect(numberState('75')).toBe('incomplete');
        expect(numberState('757.1')).toBe('country');
        expect(numberState('756.9217.0769.8')).toBe('incomplete');
        expect(numberState('756.9217.0769.85')).toBe('valid');
        expect(numberState('756.9217.0769.84')).toBe('check_digit');
    });
});
