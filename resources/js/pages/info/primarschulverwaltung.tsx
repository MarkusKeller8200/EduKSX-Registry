import { Link } from '@inertiajs/react';
import {
    Alert,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import { IDG_URL, VSG_URL, VSV_URL } from '@/components/legal-basis';
import TransitionFlow from '@/components/transition-flow';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type School = {
    name: string;
    office: string;
    street: string;
    locality: string;
    phone: string;
    email: string;
    website: string;
};

type Props = {
    /** Angaben der Schule aus den Einstellungen (REGISTRY_SCHOOL_*), nur Funktionsangaben */
    school: School;
    loginUrl: string | null;
};

const bullets = 'list-disc space-y-1 pl-6';
const external = 'text-link underline underline-offset-2';

const STEPS: { title: string; period: string; body: ReactNode }[] = [
    {
        title: 'Vorbereitung des Übertritts',
        period: 'August bis Dezember',
        body: (
            <>
                <p>
                    Die Primarschulen und die Sekundarschule koordinieren die
                    Vorbereitungen für das kommende Schuljahr. Dazu gehören:
                </p>
                <ul className={bullets}>
                    <li>Koordination der Termine und Fristen;</li>
                    <li>Meldung der voraussichtlichen Schülerzahlen;</li>
                    <li>Information der Eltern und Erziehungsberechtigten;</li>
                    <li>Abstimmung der organisatorischen Rahmenbedingungen;</li>
                    <li>
                        Frühzeitige Meldung besonderer Übertrittssituationen.
                    </li>
                </ul>
            </>
        ),
    },
    {
        title: 'Übermittlung der Schülerstammdaten',
        period: 'Gemäss jährlich kommuniziertem Terminplan',
        body: (
            <>
                <p>
                    Die Primarschulverwaltungen stellen der Sekundarschule die
                    für die Vorbereitung des Übertritts erforderlichen
                    Schülerdaten zur Verfügung.
                </p>
                <p>
                    Die Daten dienen insbesondere der administrativen Aufnahme,
                    der Schülerzahlenplanung sowie der Vorbereitung der
                    Schulhaus- und Klassenzuteilung.
                </p>
                <p>
                    Die Anforderungen an die Daten und das
                    Übermittlungsverfahren werden durch die
                    Sekundarschulverwaltung kommuniziert. In Registry laden Sie
                    die Liste im geschützten Bereich hoch (Excel oder CSV).
                </p>
            </>
        ),
    },
    {
        title: 'Standortgespräche',
        period: 'Mitte Februar',
        body: (
            <p>
                Die Klassenlehrpersonen der Primarschulen führen mit den Eltern
                und Erziehungsberechtigten Standortgespräche zur zukünftigen
                Schullaufbahn der Schülerinnen und Schüler durch. Die Gespräche
                dienen der Vorbereitung des Übertrittsentscheids.
            </p>
        ),
    },
    {
        title: 'Erstes Übertrittsgespräch',
        period: 'Bis Ende März',
        body: (
            <>
                <p>
                    Die Klassenlehrperson erstellt aufgrund einer
                    Gesamtbeurteilung eine Empfehlung zur Zuteilung in die
                    Sekundarschule. Die Empfehlung wird mit den Eltern und
                    Erziehungsberechtigten sowie der Schülerin oder dem Schüler
                    besprochen.
                </p>
                <p>
                    Bei Einigkeit wird der Zuteilungsentscheid dokumentiert und
                    offiziell mitgeteilt. Bei Uneinigkeit ist ein zweites
                    Übertrittsgespräch erforderlich.
                </p>
            </>
        ),
    },
    {
        title: 'Zweites Übertrittsgespräch',
        period: 'April',
        body: (
            <>
                <p>
                    Kann beim ersten Übertrittsgespräch keine Einigung erzielt
                    werden, findet ein weiteres Gespräch statt. An diesem
                    Gespräch nehmen teil:
                </p>
                <ul className={bullets}>
                    <li>Klassenlehrperson der Primarschule;</li>
                    <li>Eltern oder Erziehungsberechtigte;</li>
                    <li>Schulleitung;</li>
                    <li>Lehrperson der Sekundarschule.</li>
                </ul>
                <p>
                    Die Beteiligung einer Lehrperson der Sekundarschule ist mit
                    der zuständigen Stelle der Sekundarschule zu koordinieren.
                    Kann weiterhin keine Einigung erzielt werden, überweist die
                    Schulleitung die erforderlichen Akten an die Schulpflege der
                    Sekundarschule.
                </p>
            </>
        ),
    },
    {
        title: 'Übermittlung der Zuteilungsentscheide',
        period: 'Spätestens Ende April für die ordentlichen Entscheide und die Überweisung strittiger Fälle',
        body: (
            <>
                <p>
                    Die Zuteilungsentscheide sind zu dokumentieren und der
                    Sekundarschule gemäss dem vereinbarten
                    Übermittlungsverfahren zur Verfügung zu stellen. Die
                    Schulverwaltung der Primarschule unterstützt die
                    Vollständigkeitskontrolle und stellt sicher, dass offene
                    Fälle entsprechend gekennzeichnet werden.
                </p>
                <Alert variant="warning" title="Gesetzliche Frist: 30. April">
                    Gemäss § 34 Abs. 2 der Volksschulverordnung müssen die
                    ordentlichen Schullaufbahnentscheide bis Ende April
                    getroffen werden. Bei Uneinigkeit überweist die Schulleitung
                    die Akten bis spätestens Ende April der zuständigen
                    Schulpflege zur Entscheidung.
                </Alert>
            </>
        ),
    },
    {
        title: 'Entscheid der Schulpflege',
        period: 'Mai bis Juni',
        body: (
            <p>
                Bei weiterhin bestehender Uneinigkeit entscheidet die
                Schulpflege der Sekundarschule über die Zuteilung. Vor dem
                Entscheid wird den Beteiligten das rechtliche Gehör gewährt. Die
                Primarschulen unterstützen das Verfahren bei Bedarf durch die
                Bereitstellung ergänzender Informationen und Unterlagen.
            </p>
        ),
    },
    {
        title: 'Bereinigung der Schülerdaten',
        period: 'Mai bis Juli',
        body: (
            <>
                <p>
                    Die Primarschulverwaltungen melden relevante Veränderungen,
                    welche Auswirkungen auf den bevorstehenden Übertritt haben.
                    Dazu gehören insbesondere:
                </p>
                <ul className={bullets}>
                    <li>Zu- und Wegzüge;</li>
                    <li>Adressänderungen;</li>
                    <li>Übertritte ins Gymnasium;</li>
                    <li>Übertritte an Privatschulen;</li>
                    <li>Klassenwiederholungen;</li>
                    <li>Sonderbeschulungen;</li>
                    <li>Änderungen relevanter Kontaktdaten;</li>
                    <li>Weitere Änderungen des vorgesehenen Schuleintritts.</li>
                </ul>
                <p>
                    Mutationen sind möglichst frühzeitig über den vereinbarten
                    Übermittlungsweg mitzuteilen.
                </p>
            </>
        ),
    },
    {
        title: 'Pädagogische Übergabe',
        period: 'Vor den Sommerferien',
        body: (
            <p>
                Die Primarschulen und die Sekundarschule koordinieren die
                Übergabe der für die weitere Beschulung erforderlichen
                pädagogischen Informationen. Besondere Aufmerksamkeit gilt
                Schülerinnen und Schülern mit individuellem Förder- oder
                Unterstützungsbedarf. Die Übermittlung erfolgt zweckgebunden,
                datenschutzkonform und ausschliesslich an die zuständigen
                Stellen.
            </p>
        ),
    },
    {
        title: 'Eintritt in die Sekundarschule',
        period: 'August',
        body: (
            <p>
                Nach den Sommerferien treten die Schülerinnen und Schüler in die
                Sekundarschule ein. Die Sekundarschule ist für die weitere
                Schulorganisation, die Klassenzuteilung und die administrative
                Aufnahme verantwortlich.
            </p>
        ),
    },
];

const DEADLINES: [string, string][] = [
    ['Information der Eltern', '1. oder 2. Quartal'],
    ['Meldung der provisorischen Schülerzahlen', 'Gemäss Terminplan'],
    ['Übermittlung der Schülerstammdaten', 'Gemäss Terminplan'],
    ['Standortgespräche', 'Mitte Februar'],
    ['Erste Übertrittsgespräche', 'Bis Ende März'],
    ['Zweite Übertrittsgespräche', 'April'],
    ['Ordentliche Übertrittsentscheide', 'Bis 30. April'],
    ['Überweisung strittiger Fälle', 'Bis 30. April'],
    ['Entscheide der Schulpflege', 'Mai / Juni'],
    ['Bereinigung der Schülerdaten', 'Mai – Juli'],
    ['Pädagogische Übergabe', 'Vor den Sommerferien'],
    ['Eintritt in die Sekundarschule', 'August'],
];

function websiteHref(website: string): string {
    return /^https?:\/\//i.test(website) ? website : `https://${website}`;
}

/**
 * Info-Seite für Schulverwaltungen der Primarschulgemeinden (#152): öffentlich, Text von Markus (08.12.2026) ohne
 * Orts- und Gemeindenamen; Kontakt aus den Angaben der Schule (Einstellungen), nie fest im Code.
 */
export default function InfoPrimarschulverwaltung({ school, loginUrl }: Props) {
    return (
        <InfoLayout
            title="Informationen für Primarschulverwaltungen"
            lead="Übertritt in die Sekundarschule: Verfahren, Termine, Unterlagen und Zusammenarbeit."
        >
            <InfoSection
                id="einleitung"
                title="Übertritt in die Sekundarschule"
            >
                <p>
                    Die Sekundarschule arbeitet beim Übertritt der Schülerinnen
                    und Schüler eng mit den abgebenden Primarschulen zusammen.
                </p>
                <p>
                    Auf dieser Seite finden Schulverwaltungen und Schulleitungen
                    der Primarschulen alle wichtigen Informationen zum
                    Übertrittsverfahren, zu den Terminen und Fristen, den
                    benötigten Unterlagen sowie zur administrativen
                    Zusammenarbeit.
                </p>
                <Alert variant="info" title="Geschützter Bereich">
                    <p>
                        Schülerlisten übermitteln Sie nicht über diese Seite,
                        sondern im geschützten Bereich von Registry: mit Ihrem
                        persönlichen Konto aus der Einladung der Sekundarschule
                        und dem zweiten Faktor.
                    </p>
                    {loginUrl !== null ? (
                        <p className="pt-2">
                            <Link
                                href={loginUrl}
                                className={buttonClasses({
                                    variant: 'default',
                                })}
                            >
                                Zum geschützten Bereich
                            </Link>
                        </p>
                    ) : null}
                </Alert>
            </InfoSection>

            <InfoSection id="ablauf" title="Ablauf des Übertrittsverfahrens">
                <p>
                    Das Übertrittsverfahren richtet sich nach den gesetzlichen
                    Grundlagen und den Empfehlungen des Volksschulamts des
                    Kantons Zürich.
                </p>
                <p>
                    Die Primarschulen sind für die Vorbereitung und Durchführung
                    des pädagogischen Übertrittsverfahrens zuständig. Die
                    Sekundarschule übernimmt die administrative Aufnahme sowie
                    die Organisation des Eintritts in die Sekundarstufe.
                </p>
                <TransitionFlow />
                <ol className="flex flex-col gap-6">
                    {STEPS.map((step, index) => (
                        <li
                            key={step.title}
                            className="flex flex-col gap-2 border-l-2 border-border pl-4"
                        >
                            <h3 className="font-semibold">
                                {index + 1}. {step.title}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {step.period}
                            </p>
                            <div className="flex flex-col gap-2">
                                {step.body}
                            </div>
                        </li>
                    ))}
                </ol>
            </InfoSection>

            <InfoSection id="termine" title="Termine und Fristen">
                <Table scrollLabel="Termine und Fristen">
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">Aufgabe</TableHead>
                            <TableHead scope="col">Zeitraum</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {DEADLINES.map(([task, period]) => (
                            <TableRow key={task}>
                                <TableCell>{task}</TableCell>
                                <TableCell>{period}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                <p className="text-sm text-muted-foreground">
                    Die konkreten organisatorischen Termine und Abgabefristen
                    werden für jedes Übertrittsjahr mitgeteilt.
                </p>
            </InfoSection>

            <InfoSection id="daten" title="Benötigte Daten und Unterlagen">
                <p>
                    Je nach Übertrittssituation werden insbesondere folgende
                    Informationen benötigt:
                </p>
                <ul className={bullets}>
                    <li>Schülerstammdaten;</li>
                    <li>Kontaktdaten der Eltern und Erziehungsberechtigten;</li>
                    <li>Angaben zur bisherigen Schule und Klasse;</li>
                    <li>Zuteilungsentscheid;</li>
                    <li>Abteilung und gegebenenfalls Anforderungsstufen;</li>
                    <li>Informationen über den vorgesehenen Übertritt;</li>
                    <li>
                        Erforderliche Angaben zu besonderen schulischen
                        Bedürfnissen;
                    </li>
                    <li>Relevante Mutationen;</li>
                    <li>
                        Weitere entscheidungsrelevante Unterlagen bei strittigen
                        Übertrittsfällen.
                    </li>
                </ul>
                <p>
                    Der verbindliche Datenumfang richtet sich nach dem
                    jeweiligen Verwendungszweck und den geltenden
                    datenschutzrechtlichen Vorgaben.
                </p>
            </InfoSection>

            <InfoSection id="sonderfaelle" title="Sonderfälle">
                <p>
                    Bitte nehmen Sie bei besonderen Übertrittssituationen
                    frühzeitig Kontakt mit der Schulverwaltung der
                    Sekundarschule auf. Dies betrifft insbesondere:
                </p>
                <ul className={bullets}>
                    <li>Strittige Zuteilungsentscheide;</li>
                    <li>Integrierte Sonderschulungen;</li>
                    <li>Externe Sonderschulungen;</li>
                    <li>Besondere Förder- und Unterstützungsbedürfnisse;</li>
                    <li>Nachteilsausgleich;</li>
                    <li>Wiederholung der 6. Primarklasse;</li>
                    <li>Verspätete Übertritte;</li>
                    <li>Zu- und Wegzüge während des Übertrittsverfahrens;</li>
                    <li>Unklare Beschulungssituationen.</li>
                </ul>
            </InfoSection>

            <InfoSection id="formulare" title="Formulare und Dokumente">
                <p>
                    Das Volksschulamt des Kantons Zürich stellt verschiedene
                    Formulare und Informationsunterlagen für das
                    Übertrittsverfahren zur Verfügung:
                </p>
                <ul className={bullets}>
                    <li>
                        Zuteilungsentscheid 1 – Übertritt
                        Primarstufe–Sekundarstufe;
                    </li>
                    <li>
                        Zuteilungsentscheid 2 – Weiterführendes
                        Übertrittsverfahren;
                    </li>
                    <li>Schülerüberweisung / Adressänderung;</li>
                    <li>
                        Broschüre «Von der Primarschule in die Sekundarschule»;
                    </li>
                    <li>
                        Informationen zu Beurteilung und
                        Schullaufbahnentscheiden.
                    </li>
                </ul>
                <p>
                    <a
                        href="https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-schulinfo-unterricht/schulinfo-beurteilung-zeugnis.html"
                        target="_blank"
                        rel="noopener noreferrer"
                        className={external}
                    >
                        Offizielle Formulare des Volksschulamts
                        <span className="sr-only">
                            {' '}
                            (öffnet in neuem Fenster)
                        </span>
                    </a>
                </p>
            </InfoSection>

            <InfoSection
                id="datenschutz"
                title="Datenschutz und Datenübermittlung"
            >
                <p>
                    Schülerdaten sind personenbezogene Daten und müssen
                    entsprechend geschützt werden.
                </p>
                <p>
                    Bitte übermitteln Sie Schülerlisten, Zuteilungsentscheide,
                    pädagogische Berichte und weitere vertrauliche Unterlagen
                    ausschliesslich über die dafür vorgesehenen sicheren
                    Übermittlungswege.
                </p>
                <p>
                    Übermitteln Sie nur diejenigen Daten und Unterlagen, welche
                    für den jeweiligen Zweck erforderlich sind.
                </p>
                <p>
                    Die öffentliche Informationsseite dient ausschliesslich der
                    Bereitstellung allgemeiner Informationen und Dokumente. Für
                    den Zugriff auf personenbezogene Daten und die elektronische
                    Datenübermittlung gelten separate Zugangsregelungen.
                </p>
            </InfoSection>

            <InfoSection id="recht" title="Rechtliche Grundlagen">
                <ul className={bullets}>
                    <li>
                        <a
                            href={VSG_URL}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={external}
                        >
                            Volksschulgesetz (VSG), LS 412.100
                        </a>
                    </li>
                    <li>
                        <a
                            href={VSV_URL}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={external}
                        >
                            Volksschulverordnung (VSV), LS 412.101
                        </a>
                    </li>
                    <li>
                        <a
                            href={IDG_URL}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={external}
                        >
                            Gesetz über die Information und den Datenschutz
                            (IDG), LS 170.4
                        </a>
                    </li>
                    <li>
                        Vorgaben und Empfehlungen des Volksschulamts des Kantons
                        Zürich:{' '}
                        <a
                            href="https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-organisation/schulstufen-uebergaenge/sekundarschule-planungshinweise-fuer-schulen.html"
                            target="_blank"
                            rel="noopener noreferrer"
                            className={external}
                        >
                            Planungshinweise für Schulen
                        </a>
                    </li>
                </ul>
            </InfoSection>

            <InfoSection id="kontakt" title="Kontakt">
                <p>
                    Bei administrativen und organisatorischen Fragen zum
                    Übertritt wenden Sie sich bitte an die Schulverwaltung der
                    Sekundarschule.
                </p>
                {school.name !== '' ? (
                    <address className="not-italic">
                        <strong>{school.name}</strong>
                        {school.office !== '' ? (
                            <>
                                <br />
                                {school.office}
                            </>
                        ) : null}
                        {school.street !== '' ? (
                            <>
                                <br />
                                {school.street}
                            </>
                        ) : null}
                        {school.locality !== '' ? (
                            <>
                                <br />
                                {school.locality}
                            </>
                        ) : null}
                        {school.phone !== '' ? (
                            <>
                                <br />
                                Telefon: {school.phone}
                            </>
                        ) : null}
                        {school.email !== '' ? (
                            <>
                                <br />
                                <a
                                    href={`mailto:${school.email}`}
                                    className="underline"
                                >
                                    {school.email}
                                </a>
                            </>
                        ) : null}
                        {school.website !== '' ? (
                            <>
                                <br />
                                <a
                                    href={websiteHref(school.website)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="underline"
                                >
                                    {school.website}
                                </a>
                            </>
                        ) : null}
                    </address>
                ) : null}
                <p>
                    Vielen Dank für die Zusammenarbeit und die Unterstützung bei
                    der Vorbereitung eines erfolgreichen Übertritts der
                    Schülerinnen und Schüler.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
