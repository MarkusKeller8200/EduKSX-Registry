import { router, usePage } from '@inertiajs/react';
// EDX-UI:menue
import {
    Alert,
    BrandWordmark,
    Breadcrumbs,
    cn,
    SidebarLayout,
    SideNav,
    SideNavHeader,
    SideNavUser,
    SideNavVersion,
    useSidebar,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import type { AlertProps, NavGroup } from '@eduksx/ui';
import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { usePageAlign } from '@/hooks/use-page-align';
import HeaderTools, {
    DeveloperPreview,
    pagesFromNav,
} from '@/components/header-tools';
import { RealDataNotice } from '@/components/real-data-notice';
import InertiaLinks from '@/components/inertia-links';
import { TextLink } from '@/components/text-link';
import { withNavCounts } from '@/lib/nav-counts';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import { usePageTitle } from '@/hooks/use-page-title';
import { useTestBarHidden } from '@/hooks/use-test-bar';
import { pageWidthClass } from '@/hooks/use-view-width';
import { stageLabel } from '@/lib/app-stage';
import { FOCUS_RING } from '@/lib/focus';
import { matchNav, navPath } from '@/lib/registry-nav';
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
    guest,
    open,
    children,
}: {
    groups: NavGroup[];
    homeHref: string;
    /** Schlüssel für offen/zu der Menüs (`eduksx:nav:<storageKey>`) */
    storageKey: string;
    flashVariant?: AlertProps['variant'];
    /**
     * Zugang ohne Konto (#673): Person und Name im Kopf kommen von hier. Das Konto, das im Testmodus dahinter angemeldet
     * ist, bleibt aussen vor.
     */
    guest?: {
        name: string;
        detail: string;
        organization: string;
        logoutHref: string;
        /** weitere Einträge im Menü der Person, zwischen Hilfe und Abmelden */
        items?: { id: string; label: string; onSelect: () => void }[];
    };
    /**
     * Geöffneter Datensatz mit eigenen Einträgen in der Seitenleiste (#919). Nur für die Anzeige: Die Suche nach Seiten kennt weiter
     * bloss `groups`, damit kein Name einer Person darin steht.
     */
    open?: {
        groups: NavGroup[];
        current: string;
        trail: { label: string; href?: string }[];
        onNavigate: (id: string) => void;
    };
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const { flash, footer, navCounts, testMode } = page.props;
    const { auth, shell, mailNotice, mailSignIn, withoutHouse } = guest
        ? {
              auth: null,
              shell: null,
              mailNotice: null,
              mailSignIn: null,
              withoutHouse: false,
          }
        : page.props;
    // Stufe nach Core-Schema (GITHUB-ABLAUF «Stufe in der Anwendung»): nur «stabil» ohne Stempel und ohne Commit
    const stabil = footer.stage === 'stabil';
    const [view, setView] = useViewWidth();
    const [align] = usePageAlign();
    const [testBarHidden, setTestBarHidden] = useTestBarHidden();
    // Testmodus eingeklappt (#802): Weg zurück auch ohne Maus am oberen Rand
    const testBarItem =
        testMode && !testMode.demo && testBarHidden
            ? [
                  {
                      id: 'testmodus',
                      label: 'Testmodus einblenden',
                      onSelect: () => setTestBarHidden(false),
                  },
              ]
            : [];
    const path = page.url.split('?')[0];
    const match = matchNav(groups, navPath(page));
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
            <TestModeBar sideNav />
            <SidebarLayout
                height="calc(100dvh - var(--registry-bar-visible, 0px))"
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
                            module="registry"
                            organization={
                                guest?.organization ||
                                shell?.organization ||
                                undefined
                            }
                            homeHref={homeHref}
                        />
                    </InertiaLinks>
                }
                nav={
                    <InertiaLinks>
                        <SideNav
                            groups={withNavCounts(
                                open?.groups ?? groups,
                                navCounts,
                            )}
                            current={open?.current ?? match?.id}
                            onNavigate={(link) => open?.onNavigate(link.id)}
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
                        {guest ? (
                            <SideNavUser
                                name={guest.name}
                                detail={guest.detail}
                                items={[
                                    {
                                        id: 'hilfe',
                                        label: 'Hilfe',
                                        onSelect: () => router.visit('/hilfe'),
                                    },
                                    ...(guest.items ?? []),
                                    ...testBarItem,
                                    {
                                        id: 'abmelden',
                                        label: 'Abmelden',
                                        separatorBefore: true,
                                        onSelect: () =>
                                            router.post(guest.logoutHref),
                                    },
                                ]}
                            />
                        ) : null}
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
                                        id: 'rechte',
                                        label: 'Rollen und Rechte',
                                        onSelect: () =>
                                            router.visit('/konto/rechte'),
                                    },
                                    ...(auth.ident
                                        ? [
                                              {
                                                  id: 'ident',
                                                  label: 'EduKSX-Ident',
                                                  onSelect: () =>
                                                      router.visit(
                                                          '/konto/ident',
                                                      ),
                                              },
                                          ]
                                        : []),
                                    ...testBarItem,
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
                                trail={open?.trail ?? match?.trail ?? []}
                                exact={
                                    open !== undefined || match?.href === path
                                }
                            />
                        </InertiaLinks>
                        <div className="flex shrink-0 items-center gap-2">
                            {/* Hülle: der Baustein setzt selbst `inline-flex`, `hidden` an ihm wirkt nicht */}
                            <div className="hidden desk:flex">
                                <DeveloperPreview />
                            </div>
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
                <div className="flex min-h-[calc(100dvh-3.25rem-var(--registry-bar-height,0px))] flex-col">
                    <main
                        id="inhalt"
                        className={cn(
                            'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                            viewAlignClass(align, true),
                            pageWidthClass(view, page.component),
                        )}
                    >
                        {mailNotice ? (
                            <Alert variant="warning">{mailNotice}</Alert>
                        ) : null}
                        {mailSignIn ? (
                            <Alert
                                variant="warning"
                                title="E-Mails gehen nicht hinaus"
                            >
                                {mailSignIn.text}{' '}
                                <TextLink href={mailSignIn.url}>
                                    Zu den Verbindungen
                                </TextLink>
                            </Alert>
                        ) : null}
                        <RealDataNotice guest={guest !== undefined} />
                        {withoutHouse ? (
                            <Alert variant="warning">
                                Ihnen ist noch kein Schulhaus zugeordnet. Sie
                                sehen darum nur Kinder ohne Schulhaus. Die
                                Administration ordnet das Schulhaus unter
                                «Schulhäuser und Sek-Klassen» zu.
                            </Alert>
                        ) : null}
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
