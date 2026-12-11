import {
    Alert,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import { IDG_URL, VSG_URL, VSV_URL } from '@/components/legal-basis';
import { InfoSection } from '@/layouts/info-layout';

/*
 * Leitfaden für Lehrpersonen der Primarschule (#152), Details nur angemeldet (KLP über Link und Code oder Konto der
 * Verwaltung). Text von Markus (08.12.2026) ohne Orts- und Schulnamen; Zeile «Gesundheit» weggelassen (Nichtziel).
 */

export type SchoolContact = {
    name: string;
    office: string;
    street: string;
    locality: string;
    phone: string;
    email: string;
    website: string;
};

const bullets = 'list-disc space-y-1 pl-6';
const external = 'text-link underline underline-offset-2';

function Bullets({ items }: { items: string[] }) {
    return (
        <ul className={bullets}>
            {items.map((item) => (
                <li key={item}>{item}</li>
            ))}
        </ul>
    );
}

function TwoColumns({
    label,
    head,
    rows,
}: {
    label: string;
    head: [string, string];
    rows: [string, string][];
}) {
    return (
        <Table scrollLabel={label}>
            <TableHeader>
                <TableRow>
                    <TableHead scope="col">{head[0]}</TableHead>
                    <TableHead scope="col">{head[1]}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map(([a, b]) => (
                    <TableRow key={a}>
                        <TableCell>{a}</TableCell>
                        <TableCell>{b}</TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

function Sub({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-1">
            <h3 className="font-semibold">{title}</h3>
            {children}
        </div>
    );
}

const CRITERIA: [string, string[]][] = [
    [
        'Fachliche Kompetenzen',
        [
            'Leistungen in den einzelnen Fachbereichen;',
            'Erreichen der Lernziele;',
            'Anwendung erworbener Kenntnisse;',
            'Verständnis von Zusammenhängen;',
            'Problemlösungsfähigkeit;',
            'Individuelle Lernfortschritte.',
        ],
    ],
    [
        'Kognitive Fähigkeiten',
        [
            'Auffassungsvermögen;',
            'Abstraktionsfähigkeit;',
            'Vernetztes Denken;',
            'Transfer von Wissen;',
            'Umgang mit komplexeren Aufgaben.',
        ],
    ],
    [
        'Arbeitsverhalten',
        [
            'Selbstständigkeit;',
            'Zuverlässigkeit;',
            'Sorgfalt;',
            'Konzentrationsfähigkeit;',
            'Ausdauer;',
            'Organisation der eigenen Arbeit.',
        ],
    ],
    [
        'Lernverhalten',
        [
            'Lernbereitschaft;',
            'Lernstrategien;',
            'Umgang mit Herausforderungen;',
            'Umgang mit Rückmeldungen;',
            'Reflexion des eigenen Lernens;',
            'Entwicklung der Lernkompetenzen.',
        ],
    ],
    [
        'Sozialverhalten',
        [
            'Zusammenarbeit mit anderen;',
            'Kommunikationsfähigkeit;',
            'Umgang mit Konflikten;',
            'Verantwortungsbewusstsein;',
            'Verhalten innerhalb der Lerngruppe.',
        ],
    ],
    [
        'Persönliche Entwicklung',
        [
            'Entwicklungsstand;',
            'Individuelle Begabungen;',
            'Interessen und Neigungen;',
            'Entwicklungspotenzial;',
            'Besondere Lernvoraussetzungen;',
            'Mehrsprachigkeit;',
            'Besondere pädagogische Bedürfnisse;',
            'Bisherige Förderung.',
        ],
    ],
];

function websiteHref(website: string): string {
    return /^https?:\/\//i.test(website) ? website : `https://${website}`;
}

export default function TeacherGuide({
    school,
    guideUrl = null,
}: {
    school: SchoolContact;
    /** Leitfaden der Schule (#218, U54): nur https, sonst null */
    guideUrl?: string | null;
}) {
    return (
        <>
            <InfoSection
                id="gesamtbeurteilung"
                title="Grundlagen der Gesamtbeurteilung"
            >
                <p>
                    Die Zuteilung in eine Abteilung der Sekundarschule erfolgt
                    aufgrund einer Gesamtbeurteilung. Diese berücksichtigt neben
                    den schulischen Leistungen auch die individuellen
                    Voraussetzungen, Fähigkeiten und die bisherige Entwicklung
                    der Schülerin oder des Schülers.
                </p>
                <div className="grid gap-4 sm:grid-cols-2">
                    {CRITERIA.map(([title, items]) => (
                        <Sub key={title} title={title}>
                            <Bullets items={items} />
                        </Sub>
                    ))}
                </div>
                <p>
                    Die Zuteilung darf nicht ausschliesslich aufgrund eines
                    berechneten Notendurchschnitts erfolgen. Entscheidend ist
                    eine begründete pädagogische Gesamtbeurteilung.
                </p>
                <p>
                    Spezielle Aufnahme- oder Übertrittsprüfungen für die
                    reguläre Zuteilung in die Sekundarschule sind nicht
                    zulässig.
                </p>
            </InfoSection>

            <InfoSection
                id="abteilungen"
                title="Zuteilung zu Abteilungen und Anforderungsstufen"
            >
                <p>
                    Im Kanton Zürich können Sekundarschulen zwei oder drei
                    Abteilungen führen.
                </p>
                <TwoColumns
                    label="Abteilungen"
                    head={['Abteilung', 'Anforderungen']}
                    rows={[
                        ['A', 'Höhere schulische Anforderungen'],
                        [
                            'B',
                            'Gegenüber der Abteilung A geringere Anforderungen',
                        ],
                        [
                            'C',
                            'Gegenüber der Abteilung B geringere Anforderungen, sofern diese Abteilung geführt wird',
                        ],
                    ]}
                />
                <p>
                    Je nach Schulmodell können einzelne Unterrichtsfächer
                    zusätzlich in unterschiedlichen Anforderungsstufen
                    unterrichtet werden.
                </p>
                <TwoColumns
                    label="Anforderungsstufen"
                    head={['Anforderungsstufe', 'Anforderungen']}
                    rows={[
                        ['I', 'Höchste Anforderungen'],
                        ['II', 'Mittlere Anforderungen'],
                        ['III', 'Grundlegende Anforderungen'],
                    ]}
                />
                <p>
                    Die Zuteilung zu einer Abteilung basiert auf der
                    Gesamtbeurteilung. Die Zuteilung zu einer Anforderungsstufe
                    richtet sich nach den Gesamtleistungen im entsprechenden
                    Fach. Massgebend ist das Schulmodell der aufnehmenden
                    Sekundarschule.
                </p>
                <p>
                    Die erstmalige Zuteilung ist nicht endgültig für die gesamte
                    Sekundarschulzeit. Bei entsprechender Entwicklung sind
                    spätere Wechsel möglich.
                </p>
            </InfoSection>

            <InfoSection
                id="gespraeche"
                title="Vorbereitung der Übertrittsgespräche"
            >
                <p>
                    Für ein konstruktives Übertrittsgespräch empfiehlt sich eine
                    strukturierte Vorbereitung.
                </p>
                <Sub title="Vor dem Gespräch">
                    <Bullets
                        items={[
                            'Relevante Beobachtungen und Beurteilungen zusammenstellen;',
                            'Leistungsentwicklung nachvollziehbar dokumentieren;',
                            'Rückmeldungen weiterer Lehrpersonen einholen, sofern erforderlich;',
                            'Individuelle Stärken und Herausforderungen erfassen;',
                            'Zuteilungsempfehlung vorbereiten und begründen;',
                            'Besonderen Unterstützungsbedarf berücksichtigen;',
                            'Erforderliche Formulare vorbereiten;',
                            'Bei Bedarf eine Übersetzung organisieren.',
                        ]}
                    />
                </Sub>
                <Sub title="Während des Gesprächs">
                    <Bullets
                        items={[
                            'Ziel und Ablauf des Gesprächs erläutern;',
                            'Stärken der Schülerin oder des Schülers aufzeigen;',
                            'Schulische Leistungen und Entwicklung besprechen;',
                            'Zuteilungsempfehlung nachvollziehbar erläutern;',
                            'Sichtweise der Schülerin oder des Schülers berücksichtigen;',
                            'Anliegen der Eltern aufnehmen;',
                            'Offene Fragen klären;',
                            'Eine gemeinsame Entscheidung anstreben.',
                        ]}
                    />
                </Sub>
                <Sub title="Nach dem Gespräch">
                    <Bullets
                        items={[
                            'Ergebnis dokumentieren;',
                            'Vorgesehenes Zuteilungsformular ausfüllen;',
                            'Erforderliche Mitteilungen und Bestätigungen veranlassen;',
                            'Bei Uneinigkeit das weitere Verfahren einleiten;',
                            'Vereinbarte Massnahmen und offene Aufgaben nachführen.',
                        ]}
                    />
                </Sub>
            </InfoSection>

            <InfoSection id="uneinigkeit" title="Vorgehen bei Uneinigkeit">
                <p>
                    Unterschiedliche Einschätzungen zwischen Eltern und
                    Lehrpersonen können Bestandteil des Übertrittsverfahrens
                    sein. Ziel bleibt eine sachliche und lösungsorientierte
                    Entscheidungsfindung im Interesse der Schülerin oder des
                    Schülers.
                </p>
                <p>
                    Für das zweite Übertrittsgespräch sollten insbesondere
                    folgende Grundlagen vorbereitet werden:
                </p>
                <Bullets
                    items={[
                        'Pädagogische Gesamtbeurteilung;',
                        'Begründung der Zuteilungsempfehlung;',
                        'Dokumentation des ersten Übertrittsgesprächs;',
                        'Anliegen und Argumente der Eltern;',
                        'Relevante Leistungsnachweise;',
                        'Informationen zu bisherigen Fördermassnahmen;',
                        'Entscheidungsrelevante Einschätzungen weiterer Fachpersonen.',
                    ]}
                />
                <p>
                    Bei weiterhin bestehender Uneinigkeit erfolgt die
                    Überweisung durch die Schulleitung der Primarschule.
                </p>
                <Sub title="Grundsätze für alle Gespräche">
                    <Bullets
                        items={[
                            'Den Eltern werden weder Klassen- noch Prüfungsschnitte bekannt gegeben, weder mündlich noch schriftlich; Zeugnisnoten dürfen genannt werden.',
                            'Im Mittelpunkt steht die Gesamtbeurteilung des Kindes, nicht ein Schnitt.',
                            'Überfachliche Kompetenzen allein sind kein Massstab für die Zuteilung.',
                            'Ist die Beziehung zu den Eltern schwierig, nimmt die Schulleitung schon am ersten Gespräch teil.',
                        ]}
                    />
                </Sub>
                <Sub title="Rollen im zweiten Gespräch">
                    <TwoColumns
                        label="Rollen im zweiten Gespräch"
                        head={['Person', 'Aufgabe']}
                        rows={[
                            [
                                'Klassenlehrperson',
                                'Führt den Fall und moderiert: begrüsst, stellt die Sicht der Primarschule und die Empfehlung dar, fasst am Schluss zusammen.',
                            ],
                            [
                                'Schulleitung der Primarschule',
                                'Begrüsst und verabschiedet, vermittelt, klärt rechtliche Fragen und stärkt der Klassenlehrperson den Rücken; bricht das Gespräch bei anhaltender Uneinigkeit ab und erläutert den weiteren Weg.',
                            ],
                            [
                                'Lehrperson der Sekundarschule',
                                'Ergänzt mit Beispielen aus dem Alltag der Sekundarschule, zeigt Chancen und Anschlusslösungen aller Abteilungen auf und betont die Durchlässigkeit des Bildungssystems.',
                            ],
                        ]}
                    />
                    <p>
                        Die Lehrperson der Sekundarschule unterrichtet das Kind
                        nach den Sommerferien nicht.
                    </p>
                </Sub>
                <Sub title="Checkliste zweites Gespräch">
                    <Bullets
                        items={[
                            'Nach einem Gespräch ohne Einigung sofort die eigene Schulleitung informieren und die Erklärung «nicht einverstanden» im Formular erfassen, auf Wunsch mit der Abteilung, welche die Eltern wünschen;',
                            'Haltung und Ziel mit der Schulleitung abstimmen;',
                            'Die Sekundarschule teilt eine Lehrperson zu; Sie erhalten deren dienstliche Adresse per Mail;',
                            'Vorgespräch mit der Lehrperson der Sekundarschule: Gesamtbeurteilung und Zeugnis persönlich oder über die dienstliche Adresse übergeben, nie über private Mail; mögliche Termine suchen;',
                            'Termine mit der Schulleitung klären, die Eltern einladen und den festgelegten Termin auf der Seite des Kindes eintragen; die Lehrperson der Sekundarschule erhält dann eine Mitteilung, Schulleitung und Eltern informieren Sie selbst;',
                            'Geeignete Unterlagen für das Gespräch vorbereiten;',
                            'Im Gespräch: Begrüssung und Ablauf, Sicht der Primarschule, Sicht der Eltern, Ergänzung durch die Lehrperson der Sekundarschule, erneut die Eltern, Schulleitung, Abschluss;',
                            'Alle Beteiligten unterschreiben den Zuteilungsentscheid 2, auch vor Ort am Gerät. Können die Eltern nicht sofort unterschreiben, geht es später auf Papier.',
                        ]}
                    />
                </Sub>
                {guideUrl ? (
                    <p>
                        Ausführlich beschreibt es der{' '}
                        <a
                            href={guideUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            referrerPolicy="no-referrer"
                            className={external}
                        >
                            Leitfaden der Schule für Gespräche ohne Einigung
                            <span className="sr-only">
                                {' '}
                                (öffnet in neuem Fenster)
                            </span>
                        </a>
                        .
                    </p>
                ) : null}
                <Alert variant="warning" title="Gesetzliche Frist: 30. April">
                    Gemäss § 34 Abs. 2 der Volksschulverordnung müssen
                    ordentliche Schullaufbahnentscheide bis Ende April getroffen
                    oder bei Uneinigkeit durch die Schulleitung der zuständigen
                    Schulpflege zur Entscheidung überwiesen werden.
                </Alert>
            </InfoSection>

            <InfoSection
                id="beduerfnisse"
                title="Schülerinnen und Schüler mit besonderen pädagogischen Bedürfnissen"
            >
                <p>
                    Bei Schülerinnen und Schülern mit besonderem Förder- oder
                    Unterstützungsbedarf ist eine frühzeitige Zusammenarbeit
                    zwischen Primarschule und Sekundarschule besonders wichtig.
                    Dies betrifft unter anderem:
                </p>
                <Bullets
                    items={[
                        'Integrative Förderung (IF);',
                        'Deutsch als Zweitsprache (DaZ);',
                        'Begabungs- und Begabtenförderung;',
                        'Angepasste Lernziele;',
                        'Nachteilsausgleich;',
                        'Integrierte Sonderschulung (ISR / ISS);',
                        'Externe Sonderschulung;',
                        'Körperliche oder sensorische Beeinträchtigungen;',
                        'Besondere sozial-emotionale Bedürfnisse.',
                    ]}
                />
                <p>
                    Bestehende Massnahmen und der zukünftige
                    Unterstützungsbedarf sollen frühzeitig mit den zuständigen
                    Fachpersonen der Sekundarschule besprochen werden. Die
                    Weiterführung bestehender Massnahmen ist nach den dafür
                    geltenden Verfahren zu klären.
                </p>
            </InfoSection>

            <InfoSection id="uebergabe" title="Pädagogische Übergabe">
                <p>
                    Die pädagogische Übergabe unterstützt die aufnehmenden
                    Lehrpersonen bei der Vorbereitung des Unterrichts und der
                    individuellen Förderung. Je nach Situation können folgende
                    Informationen relevant sein:
                </p>
                <TwoColumns
                    label="Pädagogische Übergabe"
                    head={['Bereich', 'Mögliche Informationen']}
                    rows={[
                        [
                            'Lernentwicklung',
                            'Individuelle Stärken und Lernfortschritte',
                        ],
                        [
                            'Fachliche Kompetenzen',
                            'Besondere Fähigkeiten und Herausforderungen',
                        ],
                        [
                            'Überfachliche Kompetenzen',
                            'Arbeits-, Lern- und Sozialverhalten',
                        ],
                        [
                            'Förderung',
                            'Bisherige Fördermassnahmen und deren Wirkung',
                        ],
                        ['Lernziele', 'Bestehende individuelle Lernziele'],
                        [
                            'Nachteilsausgleich',
                            'Relevante vereinbarte Massnahmen',
                        ],
                        [
                            'Hilfsmittel',
                            'Benötigte schulische oder technische Hilfsmittel',
                        ],
                        [
                            'Empfehlungen',
                            'Hinweise für die weitere pädagogische Begleitung',
                        ],
                    ]}
                />
                <p>
                    Die Übergabe soll ressourcenorientiert erfolgen. Neben
                    bestehenden Herausforderungen sind insbesondere die
                    Fähigkeiten, Stärken und Entwicklungsmöglichkeiten der
                    Schülerinnen und Schüler aufzuzeigen. Es werden
                    ausschliesslich diejenigen Informationen weitergegeben, die
                    für die zukünftige Beschulung erforderlich sind.
                </p>
            </InfoSection>

            <InfoSection id="gymnasium" title="Übertritt ins Langgymnasium">
                <p>
                    Schülerinnen und Schüler können nach der 6. Primarklasse
                    auch in ein Langgymnasium übertreten, sofern sie die
                    Aufnahmebedingungen erfüllen. Informieren Sie interessierte
                    Schülerinnen und Schüler sowie deren Eltern frühzeitig über:
                </p>
                <Bullets
                    items={[
                        'Aufnahmebedingungen;',
                        'Anmeldefristen;',
                        'Zentrale Aufnahmeprüfung (ZAP);',
                        'Vorbereitungsmöglichkeiten;',
                        'Anforderungen der Mittelschulen;',
                        'Alternative Bildungswege.',
                    ]}
                />
                <p>
                    Auch bei einer geplanten Gymnasialaufnahme soll das reguläre
                    Sekundarschulübertrittsverfahren vorbereitet werden, damit
                    bei einer nicht bestandenen Aufnahmeprüfung ein geregelter
                    Übertritt möglich ist.
                </p>
                <p>
                    <a
                        href="https://www.zh.ch/de/bildung/schulen/maturitaetsschule/zentrale-aufnahmepruefung.html"
                        target="_blank"
                        rel="noopener noreferrer"
                        className={external}
                    >
                        Informationen zur Zentralen Aufnahmeprüfung
                        <span className="sr-only">
                            {' '}
                            (öffnet in neuem Fenster)
                        </span>
                    </a>
                </p>
            </InfoSection>

            <InfoSection id="termine" title="Termine und Fristen">
                <TwoColumns
                    label="Termine und Fristen"
                    head={['Aufgabe', 'Zeitraum']}
                    rows={[
                        [
                            'Information der Eltern und Lernenden',
                            'Erstes Quartal',
                        ],
                        [
                            'Vorbereitung der Gesamtbeurteilung',
                            'Während der 6. Primarklasse',
                        ],
                        ['Standortgespräche', 'Bis Mitte Februar'],
                        ['Zuteilungsempfehlung', 'Bis Mitte März'],
                        ['Erste Übertrittsgespräche', 'Bis Ende März'],
                        ['Zweite Übertrittsgespräche', 'April'],
                        ['Ordentliche Zuteilungsentscheide', 'Bis 30. April'],
                        ['Überweisung strittiger Fälle', 'Bis 30. April'],
                        ['Entscheide der Schulpflege', 'Mai / Juni'],
                        ['Pädagogische Übergabe', 'Vor den Sommerferien'],
                        ['Eintritt in die Sekundarschule', 'August'],
                    ]}
                />
                <p className="text-sm text-muted-foreground">
                    Mit Ausnahme der gesetzlichen Frist Ende April handelt es
                    sich bei den Gesprächsterminen um den zeitlichen Ablauf
                    gemäss den Empfehlungen des Volksschulamts beziehungsweise
                    um organisatorische Richtwerte. Die konkreten Termine für
                    die Zusammenarbeit mit der Sekundarschule werden für jedes
                    Übertrittsjahr kommuniziert.
                </p>
            </InfoSection>

            <InfoSection id="formulare" title="Formulare und Arbeitshilfen">
                <p>
                    Das Volksschulamt des Kantons Zürich stellt folgende
                    Dokumente zur Verfügung:
                </p>
                <Bullets
                    items={[
                        'Zuteilungsentscheid 1 – Übertritt Primarstufe–Sekundarstufe;',
                        'Zuteilungsentscheid 2 – Übertritt Primarstufe–Sekundarstufe;',
                        'Schülerüberweisung / Adressänderung;',
                        'Broschüre «Beurteilung und Schullaufbahnentscheide»;',
                        'Broschüre «Von der Primarschule in die Sekundarschule»;',
                        'Übersicht über schulische Elterngespräche;',
                        'Informationen zur kompetenzorientierten Beurteilung;',
                        'Elterninformationen in verschiedenen Sprachen.',
                    ]}
                />
                <p>
                    In Registry füllen Sie ZE1, ZE2 und das Übertrittsformular
                    online aus; die PDFs entstehen daraus.
                </p>
                <p>
                    <a
                        href="https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-schulinfo-unterricht/schulinfo-beurteilung-zeugnis.html"
                        target="_blank"
                        rel="noopener noreferrer"
                        className={external}
                    >
                        Offizielle Formulare und Arbeitshilfen des
                        Volksschulamts
                        <span className="sr-only">
                            {' '}
                            (öffnet in neuem Fenster)
                        </span>
                    </a>
                </p>
            </InfoSection>

            <InfoSection
                id="datenschutz"
                title="Datenschutz und Vertraulichkeit"
            >
                <p>
                    Bei der Bearbeitung und Übermittlung von Schülerdaten sind
                    die geltenden datenschutzrechtlichen Vorgaben einzuhalten.
                    Bitte beachten Sie insbesondere:
                </p>
                <Bullets
                    items={[
                        'Übermitteln Sie nur erforderliche Informationen.',
                        'Verwenden Sie ausschliesslich die vorgesehenen sicheren Übermittlungswege.',
                        'Stellen Sie sicher, dass vertrauliche Informationen nur berechtigten Personen zugänglich sind.',
                        'Unterscheiden Sie zwischen dokumentierten Beobachtungen und persönlichen Einschätzungen.',
                        'Vermeiden Sie nicht erforderliche oder pauschalisierende Aussagen.',
                        'Behandeln Sie sonderpädagogische Informationen besonders vertraulich.',
                    ]}
                />
                <p>
                    Personenbezogene Daten dürfen nicht über ungeschützte
                    öffentliche Bereiche übermittelt werden.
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
                            Volksschulgesetz (VSG)
                        </a>
                        , insbesondere §§ 31 und 32;
                    </li>
                    <li>
                        <a
                            href={VSV_URL}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={external}
                        >
                            Volksschulverordnung (VSV)
                        </a>
                        , insbesondere §§ 33, 34 und 39;
                    </li>
                    <li>
                        <a
                            href={IDG_URL}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={external}
                        >
                            Gesetz über die Information und den Datenschutz
                            (IDG)
                        </a>
                        ;
                    </li>
                    <li>Zürcher Lehrplan 21;</li>
                    <li>
                        Vorgaben und Empfehlungen des Volksschulamts des Kantons
                        Zürich.
                    </li>
                </ul>
            </InfoSection>

            <InfoSection id="kontakt" title="Kontakt und Zusammenarbeit">
                <p>
                    Bei Fragen zum Übertrittsverfahren, zur Organisation eines
                    zweiten Übertrittsgesprächs oder zur pädagogischen Übergabe
                    wenden Sie sich bitte an die zuständige Stelle der
                    Sekundarschule. Bei administrativen Fragen steht Ihnen die
                    Schulverwaltung zur Verfügung. Pädagogische Anliegen werden
                    mit der zuständigen Schulleitung beziehungsweise den
                    entsprechenden Fachpersonen koordiniert.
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
                    Wir danken Ihnen für die Zusammenarbeit und Ihr Engagement
                    bei der Vorbereitung der Schülerinnen und Schüler auf ihren
                    nächsten Lebensabschnitt.
                </p>
            </InfoSection>
        </>
    );
}
