import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    BrandWordmark,
    Button,
    Card,
    CardContent,
    CardHeader,
    EduksxIcon,
    Lead,
    Tile,
    TileGrid,
    buttonClasses,
    cn,
    useViewWidth,
} from '@eduksx/ui';
import AppearanceTabs from '@/components/appearance-tabs';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import TransitionTimeline from '@/components/transition-timeline';
import ViewWidthTabs from '@/components/view-width-tabs';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

type Props = {
    /** Anmeldung der Verwaltung; null, wenn das lokale Login ausgeschaltet ist */
    loginUrl: string | null;
    /** Demo-Modus (#162): Einstieg in die Demo; sonst null */
    demoUrl?: string | null;
};

/**
 * Was Registry kann (#148). Bewusst ohne Orts- oder Schulnamen: Registry ist mandantenfähig (#120) und für weitere
 * Sekundarschulen gedacht.
 */
const FEATURES: { title: string; text: string }[] = [
    {
        title: 'Übertritt nach VSA',
        text: 'Der Ablauf folgt den Vorgaben des Volksschulamts zu Beurteilung und Schullaufbahnentscheiden: Zuteilungsentscheid, bei Bedarf zweites Gespräch und Entscheid der Schulpflege.',
    },
    {
        title: 'Formulare',
        text: 'Übertrittsformular der Sekundarschule sowie die VSA-Formulare ZE1 und ZE2: vorausgefüllt, online geprüft, als PDF erzeugt und digital unterschrieben.',
    },
    {
        title: 'Einschulungen',
        text: 'Je Schuljahr eine Einschulung: Listen der Primarschulgemeinden übernehmen, Klassenlehrpersonen einladen und den Stand je Kind im Blick behalten.',
    },
    {
        title: 'Schullaufbahn',
        text: 'Nach dem Übertritt geht es weiter: Eintritt, Promotion, Wechsel von Abteilung oder Niveau und Austritt werden nachvollziehbar festgehalten.',
    },
    {
        title: 'Assistent',
        text: 'Ein Assistent führt die Verwaltung Schritt für Schritt durch den Übertritt, von den Listen bis zur Übertragung ins Schulverwaltungsprogramm.',
    },
    {
        title: 'Mehrere Schulen',
        text: 'Jede Sekundarschule arbeitet mit eigenen Daten, Einstellungen, Abteilungen und Niveaus. Registry lässt sich für weitere Schulen einrichten.',
    },
];

/**
 * Startseite = Eröffnungsbildschirm und Wegweiser (#15, #148, KONZEPT-ADMIN AD22). Öffentlich erreichbar, deshalb **keine
 * Zahlen, Termine oder Namen** – auch nicht der aktuellen Einschulung und kein Orts- oder Schulname (Mandanten, #120);
 * Zahlen stehen in der Übersicht /admin, der Kontakt auf /hilfe. Beschreibung «Was Registry kann» für alle. Nicht angemeldet: Weg zur Anmeldung
 * der Verwaltung und Hinweis für Klassenlehrpersonen (Zugang nur über den persönlichen Link). Angemeldet: Kacheln
 * «Verwaltung» und – nur mit Recht – «Administration»; keine automatische Weiterleitung.
 */
