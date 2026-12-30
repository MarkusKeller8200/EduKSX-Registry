import { expect, test } from 'vite-plus/test';
import { clock, secondsLeft, spoken } from '@/lib/remaining';

test('Sekunden bis zum Ende, nie negativ', () => {
    const now = Date.parse('2026-12-30T12:00:00Z');
    expect(secondsLeft('2026-12-30T12:14:05Z', now)).toBe(845);
    expect(secondsLeft('2026-12-30T11:59:00Z', now)).toBe(0);
});

test('Anzeige und Ansage', () => {
    expect(clock(845)).toBe('14:05');
    expect(clock(9)).toBe('0:09');
    expect(spoken(845)).toBe('');
    expect(spoken(300)).toContain('5 Minuten');
    expect(spoken(120)).toContain('2 Minuten');
    expect(spoken(59)).toContain('1 Minute');
    expect(spoken(0)).toBe('');
});
