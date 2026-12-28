import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { readTestBarHidden, writeTestBarHidden } from './use-test-bar';

function browser(locked = false) {
    const stored = new Map<string, string>();
    const guard = (): void => {
        if (locked) {
            throw new Error('gesperrt');
        }
    };
    const scrollTo = vi.fn();
    vi.stubGlobal('window', {
        localStorage: {
            getItem: (key: string) => {
                guard();
                return stored.get(key) ?? null;
            },
            setItem: (key: string, value: string) => {
                guard();
                stored.set(key, value);
            },
            removeItem: (key: string) => {
                guard();
                stored.delete(key);
            },
        },
        dispatchEvent: vi.fn(),
        requestAnimationFrame: (run: () => void) => run(),
        scrollTo,
    });

    return { stored, scrollTo };
}

afterEach(() => vi.unstubAllGlobals());

describe('Leiste «Testmodus»', () => {
    it('ist ohne Wahl offen und merkt sich das Einklappen', () => {
        const { stored, scrollTo } = browser();
        expect(readTestBarHidden()).toBe(false);
        writeTestBarHidden(true);
        expect(readTestBarHidden()).toBe(true);
        expect(stored.size).toBe(1);
        expect(scrollTo).not.toHaveBeenCalled();
    });

    it('löscht die Wahl beim Einblenden und springt an den Anfang', () => {
        const { stored, scrollTo } = browser();
        writeTestBarHidden(true);
        writeTestBarHidden(false);
        expect(readTestBarHidden()).toBe(false);
        expect(stored.size).toBe(0);
        expect(scrollTo).toHaveBeenCalledOnce();
    });

    it('gilt bei gesperrtem Speicher für diese Seite', () => {
        browser(true);
        writeTestBarHidden(true);
        expect(readTestBarHidden()).toBe(true);
        writeTestBarHidden(false);
        expect(readTestBarHidden()).toBe(false);
    });
});