export default function Start({ loginUrl, demoUrl = null }: Props) {
    const page = usePage<SharedProps>();
    const { auth } = page.props;
    const [view, setView] = useViewWidth();
    const canWork = auth?.can['transition_rounds.read'] === true;
    const canAdmin = auth?.can['administration.access'] === true;
    const canCareer = auth?.can['career_events.read'] === true;
    const canDeliver = auth?.can['primary_deliveries.write'] === true;

    return (
        <div className="flex min-h-screen flex-col">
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
                    'mx-auto flex w-full flex-1 flex-col gap-6 p-6',
                    pageWidthClass(view, page.component),
                )}
            >
                <section
                    aria-labelledby="registry-titel"
                    className="flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6"
                >
                    <EduksxIcon
                        name="registry"
                        variant="tile"
                        size={72}
                        className="shrink-0"
                    />
                    <div className="flex max-w-prose flex-col gap-2">
                        <h1
                            id="registry-titel"
                            className="text-3xl font-semibold tracking-tight"
                        >
                            <BrandWordmark
                                brand="education"
                                suffix="Registry"
                            />
                        </h1>
                        <Lead>
                            Registry begleitet Lernende beim Übertritt von der
                            Primarschule in die Sekundarschule und führt danach
                            ihre Schullaufbahn weiter: digital, nachvollziehbar
                            und nach den Vorgaben des Volksschulamts (VSA) des
                            Kantons Zürich.
                        </Lead>
                        <p className="flex flex-wrap gap-3 pt-2">
                            {!auth && demoUrl !== null ? (
                                <Link
                                    href={demoUrl}
                                    className={buttonClasses({
                                        variant: 'default',
                                    })}
                                >
                                    Demo starten
                                </Link>
                            ) : null}
                            {!auth && loginUrl !== null && demoUrl === null ? (
                                <Link
                                    href={loginUrl}
                                    className={buttonClasses({
                                        variant: 'default',
                                    })}
                                >
                                    Anmelden
                                </Link>
                            ) : null}
                            <Link
                                href="/info"
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Informationen zum Übertritt
                            </Link>
                        </p>
                    </div>
                </section>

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
                        {canWork || canAdmin || canCareer || canDeliver ? (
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
                                {canDeliver ? (
                                    <Tile
                                        title="Listen für die Sekundarschule"
                                        href="/primar"
                                    >
                                        Liste der 6. Klassen Ihrer
                                        Primarschulgemeinde hochladen.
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
                ) : null}

                <section
                    aria-labelledby="funktionen"
                    className="flex flex-col gap-3"
                >
                    <h2 id="funktionen" className="text-lg font-semibold">
                        Was Registry kann
                    </h2>
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {FEATURES.map((feature) => (
                            <li key={feature.title} className="flex">
                                <Card className="flex-1">
                                    <CardHeader
                                        level={3}
                                        title={feature.title}
                                    />
                                    <CardContent>
                                        <p>{feature.text}</p>
                                    </CardContent>
                                </Card>
                            </li>
                        ))}
                    </ul>
                </section>

                <section
                    aria-labelledby="ablauf"
                    className="flex flex-col gap-3"
                >
                    <h2 id="ablauf" className="text-lg font-semibold">
                        Ablauf des Übertritts
                    </h2>
                    <p className="max-w-prose text-muted-foreground">
                        Vom ersten Elternabend bis zum Eintritt in die
                        Sekundarschule, nach den Vorgaben des VSA.
                    </p>
                    <TransitionTimeline />
                </section>

                {auth ? null : (
                    <section
                        aria-labelledby="zugang"
                        className="flex flex-col gap-3"
                    >
                        <h2 id="zugang" className="text-lg font-semibold">
                            So kommen Sie hinein
                        </h2>
                        <dl className="flex max-w-prose flex-col gap-4">
                            <div className="flex flex-col gap-1">
                                <dt className="font-semibold">
                                    Verwaltung der Sekundarschule
                                </dt>
                                <dd>
                                    {loginUrl !== null
                                        ? 'Melden Sie sich mit Ihrem persönlichen Konto und dem zweiten Faktor an.'
                                        : 'Die Anmeldung der Verwaltung ist zurzeit nicht eingeschaltet.'}
                                </dd>
                            </div>
                            <div className="flex flex-col gap-1">
                                <dt className="font-semibold">
                                    Klassenlehrpersonen der Primarschule
                                </dt>
                                <dd>
                                    Sie brauchen kein Konto. Öffnen Sie den
                                    persönlichen Link aus der E-Mail der
                                    Sekundarschule; danach erhalten Sie einen
                                    Code per E-Mail.
                                </dd>
                            </div>
                            <div className="flex flex-col gap-1">
                                <dt className="font-semibold">
                                    Schulverwaltungen der Primarschulgemeinden
                                </dt>
                                <dd>
                                    Sie erhalten eine Einladung der
                                    Sekundarschule und melden sich danach wie
                                    die Verwaltung an.
                                </dd>
                            </div>
                        </dl>
                    </section>
                )}

                <p className="max-w-prose text-muted-foreground">
                    Fragen zur Bedienung und Kontakt:{' '}
                    <Link href="/hilfe" className="underline">
                        Hilfe
                    </Link>
                    .
                </p>
            </main>
            <RegistryFooter />
        </div>
    );
}
