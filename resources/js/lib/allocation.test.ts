import { describe, expect, it } from 'vite-plus/test';
import { allDone } from '@/lib/allocation';
import type { AllocationTask } from '@/types/allocation';

const task = (known: boolean) => ({ known }) as AllocationTask;

describe('allDone', () => {
    it('sagt nur dann «alle», wenn das Konto jeden Stand sieht (#868)', () => {
        expect(allDone([task(true), task(true)])).toBe(
            'Alle Aufgaben der Zuteilung sind abgeschlossen.',
        );
        expect(allDone([task(true), task(false)])).toContain(
            'deren Stand Sie sehen',
        );
    });
});
