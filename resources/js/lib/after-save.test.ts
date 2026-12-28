import { describe, expect, it } from 'vite-plus/test';
import {
    acceptedVersion,
    afterOwnSave,
    afterSave,
    keepTyping,
    mergeSaved,
} from '@/lib/after-save';

/** Formular wie `useForm`: Eingaben, gespeicherter Stand und funktionale Änderung */
function form<T extends object>(data: T) {
    return {
        data,
        defaults: data,
        setData(update: (data: T) => T) {
            this.data = update(this.data);
        },
        setDefaults(fields: Partial<T>) {
            this.defaults = { ...this.defaults, ...fields };
        },
    };
}

const version = (props: Record<string, unknown>) =>
    props.lock_version as number;

describe('Stand nach dem Speichern (#604)', () => {
    it('folgt dem eigenen Speichern', () => {
        expect(acceptedVersion(3, 4)).toBe(4);
    });

    it('bleibt beim alten, wenn jemand dazwischen gespeichert hat', () => {
        expect(acceptedVersion(3, 5)).toBe(3);
    });

    it('übernimmt den neuen Stand, ohne Getipptes zu verlieren', () => {
        const page = form({ lock_version: 3, note: 'a' });
        const saved = afterSave(page, version);
        page.setData((data) => ({ ...data, note: 'ab' }));
        saved({ props: { lock_version: 4 } });
        expect(page.data).toEqual({ lock_version: 4, note: 'ab' });
        expect(page.defaults).toEqual({ lock_version: 4, note: 'a' });
    });
});

describe('Stand vom Server (#604)', () => {
    it('folgt dem eigenen Speichern, auch wenn es den Stand um zwei erhöht', () => {
        const page = form({ lock_version: 0, note: 'a' });
        const saved = afterOwnSave(page);
        page.setData((data) => ({ ...data, note: 'ab' }));
        // seither hat jemand gespeichert (5): massgebend ist der eigene Stand
        saved({ props: { saved_version: 2, lock_version: 5 } });
        expect(page.data).toEqual({ lock_version: 2, note: 'ab' });
        expect(page.defaults).toEqual({ lock_version: 2, note: 'a' });
    });

    it('bleibt ohne Angabe beim gesendeten Stand', () => {
        const page = form({ lock_version: 3, note: 'a' });
        afterOwnSave(page)({ props: { saved_version: null, lock_version: 4 } });
        expect(page.data.lock_version).toBe(3);
    });
});

describe('Eingaben während des Speicherns (#605)', () => {
    it('lässt Getipptes stehen und übernimmt den Rest vom Server', () => {
        expect(
            mergeSaved(
                { a: 'neu getippt', b: 'x ' },
                { a: 'gesendet', b: 'x ' },
                { a: 'gesendet', b: 'x' },
            ),
        ).toEqual({ a: 'neu getippt', b: 'x' });
    });

    it('vergleicht verschachtelte Werte einzeln', () => {
        expect(
            mergeSaved(
                { values: { a: '12', b: '2' } },
                { values: { a: '1', b: '2' } },
                { values: { a: '1', b: '3' } },
            ),
        ).toEqual({ values: { a: '12', b: '3' } });
    });

    it('macht «Speichern» nach dem Weitertippen wieder aktiv', () => {
        const page = form({ signature: 'Gruss' });
        const saved = keepTyping(page, (props) => ({
            signature: props.signature as string,
        }));
        page.setData(() => ({ signature: 'Gruss und Dank' }));
        saved({ props: { signature: 'Gruss' } });
        expect(page.data.signature).toBe('Gruss und Dank');
        expect(page.defaults.signature).toBe('Gruss');
    });

    it('behält bei fremder Änderung den alten Stand', () => {
        const page = form({ lock_version: 1, message: 'a' });
        const saved = keepTyping(page, (props) => ({
            lock_version: props.lock_version as number,
            message: props.message as string,
        }));
        saved({ props: { lock_version: 3, message: 'fremd' } });
        expect(page.data).toEqual({ lock_version: 1, message: 'a' });
    });
});
