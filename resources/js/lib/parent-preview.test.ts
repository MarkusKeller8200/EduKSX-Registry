import { describe, expect, it } from 'vite-plus/test';
import { blockedInPreview, previewPath } from '@/lib/parent-preview';
import { matchNav, sekNav } from '@/lib/registry-nav';

describe('Ansicht der Eltern', () => {
    it('führt Links der Elternseiten in die Vorschau, alle anderen nicht', () => {
        expect(previewPath('/eltern/termin')).toBe(
            '/verwaltung/elternansicht/termin',
        );
        expect(previewPath('/eltern')).toBe(
            '/verwaltung/elternansicht/uebersicht',
        );
        expect(previewPath('/datenschutz')).toBe('/datenschutz');
        expect(previewPath('/info/eltern')).toBe('/info/eltern');
    });

    it('lässt keine Aktion und keinen Aufruf des Elternzugangs durch', () => {
        for (const [method, path] of [
            ['post', '/eltern/angaben/korrektur'],
            ['delete', '/eltern/termin'],
            ['get', '/eltern/uebersicht'],
            ['get', '/eltern'],
            ['put', '/verwaltung/irgendwas'],
        ]) {
            expect(blockedInPreview(method, path), `${method} ${path}`).toBe(
                true,
            );
        }
        for (const [method, path] of [
            ['get', '/verwaltung/elternansicht/angaben'],
            ['get', '/verwaltung/einschulung/elternzugaenge'],
            ['post', '/testmodus/zurueck'],
            ['post', '/demo/rundgang'],
        ]) {
            expect(blockedInPreview(method, path), `${method} ${path}`).toBe(
                false,
            );
        }
    });

    it('erscheint nur mit dem Recht, das Gesuch nur mit dem Schalter', () => {
        const pages = (can: Record<string, boolean>, wishes?: boolean) =>
            sekNav(can, null, undefined, wishes)
                .flatMap((group) => group.items ?? [])
                .find((item) => item.id === 'elternansicht')
                ?.items?.map((item) => item.label);
        expect(pages({ 'transition_rounds.read': true })).toBeUndefined();
        expect(pages({ 'parent_access.write': true })).not.toContain(
            'Einteilungsgesuch',
        );
        expect(pages({ 'parent_access.write': true }, true)).toEqual([
            'Übersicht',
            'Angaben',
            'Termin',
            'Rückmeldung',
            'Einteilungsgesuch',
            'Datenschutz in Kürze',
        ]);
        expect(
            matchNav(
                sekNav({ 'parent_access.write': true }),
                '/verwaltung/elternansicht/termin',
            )?.id,
        ).toBe('elternansicht-termin');
    });
});
