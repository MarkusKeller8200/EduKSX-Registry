import type { NavGroup } from '@eduksx/ui';
import { describe, expect, it } from 'vite-plus/test';
import { primaryNav, sekNav } from '@/lib/registry-nav';
import { buildSitemap } from '@/lib/sitemap';
import type { SitemapNode, SitemapSection } from '@/lib/sitemap';

const flat = (nodes: SitemapNode[]): SitemapNode[] =>
    nodes.flatMap((node) => [node, ...flat(node.children)]);
const all = (sections: SitemapSection[]): SitemapNode[] =>
    sections.flatMap((section) => flat(section.nodes));

/** Alle Rechte bzw. alle ausser den genannten */
const can = (...without: string[]): Record<string, boolean> =>
    new Proxy({} as Record<string, boolean>, {
        get: (_, right) => !without.includes(String(right)),
    });
const sek = (rights = can()): SitemapNode[] =>
    all(
        buildSitemap(
            sekNav(rights, { class_assignment: true } as Parameters<
                typeof sekNav
            >[1]),
        ),
    );
const page = (nodes: SitemapNode[], path: string) =>
    nodes.find((node) => node.path === path && node.reach !== 'menu');

describe('Sitemap: Einstieg für Seiten ohne feste Adresse', () => {
    it('verlinkt die letzte Seite mit fester Adresse', () => {
        const nodes = sek();
        const schools = { href: '/verwaltung/schulen', label: 'Schulgemeinde' };

        expect(
            page(nodes, '/verwaltung/schulen/{municipality}')?.entry,
        ).toEqual(schools);
        expect(
            page(nodes, '/verwaltung/schulen/{municipality}/importprofil')
                ?.entry,
        ).toEqual(schools);
    });

    it('nimmt den Einstieg aus dem Weg, wenn er unter einem anderen Menüpunkt steht', () => {
        const path = '/verwaltung/sek-klassen/{class}/liste';

        expect(page(sek(), path)?.entry?.href).toBe(
            '/verwaltung/einschulung/einteilung-stand',
        );
    });

    it('lässt keine Seite unter dem Menü ohne Link und verlinkt nie Platzhalter', () => {
        for (const nodes of [sek(), all(buildSitemap(primaryNav()))]) {
            const open = nodes.filter((node) => !node.planned);

            expect(open.filter((node) => !node.href && !node.entry)).toEqual(
                [],
            );
            expect(
                open.filter((node) =>
                    (node.href ?? node.entry?.href ?? '').includes('{'),
                ),
            ).toEqual([]);
        }
    });

    it('verlinkt direkte Adressen weiter direkt', () => {
        const node = page(sek(), '/verwaltung/unterschriebene-entscheide');

        expect(node?.href).toBe('/verwaltung/unterschriebene-entscheide');
        expect(node?.entry).toBeUndefined();
    });

    it('zeigt ohne Recht auf den Einstieg auch die Seite nicht', () => {
        expect(
            page(
                sek(can('organizations.write')),
                '/verwaltung/schulen/{municipality}',
            ),
        ).toBeUndefined();
    });

    it('verlinkt nicht auf geplante Menüpunkte', () => {
        const groups = [
            {
                id: 'g',
                label: 'G',
                items: [{ id: 'x', label: 'X', href: '/x', planned: true }],
            },
        ] as unknown as NavGroup[];
        const [node] = all(
            buildSitemap(groups, {
                x: [{ path: '/x/{id}', label: 'Y', reach: 'link' }],
            }),
        ).filter((n) => n.path === '/x/{id}');

        expect(node.entry).toBeUndefined();
    });
});
