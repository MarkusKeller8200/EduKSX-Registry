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
import { RealDataNotice } from '@/components/real-data-notice';
import HeaderTools, { DeveloperPreview } from '@/components/header-tools';
import FocusMessage from '@/components/focus-message';
import PageTrail from '@/components/page-trail';
import ParentPreviewBar from '@/components/parent-preview-bar';
import { ParentHero, PortalNote } from '@/components/parent-portal';
import RegistryFooter from '@/components/registry-footer';
import SchoolAppearanceButton from '@/components/school-appearance-button';
import TestModeBar from '@/components/test-mode-bar';
import { usePageTitle } from '@/hooks/use-page-title';
import {
    pageKind,
    pageWidthClass,
    useParentViewWidth,
} from '@/hooks/use-view-width';
import { FOCUS_RING } from '@/lib/focus';
import { parentTrail } from '@/lib/page-trail';
import { useParentPreview } from '@/lib/parent-preview';
import type { TitlePageKey } from '@/lib/title-pictures';
import { formatDate } from '@/types/shared';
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
 * Ort. Das Menü Übersicht · Angaben · Termin · Rückmeldung steht bis 1280 Pixel Breite fest am unteren Rand, darüber als
 * Knöpfe unter dem Bild; nach der Anmeldung «Abmelden» auf jeder Seite. Ansicht, Farbschema, Kontrast und Erscheinungsbild wie überall
 * (EduKSX-UI DS15/DS16: Externe haben dieselben Umschalter; Wahl nur im Browser), auf dem Handy im Menü. Breite wie
 * Info-Seiten: «Darstellungsoptimiert» und «Breit»; die Code-Eingabe bleibt schmal (#303).
 *
 * `hero` ist der Kopf mit dem Bild der Jahreszeit. Mit `session` warnt das Layout 2 Minuten vor dem Ablauf der Sitzung und
 * bietet «Angemeldet bleiben» an (WCAG 2.2.1); die absolute Höchstdauer von 1 Stunde lässt sich nicht verlängern.
 *
 * In der Verwaltung («Ansicht der Eltern», #913) zeigt es dieselben Seiten als Vorschau: Leiste zuoberst, ohne «Abmelden» und Sitzung.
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
    hero?: {
        eyebrow?: string;
        title: string;
        subtitle?: string;
        page?: TitlePageKey;
    };
}) {
    const { t, ts, language } = useParentText();
    useParentPageLanguage();
    const page = usePage<SharedProps>();
    const { flash, parentWishes, parentReadOnly } = page.props;
    const { preview, path } = useParentPreview();
    const pages =
        !signedIn || only !== undefined
            ? []
            : parentReadOnly
              ? PARENT_NAV.slice(0, 2)
              : parentWishes
                ? [...PARENT_NAV, WISHES_NAV]
                : PARENT_NAV;
    const nav = pages.map((item) => ({ ...item, href: path(item.href) }));
    const canSignOut = signedIn && !preview;
    const url = page.url.split('?')[0];
    const [view, setView] = useParentViewWidth();
    const [align] = usePageAlign();
    const alignClass = viewAlignClass(align, false);
    const pageWidth = pageWidthClass(view, page.component);
    const widthClass = cn(alignClass, pageWidth);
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
            <TestModeBar view={view} />
            {preview ? <ParentPreviewBar widthClassName={widthClass} /> : null}
            <AppHeader
                product="Übertritt"
                currentModule="registry"
                brandActions={<DeveloperPreview />}
                /* gleiche Breite wie der Inhalt, damit links und rechts alles auf einer Linie steht */
                widthClassName={cn(
                    'sm:px-6',
                    pageKind(page.component) !== 'schmal' && pageWidth,
                )}
                alignClassName={alignClass}
                homeUrl={path(
                    signedIn ? (only ?? '/eltern/uebersicht') : '/eltern',
                )}
                mobileMenuTitle={t('Menü')}
                mobileMenu={
                    <ul className="flex flex-col gap-1">
                        {MENU_LINKS.map((link) => (
                            <li key={link.href}>
                                <Link
                                    href={path(link.href)}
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
                    canSignOut ? (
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
                {canSignOut ? (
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
                <ParentLanguageSelect
                    widthClassName={widthClass}
                    className={nav.length > 0 ? 'xl:hidden' : undefined}
                />
                {nav.length > 0 ? (
                    <div
                        className={cn(
                            'hidden w-full px-6 pt-3 xl:block',
                            widthClass,
                        )}
                    >
                        <div className="flex min-h-11 items-center justify-between gap-6">
                            {/* Pfad (#302): nur nach der Anmeldung; auf dem Handy zeigt das Menü, wo man ist */}
                            <PageTrail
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
                            <ParentLanguageSelect inline />
                        </div>
                    </div>
                ) : null}
                {hero ? (
                    <ParentHero {...hero} widthClassName={widthClass} />
                ) : null}
                {/* grosse Bildschirme: Pfad, Bild, Menü, Inhalt (#872) */}
                {nav.length > 0 ? (
                    <PortalNav
                        items={nav}
                        url={url}
                        className={cn(
                            'hidden w-full px-6 pt-4 xl:block',
                            widthClass,
                        )}
                    />
                ) : null}
                {/* bis 1280 Pixel geht der Kopf über die ganze Breite: die Seitenbreite gilt für den Inhalt (misst auch der Endtest) */}
                <div
                    data-page-width
                    className={cn(
                        'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                        widthClass,
                    )}
                >
                    <FocusMessage trigger={flash.status} source={actions}>
                        <Alert variant="success" announce>
                            {ts(flash.status)}
                        </Alert>
                    </FocusMessage>
                    <RealDataNotice
                        guest
                        parents={ts(
                            'Eine Eingabe ist hier nicht mehr möglich. Bitte wenden Sie sich an die Schule.',
                        )}
                    />
                    {signedIn ? <WithoutLetterNote /> : null}
                    {children}
                    <GermanIsBinding />
                    {/* in der Sprache der Seite; die Fusszeile führt zur deutschen Fassung (#891) */}
                    {url !== path('/eltern/datenschutz') ? (
                        <p className="text-sm">
                            <Link
                                href={path('/eltern/datenschutz')}
                                className={cn(
                                    'underline underline-offset-4',
                                    FOCUS_RING,
                                )}
                            >
                                {t('Datenschutz in Kürze')}
                            </Link>
                        </p>
                    ) : null}
                </div>
            </main>
            {canSignOut && session ? (
                <SessionWarning session={session} />
            ) : null}
            {/* mit der Leiste am unteren Rand scrollt die Fusszeile mit */}
            <div lang="de-CH" className="contents">
                <RegistryFooter
                    view={view}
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
    { href: '/eltern/datenschutz', label: msg('Datenschutz') },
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

/** Menü des Elternzugangs: am unteren Rand mit Symbol über dem Text, auf grossen Bildschirmen als gleich breite Knöpfe unter dem Bild. Der aktive Punkt ist gefüllt bzw. fett und unterstrichen. */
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
                        : 'items-stretch gap-3',
                )}
            >
                {items.map(({ href, label, short, icon: Icon }) => {
                    const current = url === href;

                    return (
                        <li key={href} className="min-w-0 flex-1">
                            <Link
                                href={href}
                                aria-label={
                                    bottom && short ? t(label) : undefined
                                }
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'relative flex items-center justify-center',
                                    bottom
                                        ? 'min-h-16 flex-col gap-1 text-xs tracking-tight hover:bg-muted'
                                        : items.length > 4
                                          ? 'min-h-14 gap-2 rounded-xl border px-2 text-center shadow-card'
                                          : 'min-h-14 gap-3 rounded-xl border px-4 text-center text-lg shadow-card',
                                    bottom
                                        ? current
                                            ? 'font-bold text-foreground after:absolute after:inset-x-2 after:bottom-0.5 after:h-1 after:rounded-full after:bg-primary-mark'
                                            : 'font-medium text-muted-foreground'
                                        : current
                                          ? 'border-primary bg-primary font-bold text-primary-foreground'
                                          : 'border-border bg-card font-semibold text-card-foreground hover:bg-muted',
                                    FOCUS_RING,
                                    bottom && 'focus-visible:-outline-offset-2',
                                )}
                            >
                                <Icon
                                    className={cn(
                                        'size-6 shrink-0',
                                        (bottom ? current : !current) &&
                                            'text-primary-mark',
                                    )}
                                    aria-hidden
                                />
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

/** Ohne Brief (#1046, RO21 c): Eingaben gelten erst nach der Bestätigung durch die Schule; dazu, was noch darauf wartet */
function WithoutLetterNote() {
    const { t, ts } = useParentText();
    const {
        parentLimited,
        parentReadOnly,
        parentPending = [],
    } = usePage<SharedProps>().props;
    if (!parentLimited || parentReadOnly) {
        return null;
    }

    return (
        <PortalNote>
            <p>
                {t(
                    'Sie melden sich ohne Brief an. Was Sie hier senden, gilt erst, wenn die Schule es mit Ihnen persönlich oder am Telefon bestätigt hat. Sofort gelten: ein Nein zu Aufnahmen, das Beenden der Freigabe Ihrer Kontaktangaben sowie Buchen, Umbuchen und Absagen des Gesprächs. Eine Buchung hebt einen Verzicht auf. Sie können jederzeit ohne Nachteil wieder den Brief verwenden.',
                )}
            </p>
            {parentPending.length > 0 ? (
                <>
                    <p className="font-semibold">
                        {t('Wartet auf Bestätigung:')}
                    </p>
                    <ul className="list-disc pl-5">
                        {parentPending.map((entry, index) => (
                            <li key={index}>
                                {t(
                                    '{0}, eingegangen am {1}',
                                    ts(entry.label),
                                    formatDate(entry.received_on),
                                )}
                            </li>
                        ))}
                    </ul>
                </>
            ) : null}
        </PortalNote>
    );
}
