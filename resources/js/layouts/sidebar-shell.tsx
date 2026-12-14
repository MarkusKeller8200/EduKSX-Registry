import { router, usePage } from '@inertiajs/react';
// EDX-UI:menue
import {
    Alert,
    BrandWordmark,
    Breadcrumbs,
    cn,
    EduksxIcon,
    SidebarLayout,
    SideNav,
    SideNavHeader,
    SideNavUser,
    SideNavVersion,
    useSidebar,
    useViewAlign,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import type { AlertProps, NavGroup } from '@eduksx/ui';
import { useEffect, useMemo, useState } from 'react';
import type { MouseEvent, ReactNode } from 'react';
import HeaderTools, { pagesFromNav } from '@/components/header-tools';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import { pageWidthClass } from '@/hooks/use-view-width';
import { stageLabel } from '@/lib/app-stage';
import { FOCUS_RING } from '@/lib/focus';
import { matchNav } from '@/lib/registry-nav';
import type { SharedProps } from '@/types/shared';

/**
 * Rahmen der angemeldeten Bereiche mit Seitenleiste (#165, EDX-UI:menue, KONZEPT-BAUSTEINE §2.17/§2.17a): Bausteine
 * nur aus `@eduksx/ui`. Kopf mit Wortmarke und Name der Schule (aus den Einstellungen), Menüs je nach Recht, Fuss mit
 * Version und Person (Hilfe, Abmelden). Über dem Inhalt die klebende Pfad-Leiste mit Breite und hell/dunkel.
 * Keine Sprachwahl: Registry gibt es nur auf Deutsch (`SideNavLanguage` entfällt).
 */
export default function SidebarShell({
    groups,
    homeHref,
    storageKey,
    flashVariant = 'success',
    children,
}: {
    groups: NavGroup[];
    homeHref: string;
    /** Schlüssel für offen/zu der Menüs (`eduksx:nav:<storageKey>`) */
    storageKey: string;
    flashVariant?: AlertProps['variant'];
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const { auth, flash, footer, shell } = page.props;
    // Stufe nach Core-Schema (GITHUB-ABLAUF «Stufe in der Anwendung»): nur «stabil» ohne Stempel und ohne Commit
    const stabil = footer.stage === 'stabil';
    const [view, setView] = useViewWidth();
    const [align] = useViewAlign();
    const path = page.url.split('?')[0];
    const match = matchNav(groups, path);
    const searchPages = useMemo(
        () => [
            ...pagesFromNav(groups),
            { label: 'Hilfe', href: '/hilfe' },
            ...(auth ? [{ label: 'Sitemap', href: '/sitemap' }] : []),
        ],
        [groups, auth],
    );

    return (
        <>
            {/* vor der Seitenleiste, damit Tastatur-Nutzende die Menüs überspringen können (WCAG 2.4.1) */}
            <a
                href="#inhalt"
                className={cn(
                    'sr-only bg-background text-sm focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-(--layer-dialog) focus:px-3 focus:py-2 focus:shadow-md',
                    FOCUS_RING,
                )}
            >
                Zum Inhalt springen
            </a>
            <SidebarLayout
                sheetTitle="Menü"
                header={
                    <InertiaLinks>
                        <SideNavHeader
                            brand={
                                <BrandWordmark
                                    brand="education"
                                    suffix="Registry"
                                />
                            }
                            mark={<EduksxIcon name="registry" size={28} />}
                            organization={shell?.organization || undefined}
                            homeHref={homeHref}
                        />
                    </InertiaLinks>
                }
                nav={
                    <InertiaLinks>
                        <SideNav
                            groups={groups}
                            current={match?.id}
                            variant="flaeche"
                            storageKey={storageKey}
                        />
                    </InertiaLinks>
                }
                footer={
                    <>
                        <SideNavVersion
                            version={footer.version}
                            build={
                                stabil
                                    ? undefined
                                    : (footer.build ??
                                      shell?.build ??
                                      undefined)
                            }
                            stage={stageLabel(footer.stage)}
                            href={
                                footer.versionHref ??
                                footer.sourceUrl ??
                                '/hilfe'
                            }
                        />
                        {auth ? (
                            <SideNavUser
                                name={auth.user.name}
                                detail={shell?.roleLabel}
                                items={[
                                    {
                                        id: 'hilfe',
                                        label: 'Hilfe',
                                        onSelect: () => router.visit('/hilfe'),
                                    },
                                    // Sitemap (#238, EduKSX-Architektur#177): zwischen Hilfe und Abmelden
                                    {
                                        id: 'sitemap',
                                        label: 'Sitemap',
                                        onSelect: () =>
                                            router.visit('/sitemap'),
                                    },
                                    {
                                        id: 'abmelden',
                                        label: 'Abmelden',
                                        separatorBefore: true,
                                        onSelect: () =>
                                            router.post('/abmelden'),
                                    },
                                ]}
                            />
                        ) : null}
                    </>
                }
                topbar={
                    <div className="flex min-h-9 items-center justify-between gap-2">
                        <InertiaLinks className="min-w-0">
                            <Trail
                                trail={match?.trail ?? []}
                                exact={match?.href === path}
                            />
                        </InertiaLinks>
                        <div className="flex shrink-0 items-center gap-2">
                            <HeaderTools
                                pages={searchPages}
                                view={view}
                                onViewChange={setView}
                                sideNav
                            />
                        </div>
                    </div>
                }
            >
                <div className="flex min-h-[calc(100dvh-3.25rem)] flex-col">
                    <TestModeBar sideNav />
                    <main
                        id="inhalt"
                        className={cn(
                            'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                            viewAlignClass(align, true),
                            pageWidthClass(view, page.component),
                        )}
                    >
                        {flash.status ? (
                            <Alert variant={flashVariant} announce>
                                {flash.status}
                            </Alert>
                        ) : null}
                        {children}
                    </main>
                    <RegistryFooter sideNav />
                </div>
            </SidebarLayout>
        </>
    );
}

/**
 * Pfad: Gruppe › Eintrag › Seite. Der erste Eintrag öffnet das Menü wieder (§2.17): auf dem Handy das Seitenpanel, am
 * Bildschirm klappt er die Symbolleiste auf bzw. setzt den Fokus auf die aktuelle Seite in der Seitenleiste.
 */
function Trail({
    trail,
    exact,
}: {
    trail: { label: string; href?: string }[];
    /** Die Adresse ist genau die des Eintrags: kein Seitentitel dahinter */
    exact: boolean;
}) {
    const sidebar = useSidebar();
    const title = usePageTitle();
    const items = [...trail];
    // Seitentitel anhängen, wenn die Seite unter dem Eintrag liegt (z. B. eine Klasse unter «Vorbereitung und Planung»)
    if (
        !exact &&
        title &&
        items.length > 0 &&
        items[items.length - 1].label !== title
    ) {
        items.push({ label: title });
    }
    if (items.length === 0) {
        return null;
    }

    const openMenu = (): void => {
        if (!sidebar) {
            return;
        }
        if (sidebar.sheet) {
            sidebar.setOpenSheet(true);
        } else if (sidebar.collapsed) {
            sidebar.setCollapsed(false);
        } else {
            // aktuelle Seite; ist ihre Gruppe zu, der erste Eintrag der Seitenleiste
            document
                .querySelector<HTMLElement>(
                    '[data-slot="sidebar-nav"] [aria-current="page"], [data-slot="sidebar-nav"] a, [data-slot="sidebar-nav"] button',
                )
                ?.focus();
        }
    };

    // Handy: nur erster und letzter Eintrag (§2.17). Der Baustein blendet die mittleren mit `hidden sm:inline-flex`
    // aus; in der Tailwind-Ausgabe der Registry gewinnt aber sein `inline-flex` (Meldung an EduKSX-UI, #165).
    const shown =
        sidebar?.mobile && items.length > 2
            ? [items[0], items[items.length - 1]]
            : items;

    return <Breadcrumbs items={shown} onMenu={openMenu} />;
}

/** Titel der Seite aus `<Head title>` (ohne «– EduKSX-Registry» und «[Test]»). */
function usePageTitle(): string {
    const read = (): string =>
        typeof document === 'undefined'
            ? ''
            : document.title
                  .replace(/^\[Test\] /, '')
                  .replace(/ – [^–]+$/, '')
                  .trim();
    const [title, setTitle] = useState(read);

    useEffect(() => {
        const update = (): void => setTitle(read());
        update();
        const observer = new MutationObserver(update);
        observer.observe(document.head, {
            childList: true,
            subtree: true,
            characterData: true,
        });

        return () => observer.disconnect();
    }, []);

    return title === (import.meta.env.VITE_APP_NAME || 'EduKSX-Registry')
        ? ''
        : title;
}

/**
 * Links der Bausteine (`<a href>`) als Inertia-Besuch öffnen, damit der Wechsel ohne vollen Seitenaufruf geht (Zustand der Leiste liegt im Browser). Neue
 * Tabs, Tastenkürzel, fremde Adressen und Downloads bleiben beim Browser.
 */
function InertiaLinks({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    const onClick = (event: MouseEvent<HTMLDivElement>): void => {
        if (
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }
        const anchor = (event.target as Element).closest('a[href]');
        if (
            !(anchor instanceof HTMLAnchorElement) ||
            anchor.target ||
            anchor.hasAttribute('download') ||
            anchor.origin !== window.location.origin
        ) {
            return;
        }
        event.preventDefault();
        router.visit(anchor.pathname + anchor.search + anchor.hash);
    };

    return (
        // Klicks bubbeln von den Links der Bausteine hierher; bedienbar bleiben die Links selbst (Tastatur: Enter).
        <div className={className} onClick={onClick}>
            {children}
        </div>
    );
}
