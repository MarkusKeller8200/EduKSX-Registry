import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    BrandWordmark,
    Button,
    Tile,
    TileGrid,
    buttonClasses,
    cn,
    useViewWidth,
} from '@eduksx/ui';
import AppearanceTabs from '@/components/appearance-tabs';
import TestModeBar from '@/components/test-mode-bar';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

type Props = {
    version: string;
    /** Anmeldung der Verwaltung; null, wenn das lokale Login ausgeschaltet ist */
    loginUrl: string | null;
    /** Funktionsadresse der Schulverwaltung (keine Person) */
    contact: string;
    /** null, wenn das Glossary in dieser Umgebung ausgeschaltet ist */
    glossaryUrl: string | null;
};

/** Bis zur Datenschutzerklärung für Betroffene (#45, Auflage 122) die Projektdokumentation */
const DATENSCHUTZ_URL =
    'https://github.com/MarkusKeller8200/EduKSX-Registry/blob/main/docs/DATENSCHUTZ.md';

const LINK_CLASSES = cn('underline underline-offset-4', FOCUS_RING);

/**
 * Startseite = Wegweiser (#15, KONZEPT-ADMIN AD22). Öffentlich erreichbar, deshalb **keine Zahlen, Termine oder Namen**
 * – auch nicht der aktuellen Einschulung; Zahlen stehen in der Übersicht /admin. Nicht angemeldet: Weg zur Anmeldung
 * der Verwaltung und Hinweis für Klassenlehrpersonen (Zugang nur über den persönlichen Link). Angemeldet: Kacheln
 * «Verwaltung» und – nur mit Recht – «Administration»; keine automatische Weiterleitung.
 */
export default function Start({
    version,
    loginUrl,
    contact,
    glossaryUrl,
}: Props) {
    const page = usePage<SharedProps>();
    const { auth } = page.props;
    const [view, setView] = useViewWidth();
    const canWork = auth?.can['transition_rounds.read'] === true;
    const canAdmin = auth?.can['administration.access'] === true;
    const canCareer = auth?.can['career_events.read'] === true;

    return (
        <>
            <Head title="Start" />
            <AppHeader product="Registry" homeUrl="/">
                <ViewWidthTabs
                    value={view}
                    onChange={setView}
                    className="hidden sm:inline-flex"
                />
                <AppearanceTabs />
                {auth ? (
                    <Button
                        variant="outline"
                        size="default"
                        onClick={() => router.post('/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            <TestModeBar />
            <main
                id="inhalt"
                className={cn(
                    'mx-auto flex w-full flex-col gap-6 p-6',
                    pageWidthClass(view, page.component),
                )}
            >
                <h1>
                    <BrandWordmark brand="education" suffix="Registry" />
                </h1>
                <p>
                    Die Registry begleitet den Übertritt von der Primarschule in
                    die Sekundarschule Bülach: Schülerlisten der Kreisgemeinden,
                    Übertrittsformulare und Zuteilung, dazu die Schullaufbahn
                    der Lernenden. Die Klasseneinteilung folgt.
                </p>

                {auth ? (
                    <section
                        aria-labelledby="arbeitsbereiche"
                        className="flex flex-col gap-3"
                    >
                        <h2
                            id="arbeitsbereiche"
                            className="text-lg font-semibold"
                        >
                            Ihre Arbeitsbereiche
                        </h2>
                        {canWork || canAdmin || canCareer ? (
                            <TileGrid label="Arbeitsbereiche">
                                {canWork ? (
                                    <Tile
                                        title="Verwaltung"
                                        href="/verwaltung/einschulungen"
                                    >
                                        Einschulungen, Import der Schülerlisten,
                                        Klassen und Stand je Kind.
                                    </Tile>
                                ) : null}
                                {canCareer ? (
                                    <Tile
                                        title="Schullaufbahn"
                                        href="/verwaltung/schullaufbahn"
                                    >
                                        Lernende mit Eintritt, Promotion,
                                        Wechsel und Austritt.
                                    </Tile>
                                ) : null}
                                {canAdmin ? (
                                    <Tile title="Administration" href="/admin">
                                        Übersicht, Benutzer und
                                        Primarschulgemeinden.
                                    </Tile>
                                ) : null}
                            </TileGrid>
                        ) : (
                            <Alert variant="info">
                                Ihrem Konto ist noch kein Arbeitsbereich
                                zugeteilt. Bitte wenden Sie sich an die
                                Administration.
                            </Alert>
                        )}
                    </section>
                ) : (
                    <>
                        <section
                            aria-labelledby="verwaltung"
                            className="flex flex-col gap-3"
                        >
                            <h2
                                id="verwaltung"
                                className="text-lg font-semibold"
                            >
                                Verwaltung der Sekundarschule
                            </h2>
                            {loginUrl !== null ? (
                                <p>
                                    <Link
                                        href={loginUrl}
                                        className={buttonClasses({
                                            variant: 'default',
                                        })}
                                    >
                                        Anmelden (Verwaltung)
                                    </Link>
                                </p>
                            ) : (
                                <p>
                                    Die Anmeldung der Verwaltung ist zurzeit
                                    nicht eingeschaltet.
                                </p>
                            )}
                        </section>
                        <section
                            aria-labelledby="klassenlehrpersonen"
                            className="flex flex-col gap-3"
                        >
                            <h2
                                id="klassenlehrpersonen"
                                className="text-lg font-semibold"
                            >
                                Klassenlehrpersonen der Primarschule
                            </h2>
                            <p>
                                Sie brauchen kein Konto. Öffnen Sie den
                                persönlichen Link aus der E-Mail der
                                Sekundarschule; danach erhalten Sie einen Code
                                per E-Mail.
                            </p>
                        </section>
                    </>
                )}
            </main>
            <footer className="mx-auto w-full max-w-page-optimized border-t px-6 py-4 text-sm text-muted-foreground">
                <ul className="flex flex-wrap gap-x-6 gap-y-2">
                    <li>Version {version}</li>
                    <li>
                        <a href={DATENSCHUTZ_URL} className={LINK_CLASSES}>
                            Datenschutz (Projektdokumentation)
                        </a>
                    </li>
                    {glossaryUrl !== null ? (
                        <li>
                            <a href={glossaryUrl} className={LINK_CLASSES}>
                                Glossary
                            </a>
                        </li>
                    ) : null}
                    <li>Kontakt: {contact}</li>
                </ul>
            </footer>
        </>
    );
}
