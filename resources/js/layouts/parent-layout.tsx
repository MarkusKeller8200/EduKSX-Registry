import { Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    Button,
    cn,
    ColorSchemeToggle,
    ContrastToggle,
    Dialog,
    useColorScheme,
    useContrast,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import {
    CalendarDays,
    ClipboardPenLine,
    House,
    LogOut,
    MessageCircleMore,
    User,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { usePageAlign } from '@/hooks/use-page-align';
import HeaderTools, { DeveloperPreview } from '@/components/header-tools';
import FocusMessage from '@/components/focus-message';
import PageTrail from '@/components/page-trail';
import { ParentHero } from '@/components/parent-portal';
import RegistryFooter from '@/components/registry-footer';
import SchoolAppearanceButton from '@/components/school-appearance-button';
import TestModeBar from '@/components/test-mode-bar';
import { usePageTitle } from '@/hooks/use-page-title';
import { pageWidthClass } from '@/hooks/use-view-width';
import { FOCUS_RING } from '@/lib/focus';
import { parentTrail } from '@/lib/page-trail';
import type { SharedProps } from '@/types/shared';
import {
    GermanIsBinding,
    ParentLanguageSelect,
    useParentPageLanguage,
} from '@/components/parent-language-select';
import { msg, useParentText } from '@/lib/parent-language';

/** Restzeit der Sitzung aus der Seite (App\Transition\Parents\Access\ParentSession::remaining). */
export type ParentSessionTime = {
    idle_seconds: number;
    absolute_seconds: number;
};

type NavItem = {
    href: string;
    label: string;
    /** kurz für die Leiste auf dem Handy */
    short?: string;
    icon: LucideIcon;
};

/** Menü des Elternzugangs (#225–#228): Übersicht, Angaben, Termin, Rückmeldung */
const PARENT_NAV: NavItem[] = [
    { href: '/eltern/uebersicht', label: msg('Übersicht'), icon: House },
    { href: '/eltern/angaben', label: msg('Angaben'), icon: User },
    { href: '/eltern/termin', label: msg('Termin'), icon: CalendarDays },
    {
        href: '/eltern/rueckmeldung',
        label: msg('Rückmeldung'),
        icon: MessageCircleMore,
    },
];

/** nur mit dem Systemschalter «Einteilungsgesuche im Elternzugang» (#746) */
const WISHES_NAV: NavItem = {
    href: '/eltern/gesuch',
    label: msg('Einteilungsgesuch'),
    short: msg('Gesuch'),
    icon: ClipboardPenLine,
};

/** Warnung so viele Sekunden vor dem Ablauf (WCAG 2.2.1) */
const WARN_SECONDS = 120;

/**
 * Rahmen des Elternzugangs (#224, #838, U120): Seiten der Registry unter «EduKSX-Übertritt», mobil zuerst, ohne Namen von Schule oder
 * Ort. Das Menü Übersicht · Angaben · Termin · Rückmeldung steht bis 1280 Pixel Breite fest am unteren Rand, darüber in der
 * Kopfzeile; nach der Anmeldung «Abmelden» auf jeder Seite. Ansicht, Farbschema, Kontrast und Erscheinungsbild wie überall
 * (EduKSX-UI DS15/DS16: Externe haben dieselben Umschalter; Wahl nur im Browser), auf dem Handy im Menü. Breite wie
 * Info-Seiten: «Darstellungsoptimiert» und «Breit»; die Code-Eingabe bleibt schmal (#303).
 *
 * `hero` ist der Kopf mit dem Bild der Jahreszeit. Mit `session` warnt das Layout 2 Minuten vor dem Ablauf der Sitzung und
 * bietet «Angemeldet bleiben» an (WCAG 2.2.1); die absolute Höchstdauer von 1 Stunde lässt sich nicht verlängern.
 */
export default function ParentLayout({
    children,
    signedIn = false,
    session,
    only,
    hero,
}: {
    children: ReactNode;
    signedIn?: boolean;
    session?: ParentSessionTime;
    /** einzige erreichbare Seite (Klassenzuteilung, #739): kein Menü, die Startseite ist sie selbst */
    only?: string;
    hero?: { eyebrow?: string; title: string; subtitle?: string };
}) {
    const { t, ts, language } = useParentText();
    useParentPageLanguage();
    const page = usePage<SharedProps>();
    const { flash, parentWishes, parentLimited } = page.props;
    const nav =
        !signedIn || only !== undefined
            ? []
            : parentLimited
              ? PARENT_NAV.filter(({ href }) => href !== '/eltern/rueckmeldung')
              : parentWishes
                ? [...PARENT_NAV, WISHES_NAV]
                : PARENT_NAV;
    const url = page.url.split('?')[0];
    const [view, setView] = useViewWidth();
    const [align] = usePageAlign();
    const widthClass = cn(
        viewAlignClass(align, false),
        pageWidthClass(view, page.component),
    );
    const title = usePageTitle();
    // Zähler der Aktionen: Die gleiche Meldung zweimal nacheinander erhält wieder den Fokus
    const [actions, setActions] = useState(0);
    useEffect(
        () =>
            router.on('finish', ({ detail: { visit } }) => {
                if (visit.method !== 'get') {
                    setActions((n) => n + 1);
                }
            }),
        [],
    );
    const signOut = () => router.post('/eltern/abmelden');

    return (
        <div data-elternportal className="flex min-h-screen flex-col">
            {/* nur im Testmodus und in der Demo (#804), sonst leer */}
            <TestModeBar />
            <AppHeader
                product="Übertritt"
                currentModule="registry"
                brandActions={
                    <>
                        <DeveloperPreview />
                        {nav.length > 0 ? (
                            <PortalNav
                                items={nav}
                                url={url}
                                className="ml-2 hidden xl:block"
                            />
                        ) : null}
                    </>
                }
                homeUrl={signedIn ? (only ?? '/eltern/uebersicht') : '/eltern'}
                mobileMenuTitle={t('Menü')}
                mobileMenu={
                    <ul className="flex flex-col gap-1">
                        {MENU_LINKS.map((link) => (
                            <li key={link.href}>
                                <Link
                                    href={link.href}
                                    className={cn(
                                        'flex min-h-11 items-center px-2 font-medium hover:bg-muted',
                                        FOCUS_RING,
                                    )}
                                >
                                    {t(link.label)}
                                </Link>
                            </li>
                        ))}
                    </ul>
                }
                mobileMenuFooter={<MobileDisplayTools />}
                mobileActions={
                    signedIn ? (
                        <Button
                            variant="ghost"
                            className="min-h-11"
                            icon={<LogOut className="size-5" aria-hidden />}
                            onClick={signOut}
                        >
                            {/* auf sehr schmalen Geräten nur das Symbol, der Name bleibt vorlesbar */}
                            <span
                                className={cn(
                                    language === 'de'
                                        ? 'max-[22.5rem]:sr-only'
                                        : 'max-[24rem]:sr-only',
                                )}
                            >
                                {t('Abmelden')}
                            </span>
                        </Button>
                    ) : undefined
                }
            >
                {/* Darstellung und Suche bleiben deutsch */}
                <div lang="de-CH" className="contents">
                    <HeaderTools
                        pages={[...nav, { label: 'Hilfe', href: '/hilfe' }]}
                        view={view}
                        onViewChange={setView}
                    />
                </div>
                {signedIn ? (
                    <Button
                        variant="outline"
                        icon={<LogOut className="size-4" aria-hidden />}
                        onClick={signOut}
                    >
                        {t('Abmelden')}
                    </Button>
                ) : null}
            </AppHeader>
            <main id="inhalt" className="flex w-full flex-1 flex-col">
                <ParentLanguageSelect widthClassName={widthClass} />
                {hero ? (
                    <ParentHero {...hero} widthClassName={widthClass} />
                ) : null}
                {/* der Kopf geht über die ganze Breite: die Seitenbreite gilt für den Inhalt (misst auch der Endtest) */}
                <div
                    data-page-width
                    className={cn(
                        'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                        widthClass,
                    )}
                >
                    {/* Pfad (#302): nur nach der Anmeldung; auf der Übersicht und dem Handy zeigt das Menü, wo man ist */}
                    {nav.length > 0 && url !== nav[0].href ? (
                        <PageTrail
                            className="hidden xl:block"
                            items={parentTrail(
                                url,
                                title,
                                nav.map((item) => ({
                                    ...item,
                                    label: t(item.label),
                                })),
                                t('Elternzugang'),
                            )}
                        />
                    ) : null}
                    <FocusMessage trigger={flash.status} source={actions}>
                        <Alert variant="success" announce>
                            {ts(flash.status)}
                        </Alert>
                    </FocusMessage>
                    {children}
                    <GermanIsBinding />
                </div>
            </main>
            {signedIn && session ? <SessionWarning session={session} /> : null}
            {/* mit der Leiste am unteren Rand scrollt die Fusszeile mit */}
            <div lang="de-CH" className="contents">
                <RegistryFooter
                    className={nav.length > 0 ? 'max-xl:static' : undefined}
                />
            </div>
            {nav.length > 0 ? (
                <PortalNav
                    items={nav}
                    url={url}
                    bottom
                    className="sticky bottom-0 z-(--layer-header) xl:hidden print:hidden"
                />
            ) : null}
        </div>
    );
}

const MENU_LINKS = [
    { href: '/hilfe', label: msg('Hilfe') },
    { href: '/datenschutz', label: msg('Datenschutz') },
];

/** Farbschema, Kontrast und Erscheinungsbild im Menü auf dem Handy */
function MobileDisplayTools() {
    const [scheme, setScheme] = useColorScheme();
    const [contrast, setContrast] = useContrast();

    return (
        <div lang="de-CH" className="flex flex-wrap items-center gap-2">
            <ColorSchemeToggle value={scheme} onChange={setScheme} />
            <ContrastToggle value={contrast} onChange={setContrast} />
            <SchoolAppearanceButton />
        </div>
    );
}

/** Menü des Elternzugangs: am unteren Rand mit Symbol über dem Text, in der Kopfzeile nur Text. Der aktive Punkt ist fett und unterstrichen. */
function PortalNav({
    items,
    url,
    bottom = false,
    className,
}: {
    items: NavItem[];
    url: string;
    bottom?: boolean;
    className?: string;
}) {
    const { t } = useParentText();
    return (
        <nav
            data-bottom={bottom ? '' : undefined}
            aria-label={t('Elternzugang')}
            className={cn(
                bottom &&
                    'border-t border-border bg-background pb-[env(safe-area-inset-bottom)]',
                className,
            )}
        >
            <ul
                className={cn(
                    'flex',
                    bottom
                        ? 'mx-auto w-full max-w-2xl items-stretch'
                        : 'items-center gap-1',
                )}
            >
                {items.map(({ href, label, short, icon: Icon }) => {
                    const current = url === href;

                    return (
                        <li
                            key={href}
                            className={cn(bottom && 'min-w-0 flex-1')}
                        >
                            <Link
                                href={href}
                                aria-label={
                                    bottom && short ? t(label) : undefined
                                }
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'relative flex items-center justify-center hover:bg-muted',
                                    bottom
                                        ? 'min-h-16 flex-col gap-1 text-xs tracking-tight'
                                        : 'min-h-11 px-2.5 text-sm whitespace-nowrap 2xl:px-3 2xl:text-base',
                                    current
                                        ? 'font-bold text-foreground after:absolute after:inset-x-2 after:bottom-0.5 after:h-1 after:rounded-full after:bg-primary-mark'
                                        : 'font-medium text-muted-foreground',
                                    FOCUS_RING,
                                    'focus-visible:-outline-offset-2',
                                )}
                            >
                                {bottom ? (
                                    <Icon
                                        className={cn(
                                            'size-6 shrink-0',
                                            current && 'text-primary-mark',
                                        )}
                                        aria-hidden
                                    />
                                ) : null}
                                {t(bottom ? (short ?? label) : label)}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

/**
 * Hinweis vor dem Ablauf der Sitzung (WCAG 2.2.1 «Zeiteinteilung anpassbar»): 2 Minuten vorher ein Dialog mit
 * «Angemeldet bleiben» (lädt die Restzeit neu und setzt den Leerlauf zurück) und «Abmelden». Schliessen oder Esc
 * wirken wie «Angemeldet bleiben» (ui-designer U2). Endet die Sitzung wegen der Höchstdauer, gibt es nur den Hinweis.
 * Nach dem Ablauf geht die Seite auf «Abgemeldet».
 */
function SessionWarning({ session }: { session: ParentSessionTime }) {
    const { t } = useParentText();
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
            title={t('Ihre Sitzung endet bald')}
            description={
                absoluteLimit
                    ? t(
                          'Aus Sicherheitsgründen endet die Sitzung nach einer Stunde, in etwa 2 Minuten. Danach melden Sie sich mit dem Link aus der E-Mail und dem Code neu an.',
                      )
                    : t(
                          'Ohne Aktivität endet die Sitzung in etwa 2 Minuten. Möchten Sie angemeldet bleiben?',
                      )
            }
            footer={
                <>
                    <Button
                        variant="outline"
                        onClick={() => router.post('/eltern/abmelden')}
                    >
                        {t('Abmelden')}
                    </Button>
                    {absoluteLimit ? null : (
                        <Button onClick={stay}>
                            {t('Angemeldet bleiben')}
                        </Button>
                    )}
                </>
            }
        />
    );
}
