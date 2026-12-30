import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { guardBack, installBackGuard } from '@/lib/back-guard';

/** Verlauf wie im Browser: Der Wechsel ist geschehen, wenn `popstate` kommt, und `go` wirkt erst später. */
class Browser extends EventTarget {
    entries: unknown[] = [{ page: 0 }, { page: 1 }, { page: 2 }];
    index = 1;
    shown = 1;
    readonly navigation: { currentEntry: { index: number } } & EventTarget;
    readonly history = {
        go: (steps: number) => queueMicrotask(() => this.travel(steps)),
    };

    constructor() {
        super();
        const navigation = new EventTarget();
        Object.defineProperty(navigation, 'currentEntry', {
            get: () => ({ index: this.index }),
        });
        this.navigation = navigation as Browser['navigation'];
    }

    /** wie Chromium am Fenster: nur die Reihenfolge der Anmeldung zählt, nicht `capture` */
    addEventListener(
        type: string,
        listener: EventListenerOrEventListenerObject | null,
    ): void {
        super.addEventListener(type, listener);
    }

    travel(steps: number): void {
        this.index += steps;
        const event = new Event('popstate');
        Object.assign(event, { state: this.entries[this.index] });
        this.dispatchEvent(event);
        this.dispatchEvent(new Event('hashchange'));
    }

    /** eine Seite schreibt ihre Adresse neu, die Stelle bleibt */
    replace(): void {
        const change = new Event('currententrychange');
        Object.assign(change, { navigationType: 'replace' });
        this.navigation?.dispatchEvent(change);
    }

    /** Sprungziel auf derselben Seite */
    jump(): void {
        this.entries.splice(this.index + 1, Infinity, { page: 'anker' });
        this.index += 1;
        const change = new Event('currententrychange');
        Object.assign(change, { navigationType: 'push' });
        this.navigation?.dispatchEvent(change);
        const event = new Event('popstate');
        Object.assign(event, { state: null });
        this.dispatchEvent(event);
    }
}

const settled = () => new Promise((resolve) => setTimeout(resolve));

describe.each([true, false])('Zurück-Taste (Navigation API: %s)', (api) => {
    let browser: Browser;
    let dirty: boolean;
    let ask: ReturnType<typeof vi.fn<(go: () => void) => void>>;
    let off: (() => void)[];

    beforeEach(() => {
        browser = new Browser();
        if (!api) {
            Object.defineProperty(browser, 'navigation', { value: undefined });
        }
        vi.stubGlobal('window', browser);
        dirty = true;
        ask = vi.fn();
        off = [installBackGuard()];
        // wie Inertia, das nach der Sperre startet: zeigt die Seite zum neuen Eintrag
        browser.addEventListener('popstate', () => {
            browser.shown = browser.index;
        });
        off.push(guardBack(() => dirty, ask));
    });
    afterEach(() => {
        off.forEach((remove) => remove());
        vi.unstubAllGlobals();
    });

    it('fragt nach und behält Seite und Adresse', async () => {
        browser.travel(-1);
        await settled();
        expect(ask).toHaveBeenCalledTimes(1);
        expect([browser.index, browser.shown]).toEqual([1, 1]);
    });

    it('fragt auch beim zweiten Mal', async () => {
        browser.travel(-1);
        await settled();
        browser.travel(-1);
        await settled();
        expect(ask).toHaveBeenCalledTimes(2);
        expect([browser.index, browser.shown]).toEqual([1, 1]);
    });

    it('geht nach «Verwerfen» zurück, auch wenn die Seite noch offene Eingaben meldet', async () => {
        browser.travel(-1);
        await settled();
        ask.mock.calls[0][0]();
        await settled();
        expect(ask).toHaveBeenCalledTimes(1);
        expect([browser.index, browser.shown]).toEqual([0, 0]);
    });

    it('geht ohne offene Eingaben ohne Rückfrage zurück', async () => {
        dirty = false;
        browser.travel(-1);
        await settled();
        expect(ask).not.toHaveBeenCalled();
        expect(browser.shown).toBe(0);
    });

    it('zeigt den Schritten im # die andere Adresse nicht und verträgt eine neu geschriebene Adresse', async () => {
        const seen: number[] = [];
        browser.addEventListener('hashchange', () => seen.push(browser.index));
        browser.addEventListener('hashchange', () => browser.replace());
        browser.travel(-1);
        browser.replace();
        await settled();
        expect(ask).toHaveBeenCalledTimes(1);
        expect(seen).toEqual([1]);
        expect(browser.index).toBe(1);
    });

    it('fragt bei mehreren Sperren nur einmal, zuerst im zuletzt geöffneten Fenster', async () => {
        const sheet = vi.fn<(go: () => void) => void>();
        off.push(guardBack(() => true, sheet));
        browser.travel(-1);
        await settled();
        expect(sheet).toHaveBeenCalledTimes(1);
        expect(ask).not.toHaveBeenCalled();
    });

    it('lässt Sprungziele auf der Seite zu', async () => {
        browser.jump();
        await settled();
        expect(ask).not.toHaveBeenCalled();
        browser.travel(-1);
        await settled();
        expect(ask).toHaveBeenCalledTimes(1);
        expect(browser.index).toBe(2);
    });

    if (api) {
        it('erkennt die Vorwärts-Taste', async () => {
            browser.travel(1);
            await settled();
            expect([browser.index, browser.shown]).toEqual([1, 1]);
            ask.mock.calls[0][0]();
            await settled();
            expect(browser.shown).toBe(2);
        });
    }
});
