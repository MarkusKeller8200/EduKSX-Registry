import { Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    Button,
    cn,
    Dialog,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { usePageAlign } from '@/hooks/use-page-align';
import HeaderTools, { DeveloperPreview } from '@/components/header-tools';
import FocusMessage from '@/components/focus-message';
import PageTrail from '@/components/page-trail';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import { usePageTitle } from '@/hooks/use-page-title';
import { pageWidthClass } from '@/hooks/use-view-width';
import { FOCUS_RING } from '@/lib/focus';
import { parentTrail } from '@/lib/page-trail';
import type { SharedProps } from '@/types/shared';

/** Restzeit der Sitzung aus der Seite (App\Transition\Parents\Access\ParentSession::remaining). */
export type ParentSessionTime = {
    idle_seconds: number;
    absolute_seconds: number;
};

/** Menü des Elternzugangs (#225–#228): Übersicht, Angaben, Termin, Rückmeldung */
const PARENT_NAV = [
    { href: '/eltern/uebersicht', label: 'Übersicht' },
    { href: '/eltern/angaben', label: 'Angaben' },
    { href: '/eltern/termin', label: 'Termin' },
    { href: '/eltern/rueckmeldung', label: 'Rückmeldung' },
];

/** nur mit dem Systemschalter «Einteilungsgesuche im Elternzugang» (#746) */
const WISHES_NAV = { href: '/eltern/gesuch', label: 'Einteilungsgesuch' };

/** Warnung so viele Sekunden vor dem Ablauf (WCAG 2.2.1) */
const WARN_SECONDS = 120;

/**
 * Layout des Elternzugangs (#224, Muster transition-layout): schlank und mobil zuerst, ohne Namen von Schule oder Ort;
 * nach der Anmeldung «Abmelden» auf jeder Seite und das Menü Übersicht · Angaben · Termin · Rückmeldung (#225–#228). Kopfzeile mit Suche, Ansicht, Farbschema, Kontrast und Erscheinungsbild wie überall (EduKSX-UI DS15/DS16: Externe haben dieselben Umschalter; Wahl nur im Browser); Breite wie Info-Seiten: «Darstellungsoptimiert» und «Breit»; die Code-Eingabe bleibt schmal (#303). Mit
 * `session` warnt das Layout 2 Minuten vor dem Ablauf der Sitzung und bietet «Angemeldet bleiben» an (WCAG 2.2.1);
 * die absolute Höchstdauer von 1 Stunde lässt sich nicht verlängern.
 */
export default function ParentLayout({
    children,
    signedIn = false,
    session,
    only,
}: {
    children: ReactNode;
    signedIn?: boolean;
    session?: ParentSessionTime;
    /** einzige erreichbare Seite (Klassenzuteilung, #739): kein Menü, die Startseite ist sie selbst */
    only?: string;
}) {
    const page = usePage<SharedProps>();
    const { flash, parentWishes, parentLimited } = page.props;
    const nav =
        only !== undefined
            ? []
            : parentLimited
              ? PARENT_NAV.filter(({ href }) => href !== '/eltern/rueckmeldung')
              : parentWishes
                ? [...PARENT_NAV, WISHES_NAV]
                : PARENT_NAV;
    const url = page.url.split('?')[0];
    const [view, setView] = useViewWidth();
    const widthClass = pageWidthClass(view, page.component);
    const [align] = usePageAlign();
    const title = usePageTitle();

    return (
        <div className="flex min-h-screen flex-col">
            {/* nur im Testmodus und in der Demo (#804), sonst leer */}
            <TestModeBar />
            <AppHeader
                product="Übertritt"
                currentModule="registry"
                brandActions={<DeveloperPreview />}
                homeUrl={signedIn ? (only ?? '/eltern/uebersicht') : '/eltern'}
            >
                <HeaderTools
                    pages={[
                        ...(signedIn ? nav : []),
                        { label: 'Hilfe', href: '/hilfe' },
                    ]}
                    view={view}
                    onViewChange={setView}
                />
                {signedIn ? (
                    <Button
                        variant="outline"
                        size="default"
                        onClick={() => router.post('/eltern/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            {signedIn && nav.length > 0 ? (
                <nav
                    aria-label="Elternzugang"
                    className="border-b border-border bg-background"
                >
                    <ul
                        className={cn(
                            'flex w-full flex-wrap gap-1 px-4 py-2 sm:px-6',
                            viewAlignClass(align, false),
                            widthClass,
                        )}
                    >
                        {nav.map((item) => {
                            const current = url === item.href;

                            return (
                                <li key={item.href}>
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex min-h-11 items-center rounded-md px-3 text-sm font-medium hover:bg-muted',
                                            current
                                                ? 'bg-muted text-foreground underline underline-offset-4'
                                                : 'text-muted-foreground',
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
            ) : null}
            <main
                id="inhalt"
                className={cn(
                    'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                    viewAlignClass(align, false),
                    widthClass,
                )}
            >
                {/* Pfad (#302): nur nach der Anmeldung; Code und Adresse sind Anmeldeschritte */}
                {signedIn && nav.length > 0 ? (
                    <PageTrail items={parentTrail(url, title, nav)} />
                ) : null}
                <FocusMessage trigger={flash.status}>
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                </FocusMessage>
                {children}
            </main>
            {signedIn && session ? <SessionWarning session={session} /> : null}
            <RegistryFooter />
        </div>
    );
}

/**
 * Hinweis vor dem Ablauf der Sitzung (WCAG 2.2.1 «Zeiteinteilung anpassbar»): 2 Minuten vorher ein Dialog mit
 * «Angemeldet bleiben» (lädt die Restzeit neu und setzt den Leerlauf zurück) und «Abmelden». Schliessen oder Esc
 * wirken wie «Angemeldet bleiben» (ui-designer U2). Endet die Sitzung wegen der Höchstdauer, gibt es nur den Hinweis.
 * Nach dem Ablauf geht die Seite auf «Abgemeldet».
 */
function SessionWarning({ session }: { session: ParentSessionTime }) {
    const [warn, setWarn] = useState(false);
    const absoluteLimit = session.absolute_seconds <= session.idle_seconds;
    const seconds = Math.min(session.idle_seconds, session.absolute_seconds);
    const stay = () => {
        setWarn(false);
        if (!absoluteLimit) {
            router.reload({ only: ['session'] });
        }
    };

    useEffect(() => {
        setWarn(false);
        const warnTimer = window.setTimeout(
            () => setWarn(true),
            Math.max(0, seconds - WARN_SECONDS) * 1000,
        );
        const endTimer = window.setTimeout(
            () => router.post('/eltern/abmelden'),
            seconds * 1000,
        );

        return () => {
            window.clearTimeout(warnTimer);
            window.clearTimeout(endTimer);
        };
    }, [seconds, session]);

    return (
        <Dialog
            open={warn}
            onOpenChange={(open) => (open ? setWarn(true) : stay())}
            title="Ihre Sitzung endet bald"
            description={
                absoluteLimit
                    ? 'Aus Sicherheitsgründen endet die Sitzung nach einer Stunde, in etwa 2 Minuten. Danach melden Sie sich mit dem Link aus der E-Mail und dem Code neu an.'
                    : 'Ohne Aktivität endet die Sitzung in etwa 2 Minuten. Möchten Sie angemeldet bleiben?'
            }
            footer={
                <>
                    <Button
                        variant="outline"
                        onClick={() => router.post('/eltern/abmelden')}
                    >
                        Abmelden
                    </Button>
                    {absoluteLimit ? null : (
                        <Button onClick={stay}>Angemeldet bleiben</Button>
                    )}
                </>
            }
        />
    );
}
