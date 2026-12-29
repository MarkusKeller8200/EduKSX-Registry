import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types/shared';

/** «Ansicht der Eltern» in der Verwaltung (#913, U141): dieselben Seiten mit einer erfundenen Familie */
export const PARENT_PREVIEW = '/verwaltung/elternansicht';

/** Adresse einer Elternseite in der Vorschau; `/eltern` selbst (Anmeldung) führt dort zur Übersicht. */
export const previewPath = (path: string): string =>
    path === '/eltern'
        ? `${PARENT_PREVIEW}/uebersicht`
        : path.startsWith('/eltern/')
          ? PARENT_PREVIEW + path.slice('/eltern'.length)
          : path;

/**
 * Anfragen, die in der Vorschau nie abgehen: jede Aktion ausser im Testmodus und in der Demo (deren Leiste bleibt bedienbar) und jeder Aufruf
 * des Elternzugangs selbst. Im Testmodus kann im gleichen Browser eine Elternsitzung laufen; sie bliebe sonst nicht unberührt (Auflage 2301).
 */
export const blockedInPreview = (method: string, path: string): boolean =>
    /^\/eltern(\/|$)/.test(path) ||
    (method.toLowerCase() !== 'get' && !/^\/(testmodus|demo)(\/|$)/.test(path));

/** Vorschau ja oder nein, und die passende Adresse einer Elternseite */
export function useParentPreview(): {
    preview: boolean;
    path: (path: string) => string;
} {
    const preview = usePage<SharedProps>().props.parentPreview === true;

    return { preview, path: preview ? previewPath : (path) => path };
}
