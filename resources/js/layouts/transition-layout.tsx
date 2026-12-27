import { Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    Button,
    cn,
    useViewAlign,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import HeaderTools, {
    DeveloperPreview,
    type SearchPage,
} from '@/components/header-tools';
import PageTrail from '@/components/page-trail';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import { usePageTitle } from '@/hooks/use-page-title';
import { pageWidthClass } from '@/hooks/use-view-width';
import { FOCUS_RING } from '@/lib/focus';
import { transitionTrail } from '@/lib/page-trail';
import type { SharedProps } from '@/types/shared';

/**
 * Schlankes Layout für die Primar-Klassenlehrperson (UI-Plan §2): ohne Modulwechsel und Personenmenü, nur «Abmelden»
 * nach der Anmeldung; tabletgerecht. Ansicht und Farbschema wie überall umschaltbar, auch vor der Code-Eingabe
 * (EduKSX-UI DS15 Regel 6: Externe haben dieselben Umschalter, #54); die Wahl liegt nur im Browser und enthält keine
 * Personendaten. Alle Seiten des Zugangs sind Formulare, bleiben also bei «Breit» und «Voll» darstellungsoptimiert.
 */
export default function TransitionLayout({
    children,
    signedIn = false,
}: {
    children: ReactNode;
    signedIn?: boolean;
}) {
    const page = usePage<SharedProps>();
    const { flash } = page.props;
    const [view, setView] = useViewWidth();
    const [align] = useViewAlign();
    const title = usePageTitle();
    const path = page.url.split('?')[0];
    const parents = page.props.parentAccess === true;
    const showNav = signedIn && page.component !== 'uebertritt/code';

    return (
        <div className="flex min-h-screen flex-col">
            <AppHeader
                product="Übertritt"
                currentModule="registry"
                homeUrl="/uebertritt"
                brandActions={<DeveloperPreview />}
            >
                <HeaderTools
                    pages={transitionPages(
                        signedIn,
                        page.props.parentAccess === true,
                    )}
                    view={view}
                    onViewChange={setView}
                />
                {signedIn ? (
                    <Button
                        variant="outline"
                        size="default"
                        onClick={() => router.post('/uebertritt/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            {showNav ? (
                <TransitionNav
                    widthClass={pageWidthClass(view, page.component)}
                    path={path}
                    parents={parents}
                />
            ) : null}
            <TestModeBar />
            <main
                id="inhalt"
                className={cn(
                    'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                    viewAlignClass(align, false),
                    pageWidthClass(view, page.component),
                )}
            >
                {/* Pfad (#302): nur nach der Anmeldung, die Code-Eingabe ist ein Anmeldeschritt */}
                {showNav ? (
                    <PageTrail
                        items={transitionTrail(path, title, navItems(parents))}
                    />
                ) : null}
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <RegistryFooter />
        </div>
    );
}

/**
 * Hauptmenü der Klassenlehrperson in der Reihenfolge der Arbeit (#287, Wunsch Markus 14.12.2026): jede Eingabeseite des
 * Zugangs über einen Menüpunkt. Das Gespräch je Kind öffnet sich aus «Übersicht» bzw. «Gespräche planen» (Schritte im
 * Formular des Kindes). Terminfenster und Elterninfo nur mit eingeschaltetem Elternzugang (`parentAccess`).
 */
const TRANSITION_NAV = [
    {
        href: '/uebertritt/klasse',
        label: 'Übersicht',
        also: '/uebertritt/kinder',
    },
    // Überblick (#564)
    { href: '/uebertritt/statistik', label: 'Statistik', also: null },
    { href: '/uebertritt/ablauf', label: 'Ablauf', also: null },
    { href: '/uebertritt/terminplan', label: 'Terminplan', also: null },
    { href: '/uebertritt/zuteilung', label: 'Zuteilung', also: null },
    {
        href: '/uebertritt/terminfenster',
        label: 'Terminfenster',
        also: null,
        parents: true,
    },
    {
        href: '/uebertritt/eltern',
        label: 'Elterninfo',
        also: null,
        parents: true,
    },
    { href: '/uebertritt/gespraeche', label: 'Gespräche planen', also: null },
    { href: '/uebertritt/leitfaden', label: 'Leitfaden', also: null },
];

/** Menüpunkte des Zugangs; Terminfenster und Elterninfo nur mit Elternzugang. */
function navItems(parents: boolean) {
    return TRANSITION_NAV.filter((item) => parents || !('parents' in item));
}

/** Seiten für die Suche: Menü des Zugangs (nur nach der Anmeldung) und die Hilfe. */
function transitionPages(signedIn: boolean, parents: boolean): SearchPage[] {
    return [
        ...(signedIn
            ? TRANSITION_NAV.filter(
                  (item) => parents || !('parents' in item),
              ).map(({ href, label }) => ({ href, label }))
            : []),
        { label: 'Hilfe', href: '/hilfe' },
    ];
}

function TransitionNav({
    path,
    parents,
    widthClass,
}: {
    path: string;
    parents: boolean;
    widthClass: string;
}) {
    // Menüleiste oben, keine Seitenleiste: «Automatisch» bleibt zentriert, «Links» gilt auch für die Leiste
    const [align] = useViewAlign();

    return (
        <nav aria-label="Menü" className="border-b border-border bg-background">
            <ul
                className={cn(
                    'flex gap-1 overflow-x-auto px-4 sm:px-6',
                    viewAlignClass(align, false),
                    widthClass,
                )}
            >
                {TRANSITION_NAV.filter(
                    (item) => parents || !('parents' in item),
                ).map((item) => {
                    const current =
                        path === item.href ||
                        (item.also !== null &&
                            path.startsWith(`${item.also}/`));

                    return (
                        <li key={item.href}>
                            <Link
                                href={item.href}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'inline-flex min-h-11 items-center border-b-2 px-3 text-sm font-medium whitespace-nowrap',
                                    current
                                        ? 'border-primary-mark text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                    FOCUS_RING,
                                )}
                            >
                                {item.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
