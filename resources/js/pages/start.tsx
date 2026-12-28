import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    Badge,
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
    viewAlignClass,
} from '@eduksx/ui';
import { useState } from 'react';
import { usePageAlign } from '@/hooks/use-page-align';
import HeaderTools, {
    DeveloperPreview,
    PUBLIC_PAGES,
} from '@/components/header-tools';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import TransitionTimeline from '@/components/transition-timeline';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

type Props = {
    /** Anmeldung der Verwaltung; null, wenn das lokale Login ausgeschaltet ist */
    loginUrl: string | null;
    /**
     * Demo: auf der Demo-Instanz der Einstieg `/demo` (#162), sonst die Adresse der getrennten Demo-Instanz aus
     * `REGISTRY_DEMO_LINK` (Auflage 822, statischer Link); null = kein Knopf
     */
    demoUrl?: string | null;
    /** true nur auf der Demo-Instanz selbst (dort keine Anmeldung, Auflage 479) */
    demoInstance?: boolean;
    /** Demo-Instanz mit gesetztem Demo-Code (#240): Knopf führt zur Seite mit dem Code-Feld statt direkt in die Demo */
    demoCodeRequired?: boolean;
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
        text: 'Übertrittsformular der Sekundarschule sowie die VSA-Formulare ZE1 und ZE2: vorausgefüllt, online geprüft, als PDF erzeugt und auf Papier oder, wenn die Schule es anbietet, digital unterschrieben.',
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
export default function Start({
    loginUrl,
    demoUrl = null,
    demoInstance = false,
    demoCodeRequired = false,
}: Props) {
    const page = usePage<SharedProps>();
    const { auth, demo } = page.props;
    const [starting, setStarting] = useState(false);
    // Einstieg nicht möglich (Demo ausgelastet bzw. in Vorbereitung, #240)
    const demoError = (
        page.props.errors as Record<string, string | undefined> | undefined
    )?.demo;
    const [view, setView] = useViewWidth();
    const [align] = usePageAlign();
    const canWork = auth?.can['transition_rounds.read'] === true;
    const canAdmin = auth?.can['administration.access'] === true;
    const canCareer = auth?.can['career_events.read'] === true;
    const canDeliver = auth?.can['primary_deliveries.write'] === true;

    return (
        <div className="flex min-h-screen flex-col">
            <Head title="Start" />
            <TestModeBar />
            <AppHeader
                product="Registry"
                homeUrl="/"
                brandActions={<DeveloperPreview />}
            >
                <HeaderTools
                    pages={PUBLIC_PAGES}
                    view={view}
                    onViewChange={setView}
                />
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
            <main
                id="inhalt"
                className={cn(
                    'flex w-full flex-1 flex-col gap-6 p-6',
                    viewAlignClass(align, false),
                    pageWidthClass(view, page.component),
                )}
            >
                <section
                    aria-labelledby="registry-titel"
                    className="-mx-6 -mt-6 border-b border-border bg-muted/50 px-6 py-8 sm:py-10"
                >
                    <div
                        className={cn(
                            'grid gap-8',
                            auth ? '' : 'lg:grid-cols-[minmax(0,1fr)_24rem]',
                        )}
                    >
                        <div className="flex flex-col gap-4">
                            <EduksxIcon
                                name="registry"
                                variant="tile"
                                size={72}
                                className="shrink-0"
                            />
                            <h1
                                id="registry-titel"
                                className="text-3xl font-semibold tracking-tight sm:text-4xl"
                            >
                                <BrandWordmark
                                    brand="education"
                                    suffix="Registry"
                                />
                            </h1>
                            <Lead className="max-w-prose">
                                Registry begleitet Lehrpersonen und Verwaltungen
                                beim Übertritt von der Primarschule in die
                                Sekundarschule, führt durch den
                                Übertrittsprozess und ermöglicht einen
                                standardisierten Übergang: digital,
                                nachvollziehbar und nach den Vorgaben des
                                Volksschulamts (VSA) des Kantons Zürich.
                            </Lead>
                            <ul className="flex max-w-prose flex-col gap-1 text-sm text-muted-foreground">
                                <li>
                                    Formulare vorausgefüllt, online geprüft und
                                    auf Papier oder digital unterschrieben
                                </li>
                                <li>
                                    Primarschulen, Klassenlehrpersonen und
                                    Eltern im selben Ablauf
                                </li>
                                <li>Für mehrere Sekundarschulen einrichtbar</li>
                            </ul>
                            <p className="flex flex-wrap gap-3 pt-1">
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

                        {auth ? null : (
                            <div className="flex flex-col gap-4">
                                {loginUrl !== null && !demoInstance ? (
                                    <Card>
                                        <CardHeader
                                            level={2}
                                            title="Anmelden"
                                            description="Für die Verwaltung der Sekundarschule und die Schulverwaltungen der Primarschulgemeinden."
                                        />
                                        <CardContent className="flex flex-col gap-3">
                                            <p className="text-sm text-muted-foreground">
                                                Mit Ihrem persönlichen Konto und
                                                dem zweiten Faktor.
                                                Klassenlehrpersonen brauchen
                                                kein Konto: Sie öffnen den Link
                                                aus der E-Mail der
                                                Sekundarschule.
                                            </p>
                                            <Link
                                                href={loginUrl}
                                                className={cn(
                                                    buttonClasses({
                                                        variant: 'default',
                                                    }),
                                                    'self-start',
                                                )}
                                            >
                                                Anmelden
                                            </Link>
                                        </CardContent>
                                    </Card>
                                ) : null}
                                {demoUrl !== null ? (
                                    <Card className="border-primary-mark/40">
                                        <CardHeader
                                            level={2}
                                            title="Demo ansehen"
                                            description="Alle Seiten und Abläufe ausprobieren, ohne Konto."
                                            action={<Badge>Demo</Badge>}
                                        />
                                        <CardContent className="flex flex-col gap-3">
                                            <ul className="flex list-disc flex-col gap-1 pl-5 text-sm text-muted-foreground">
                                                <li>
                                                    Nur erfundene Daten, jede
                                                    Rolle wählbar
                                                </li>
                                                <li>
                                                    E-Mails erscheinen nur in
                                                    einer Vorschau, nichts wird
                                                    versendet
                                                </li>
                                                <li>
                                                    Ihre Eingaben sieht niemand
                                                    sonst; sie werden spätestens
                                                    um Mitternacht gelöscht
                                                </li>
                                            </ul>
                                            <p className="text-sm">
                                                Bitte keine echten Namen oder
                                                Angaben über Kinder eingeben.
                                            </p>
                                            {demoError ? (
                                                <Alert
                                                    variant="warning"
                                                    announce
                                                >
                                                    {demoError}
                                                </Alert>
                                            ) : null}
                                            {demoInstance &&
                                            !demoCodeRequired ? (
                                                <Button
                                                    className="self-start"
                                                    loading={starting}
                                                    onClick={() =>
                                                        router.post(
                                                            '/demo',
                                                            {},
                                                            {
                                                                onStart: () =>
                                                                    setStarting(
                                                                        true,
                                                                    ),
                                                                onFinish: () =>
                                                                    setStarting(
                                                                        false,
                                                                    ),
                                                            },
                                                        )
                                                    }
                                                >
                                                    Demo starten
                                                </Button>
                                            ) : demoInstance ? (
                                                <Link
                                                    href={demoUrl}
                                                    className={cn(
                                                        buttonClasses({
                                                            variant: 'default',
                                                        }),
                                                        'self-start',
                                                    )}
                                                >
                                                    Demo starten
                                                </Link>
                                            ) : (
                                                <a
                                                    href={demoUrl}
                                                    rel="noopener noreferrer"
                                                    className={cn(
                                                        buttonClasses({
                                                            variant: loginUrl
                                                                ? 'outline'
                                                                : 'default',
                                                        }),
                                                        'self-start',
                                                    )}
                                                >
                                                    Demo starten
                                                </a>
                                            )}
                                        </CardContent>
                                    </Card>
                                ) : null}
                                {demoInstance && demo?.interest ? (
                                    <Card>
                                        <CardHeader
                                            level={2}
                                            title="Registry an Ihrer Schule?"
                                            description="Mehr erfahren oder eine Vorstellung vereinbaren."
                                        />
                                        <CardContent>
                                            <Link
                                                href="/demo/interesse"
                                                className={cn(
                                                    buttonClasses({
                                                        variant: 'outline',
                                                    }),
                                                    'self-start',
                                                )}
                                            >
                                                Ich habe Interesse
                                            </Link>
                                        </CardContent>
                                    </Card>
                                ) : null}
                            </div>
                        )}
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
