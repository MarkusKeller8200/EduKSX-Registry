import { useSyncExternalStore } from 'react';

/**
 * Banner «Testmodus» ein- oder ausgeklappt (#802): Die Wahl liegt nur im Browser und bleibt über Seitenwechsel und
 * Neuladen bestehen. Eingeklappt ist vom Banner nichts zu sehen, damit Bildschirmfotos ohne es entstehen.
 */
const KEY = 'registry:testmodus-leiste';
const EVENT = 'registry:testmodus-leiste';

/** Wahl für diese Seite, wenn der Browser das Speichern verbietet */
let unsaved: boolean | null = null;

export function readTestBarHidden(): boolean {
    if (unsaved !== null) {
        return unsaved;
    }
    try {
        return window.localStorage.getItem(KEY) === 'zu';
    } catch {
        return false;
    }
}

export function writeTestBarHidden(hidden: boolean): void {
    unsaved = null;
    try {
        if (hidden) {
            window.localStorage.setItem(KEY, 'zu');
        } else {
            window.localStorage.removeItem(KEY);
        }
    } catch {
        unsaved = hidden;
    }
    window.dispatchEvent(new Event(EVENT));
    if (!hidden) {
        // Mitten auf der Seite eingeblendet: sonst bliebe das Banner oberhalb des Fensters
        window.requestAnimationFrame(() => window.scrollTo({ top: 0 }));
    }
}

function subscribe(listener: () => void): () => void {
    window.addEventListener('storage', listener);
    window.addEventListener(EVENT, listener);

    return () => {
        window.removeEventListener('storage', listener);
        window.removeEventListener(EVENT, listener);
    };
}

export function useTestBarHidden(): [boolean, (hidden: boolean) => void] {
    return [
        useSyncExternalStore(subscribe, readTestBarHidden),
        writeTestBarHidden,
    ];
}
