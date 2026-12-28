import { describe, expect, it, vi } from 'vite-plus/test';
import { adoptStored } from '@/hooks/use-stored-values';

const form = (state: { isDirty?: boolean; processing?: boolean } = {}) => ({
    isDirty: false,
    processing: false,
    setData: vi.fn<(update: (data: { a: string }) => { a: string }) => void>(),
    setDefaults: vi.fn<(fields: Partial<{ a: string }>) => void>(),
    clearErrors: vi.fn<() => void>(),
    ...state,
});
const OLD = JSON.stringify({ a: 'alt' });

describe('Gespeicherten Stand übernehmen (#605)', () => {
    it('folgt dem Server, wenn nichts Ungespeichertes im Formular steht', () => {
        const page = form();
        expect(adoptStored(page, OLD, { a: 'neu' })).toBe('{"a":"neu"}');
        expect(page.setDefaults).toHaveBeenCalledWith({ a: 'neu' });
        expect(page.setData.mock.calls[0][0]({ a: 'alt' })).toEqual({
            a: 'neu',
        });
        expect(page.clearErrors).toHaveBeenCalled();
    });

    it.each([{ isDirty: true }, { processing: true }])(
        'lässt Eingaben stehen und holt den Stand später nach: %o',
        (state) => {
            const page = form(state);
            expect(adoptStored(page, OLD, { a: 'neu' })).toBe(OLD);
            expect(page.setData).not.toHaveBeenCalled();
        },
    );

    it('tut nichts bei gleichem Stand', () => {
        const page = form();
        expect(adoptStored(page, OLD, { a: 'alt' })).toBe(OLD);
        expect(page.setData).not.toHaveBeenCalled();
    });
});
