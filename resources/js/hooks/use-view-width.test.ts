import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

describe('Ansicht im Elternzugang', () => {
    const open = async (stored: Record<string, string>) => {
        const values = new Map(Object.entries(stored));
        vi.resetModules();
        vi.stubGlobal('window', {
            localStorage: {
                getItem: (key: string) => values.get(key) ?? null,
                setItem: (key: string, value: string) => values.set(key, value),
            },
        });
        vi.doMock('react', async (original) => ({
            ...(await original<typeof import('react')>()),
            useSyncExternalStore: (_: unknown, read: () => unknown) => read(),
        }));

        return { values, ...(await import('@/hooks/use-view-width')) };
    };

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.doUnmock('react');
    });

    it('startet darstellungsoptimiert, auch wenn die Registry sonst breit ist', async () => {
        const { useParentViewWidth } = await open({ 'eduksx:ansicht': 'wide' });

        expect(useParentViewWidth()[0]).toBe('optimized');
    });

    it('merkt sich eine Wahl nur für den Elternzugang', async () => {
        const { useParentViewWidth, values } = await open({
            'eduksx:ansicht': 'full',
        });
        useParentViewWidth()[1]('wide');

        expect(useParentViewWidth()[0]).toBe('wide');
        expect(Object.fromEntries(values)).toEqual({
            'eduksx:ansicht': 'full',
            'registry:ansicht-eltern': 'wide',
        });
    });

    it('verwirft unbekannte Werte', async () => {
        const { useParentViewWidth } = await open({
            'registry:ansicht-eltern': 'xx',
        });

        expect(useParentViewWidth()[0]).toBe('optimized');
    });
});
