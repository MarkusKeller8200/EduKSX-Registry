import { Head, Link, usePage } from '@inertiajs/react';
import { Badge, cn, SearchField, ToggleGroup } from '@eduksx/ui';
import { useId, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { PageBand } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import PrimaryLayout from '@/layouts/primary-layout';
import { FOCUS_RING } from '@/lib/focus';
import { primaryNav, sekNav } from '@/lib/registry-nav';
import {
    buildSitemap,
    countSitemap,
    extraSections,
    SITEMAP_REACH_LABELS,
} from '@/lib/sitemap';
import type { SitemapNode, SitemapSection } from '@/lib/sitemap';
import type { SharedProps } from '@/types/shared';

type Filter = 'alle' | 'ohne';

/** Primarschulverwaltung ohne Rechte der Verwaltung Sek: eigene Seitenleiste */
const isPrimary = (can: Record<string, boolean> | undefined): boolean =>
    can?.['primary_deliveries.write'] === true &&
    can?.['transition_rounds.read'] !== true &&
    can?.['administration.access'] !== true;

/**
 * Sitemap (#238, EduKSX-Architektur#177, Vorbild für EDX-UI:sitemap EduKSX-UI#206): alle Seiten der Registry als Baum
 * nach dem Menü, nur mit den Seiten, die die Person mit ihren Rechten öffnen darf. Seiten ohne eigenen Menüpunkt tragen
 * ein Kennzeichen mit dem Weg dorthin. Keine Personendaten, keine Zahlen aus dem Betrieb.
 */
export default function Sitemap() {
    const { auth, features, secondaryHouses, parentWishes } =
        usePage<SharedProps>().props;
    const can = auth?.can;
    const primary = isPrimary(can);
    const sections = useMemo(
        () => [
            ...buildSitemap(
                primary
                    ? primaryNav()
                    : sekNav(can, features, secondaryHouses, parentWishes),
            ),
            ...extraSections(can, auth?.ident),
        ],
        [can, primary, features, secondaryHouses, parentWishes, auth?.ident],
    );
    const counts = countSitemap(sections);
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState<Filter>('alle');
    const { sections: shown, hits } = useMemo(
        () => filterSections(sections, query, filter === 'ohne'),
        [sections, query, filter],
    );
    const Layout = primary ? PrimaryLayout : AdminLayout;

    return (
        <Layout>
            <Head title="Sitemap" />
            <PageBand
                title="Sitemap"
                badges={
                    <>
                        <Badge variant="secondary">{counts.total} Seiten</Badge>
                        <Badge variant="outline">
                            {counts.withoutMenu} ohne eigenen Menüpunkt
                        </Badge>
                    </>
                }
            >
                Alle Seiten, die Sie mit Ihren Rechten öffnen können, geordnet
                nach dem Menü. Seiten ohne eigenen Menüpunkt sind markiert, mit
                dem Weg dorthin. Seiten mit Platzhaltern wie{' '}
                <code translate="no">{'{student}'}</code> in der Adresse lassen
                sich nicht direkt öffnen: Der Link führt auf die letzte Seite
                davor.
            </PageBand>

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                <SearchField
                    value={query}
                    onValueChange={setQuery}
                    placeholder="Seite oder Adresse suchen"
                    aria-label="Seite oder Adresse suchen"
                    groupClassName="sm:max-w-sm"
                />
                <ToggleGroup<Filter>
                    label="Welche Seiten"
                    value={filter}
                    onChange={setFilter}
                    options={[
                        { value: 'alle', label: 'Alle Seiten' },
                        { value: 'ohne', label: 'Nur ohne Menüpunkt' },
                    ]}
                />
                <p
                    className="text-sm text-muted-foreground sm:ml-auto"
                    aria-live="polite"
                >
                    {hits === 1 ? '1 Seite' : `${hits} Seiten`}
                </p>
            </div>

            <nav
                aria-label="Bereiche"
                className="flex flex-wrap gap-x-4 gap-y-1 text-sm"
            >
                {shown.map((section) => (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        className={cn(
                            'underline underline-offset-4',
                            FOCUS_RING,
                        )}
                    >
                        {section.label}
                    </a>
                ))}
            </nav>

            {shown.length === 0 ? (
                <p className="text-muted-foreground">Keine Treffer.</p>
            ) : (
                <div className="flex flex-col gap-8" data-slot="sitemap">
                    {shown.map((section) => (
                        <section
                            key={section.id}
                            id={section.id}
                            aria-labelledby={`${section.id}-titel`}
                            className="scroll-mt-20"
                        >
                            <div
                                className="mb-3 border-l-4 pl-3"
                                style={{
                                    borderColor:
                                        section.color ?? 'var(--border)',
                                }}
                            >
                                <h2
                                    id={`${section.id}-titel`}
                                    className="text-lg font-semibold"
                                >
                                    {section.label}
                                </h2>
                                {section.description ? (
                                    <p className="text-sm text-muted-foreground">
                                        {section.description}
                                    </p>
                                ) : null}
                            </div>
                            <Tree nodes={section.nodes} />
                        </section>
                    ))}
                </div>
            )}
        </Layout>
    );
}

function Tree({
    nodes,
    nested = false,
}: {
    nodes: SitemapNode[];
    nested?: boolean;
}) {
    return (
        <ul
            className={cn(
                'flex flex-col',
                nested
                    ? 'ml-3 border-l border-border pl-3 sm:ml-5 sm:pl-4'
                    : 'rounded-lg border border-border bg-card',
            )}
        >
            {nodes.map((node) => (
                <li
                    key={`${node.id}:${node.label}`}
                    data-slot="sitemap-node"
                    className={cn(
                        !nested && 'not-first:border-t not-first:border-border',
                    )}
                >
                    <Entry node={node} />
                    {node.children.length > 0 ? (
                        <Tree nodes={node.children} nested />
                    ) : null}
                </li>
            ))}
        </ul>
    );
}

function Entry({ node }: { node: SitemapNode }) {
    const hintId = useId();
    const viaId = useId();
    const off = node.reach !== 'menu';
    let name: ReactNode = node.label;
    const target = node.href ?? node.entry?.href;
    if (target) {
        name = (
            <Link
                href={target}
                // Weg und Ziel stehen als Text daneben und gehören zum Link (WCAG 2.4.4)
                aria-describedby={
                    node.entry
                        ? [node.via && viaId, hintId].filter(Boolean).join(' ')
                        : undefined
                }
                className={cn(
                    'font-medium underline underline-offset-4',
                    FOCUS_RING,
                )}
            >
                {node.label}
            </Link>
        );
    } else if (!off) {
        name = <span className="font-medium">{node.label}</span>;
    }

    return (
        <div
            className={cn(
                'flex flex-col gap-1 px-3 py-2 sm:flex-row sm:items-baseline sm:gap-3',
                // nicht nur über Farbe erkennbar: Kennzeichen mit Text daneben (WCAG 1.4.1)
                off && 'border-l-4 border-l-destructive bg-destructive/5',
            )}
        >
            <div className="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-1">
                {name}
                {off ? (
                    <Badge variant="destructive">
                        {SITEMAP_REACH_LABELS[node.reach]}
                    </Badge>
                ) : null}
                {node.planned ? <Badge variant="outline">geplant</Badge> : null}
                {node.via ? (
                    <span id={viaId} className="text-sm text-muted-foreground">
                        {node.via}
                    </span>
                ) : null}
                {node.entry ? (
                    <span id={hintId} className="text-sm text-muted-foreground">
                        (öffnet «{node.entry.label}»)
                    </span>
                ) : null}
            </div>
            {node.path ? (
                <code
                    translate="no"
                    className="text-xs break-all text-muted-foreground sm:ml-auto sm:shrink-0 sm:text-right sm:break-normal sm:whitespace-nowrap"
                >
                    {node.path}
                </code>
            ) : null}
        </div>
    );
}

/**
 * Suche in Name, Adresse und Weg; ein Treffer behält seine übergeordneten Menüpunkte. `hits` zählt nur die Treffer.
 */
function filterSections(
    sections: SitemapSection[],
    query: string,
    onlyWithoutMenu: boolean,
): { sections: SitemapSection[]; hits: number } {
    const needle = query.trim().toLowerCase();
    if (needle === '' && !onlyWithoutMenu) {
        return { sections, hits: countSitemap(sections).total };
    }
    let hits = 0;
    const matches = (node: SitemapNode): boolean =>
        (!onlyWithoutMenu || node.reach !== 'menu') &&
        (needle === '' ||
            `${node.label} ${node.path ?? ''} ${node.via ?? ''}`
                .toLowerCase()
                .includes(needle));
    const prune = (nodes: SitemapNode[]): SitemapNode[] =>
        nodes.flatMap((node) => {
            const children = prune(node.children);
            const hit = matches(node);
            if (hit) {
                hits += 1;
            }
            if (hit || children.length > 0) {
                return [{ ...node, children }];
            }

            return [];
        });

    const shown = sections
        .map((section) => ({ ...section, nodes: prune(section.nodes) }))
        .filter((section) => section.nodes.length > 0);

    return { sections: shown, hits };
}
