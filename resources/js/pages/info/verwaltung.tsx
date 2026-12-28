import { Link } from '@inertiajs/react';
import {
    Accordion,
    Alert,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import LegalBasis from '@/components/legal-basis';
import TransitionFlow from '@/components/transition-flow';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/*
 * Info- und Prozessseite für die Schulverwaltung der Sekundarschule (#152): nur angemeldet mit Recht
 * transition_rounds.read. Inhalt nach Vorlage von Markus (08.12.2026), gekürzt: ohne Orts- und Schulnamen, ohne
 * Checkliste, Beispiel-Dashboard und Entwurfshinweis. «In Registry» verweist auf Schritte, die Registry schon abbildet.
 */

const bullets = 'list-disc space-y-1 pl-6';

function SimpleTable({
    label,
    head,
    rows,
}: {
    label: string;
    head: [string, string] | [string, string, string];
    rows: string[][];
}) {
    return (
        <Table scrollLabel={label}>
            <TableHeader>
                <TableRow>
                    {head.map((h) => (
                        <TableHead key={h} scope="col">
                            {h}
                        </TableHead>
                    ))}
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row[0]}>
                        {row.map((cell, i) => (
                            <TableCell key={i}>{cell}</TableCell>
                        ))}
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

type Step = {
    title: string;
    period: string;
    intro: string;
    tasks: string[];
    result: string;
    registry?: ReactNode;
    extra?: ReactNode;
};

const STEPS: Step[] = [
    {
        title: 'Übertrittsverfahren vorbereiten',
        period: 'August – Oktober',
        intro: 'Zu Beginn des Schuljahres wird das Übertrittsverfahren für das kommende Schuljahr vorbereitet und mit den abgebenden Primarschulen koordiniert.',
        tasks: [
            'Jahresplanung erstellen und aktualisieren.',
            'Beteiligte Primarschulen und Ansprechpersonen erfassen.',
            'Termine und Abgabefristen koordinieren.',
            'Informationsveranstaltungen koordinieren.',
            'Übertrittsformulare bereitstellen.',
            'Datenformate und Übermittlungswege festlegen.',
            'Zuständigkeiten und Stellvertretungen klären.',
            'Vorjahresprozess auswerten.',
        ],
        result: 'Abgestimmter Termin- und Ablaufplan.',
        registry:
            'Einschulung eröffnen mit Fristen, Abteilungen und Niveaus; Primarschulgemeinden und Vorlagen in der Administration.',
    },
    {
        title: 'Provisorische Schülerzahlen erheben',
        period: 'Oktober – Dezember',
        intro: 'Die abgebenden Primarschulen melden die voraussichtliche Anzahl der übertretenden Schülerinnen und Schüler.',
        tasks: [
            'Schülerzahlen bei den Primarschulen einholen.',
            'Rückmeldungen auf Vollständigkeit prüfen.',
            'Erwartete Zu- und Wegzüge berücksichtigen.',
            'Voraussichtliche Gymnasialübertritte erfassen.',
            'Bekannte Sonderschulungen berücksichtigen.',
            'Prognosen für die Klassen- und Ressourcenplanung erstellen.',
        ],
        result: 'Provisorische Schülerzahlen für das kommende Schuljahr.',
    },
    {
        title: 'Schülerstammdaten übernehmen',
        period: 'Dezember – Februar',
        intro: 'Die für die Aufnahme und Planung erforderlichen Schülerstammdaten werden von den abgebenden Primarschulen übernommen.',
        tasks: [
            'Schülerlisten entgegennehmen.',
            'Daten auf Vollständigkeit und Plausibilität prüfen.',
            'Dubletten identifizieren.',
            'Fehlende Informationen nachfordern.',
            'Schülerinnen und Schüler provisorisch in der Schuladministrationssoftware erfassen.',
            'Abgebende Primarschule zuordnen.',
            'Übertrittsdossier eröffnen.',
            'Änderungen der Stammdaten nachführen.',
        ],
        result: 'Vollständige provisorische Schülerstammdaten.',
        registry:
            'Schulverwaltungen der Primarschulgemeinden einladen, ihre Listen hochladen lassen oder selbst importieren (Excel/CSV mit Spaltenzuordnung und Vorschau).',
    },
    {
        title: 'Übertrittsverfahren begleiten',
        period: 'Februar – März',
        intro: 'Die Primarschulen führen Standort- und Übertrittsgespräche durch. Die Zuteilung zu einer Abteilung erfolgt aufgrund einer Gesamtbeurteilung.',
        tasks: [
            'Bearbeitungsstand bei den Primarschulen verfolgen.',
            'Anfragen der Primarschulen koordinieren.',
            'Rückmeldungen zu besonderen organisatorischen Bedürfnissen aufnehmen.',
            'Zuständige Sekundarlehrpersonen für allfällige zweite Übertrittsgespräche in Absprache mit der Schulleitung koordinieren.',
            'Offene Übertrittsfälle dokumentieren.',
        ],
        result: 'Übersicht über den Bearbeitungsstand aller Übertritte.',
        registry:
            'Klassenlehrpersonen erhalten einen persönlichen Link; der Stand je Klasse und Kind und der Assistent zeigen, was offen ist.',
    },
    {
        title: 'Zuteilungsentscheide entgegennehmen',
        period: 'März – April',
        intro: 'Die Primarschulen übermitteln die Ergebnisse der Übertrittsgespräche.',
        tasks: [
            'Zuteilungsentscheide entgegennehmen.',
            'Dokumente auf Vollständigkeit prüfen.',
            'Abteilung erfassen.',
            'Anforderungsstufen erfassen, sofern diese geführt werden.',
            'Einigkeit beziehungsweise Uneinigkeit dokumentieren.',
            'Fehlende Zuteilungsentscheide nachfordern.',
            'Eingegangene Entscheide den Schülerdossiers zuordnen.',
            'Fristen überwachen.',
        ],
        result: 'Übersicht aller vereinbarten und noch offenen Zuteilungen.',
        registry:
            'Formulare (Übertrittsformular, ZE1) kommen unterschrieben an (auf Papier mit Dokumentcode oder, wo eingeschaltet, digital) und werden in der Verwaltung geprüft.',
    },
    {
        title: 'Strittige Übertrittsfälle bearbeiten',
        period: 'April – Juni',
        intro: 'Kann beim ersten Übertrittsgespräch keine Einigung erzielt werden, findet ein zweites Gespräch statt. Daran nehmen zusätzlich die Schulleitung und eine Lehrperson der Sekundarstufe teil. Besteht weiterhin Uneinigkeit, werden die Akten der zuständigen Schulpflege der Sekundarstufe zur Entscheidung überwiesen.',
        tasks: [
            'Strittige Fälle separat erfassen.',
            'Eingang der Akten kontrollieren.',
            'Vollständigkeit der Entscheidungsgrundlagen prüfen.',
            'Fehlende Unterlagen nachfordern.',
            'Termine für Anhörungen koordinieren.',
            'Gewährung des rechtlichen Gehörs administrativ unterstützen.',
            'Geschäfte für die Schulpflege vorbereiten.',
            'Entscheide gemäss Vorgaben ausfertigen und versenden.',
            'Zustellung und Rechtsmittelfristen dokumentieren.',
            'Allfällige Rekursverfahren administrativ begleiten.',
            'Zuteilungsentscheid im Schülerdossier nachführen.',
        ],
        result: 'Dokumentierter Entscheid der zuständigen Schulpflege.',
        registry:
            'Zweite Gespräche planen (ZE2), Überweisung an die Schulpflege, Entscheid der Schulpflege und Rekurs festhalten.',
        extra: (
            <Alert
                variant="warning"
                title="30. April – gesetzliche Frist gemäss § 34 Abs. 2 VSV"
            >
                Die ordentlichen Schullaufbahnentscheide müssen bis Ende April
                getroffen oder bei Uneinigkeit durch die Schulleitung der
                zuständigen Schulpflege zur Entscheidung überwiesen worden sein.
            </Alert>
        ),
    },
    {
        title: 'Definitive Schülerzahlen ermitteln',
        period: 'Mai – Juni',
        intro: 'Nach Abschluss der regulären Übertrittsgespräche und unter Berücksichtigung weiterer Mutationen werden die Schülerzahlen konsolidiert.',
        tasks: [
            'Gymnasialübertritte abgleichen.',
            'Zu- und Wegzüge nachführen.',
            'Privatschulübertritte erfassen.',
            'Sonderschulungen berücksichtigen.',
            'Klassenwiederholungen berücksichtigen.',
            'Offene Behördenentscheide nachführen.',
            'Schülerzahlen nach Abteilung auswerten.',
            'Schülerzahlen nach Anforderungsstufe auswerten.',
            'Planungsgrundlagen für die Schulleitungen erstellen.',
        ],
        result: 'Konsolidierte Schülerzahlen mit transparent ausgewiesenen offenen Fällen.',
        registry:
            'Nicht eintretende Kinder (Gymnasium, Privatschule, Wegzug) erfassen; Zahlen nach Abteilung und Niveau in Übersicht und Statistik.',
    },
    {
        title: 'Schulhaus- und Klassenbildung koordinieren',
        period: 'Mai – Juni',
        intro: 'Auf Grundlage der Schülerzahlen und Zuteilungsentscheide erfolgt die organisatorische Einteilung durch die zuständigen Stellen.',
        tasks: [
            'Planungsgrundlagen bereitstellen.',
            'Wohnorte und Schulwege berücksichtigen, soweit dies zum Auftrag gehört.',
            'Besondere organisatorische Bedürfnisse weiterleiten.',
            'Schulhauszuteilungen erfassen.',
            'Klassenzuteilungen erfassen.',
            'Anforderungsstufen übernehmen.',
            'Klassenlisten erstellen.',
            'Änderungen und Freigaben dokumentieren.',
            'Klassenlisten mit den Schulleitungen abgleichen.',
        ],
        result: 'Freigegebene Schulhaus- und Klassenzuteilungen.',
        registry:
            'Schulhaus- und Klasseneinteilung in Registry (Schritte 7 und 8), Export für CMI und Escola.',
    },
    {
        title: 'Eltern und beteiligte Stellen informieren',
        period: 'Juni – Juli',
        intro: 'Die Eltern und die beteiligten Stellen werden über den bevorstehenden Schuleintritt informiert.',
        tasks: [
            'Schulhaus- und Klassenzuteilung mitteilen.',
            'Informationen zum ersten Schultag versenden.',
            'Besuchs- und Kennenlerntage koordinieren.',
            'Informationen zur Schulorganisation bereitstellen.',
            'Kontaktinformationen der zuständigen Stellen mitteilen.',
            'Informationen zu digitalen Geräten und Benutzerkonten bereitstellen.',
            'Rückfragen und Änderungsanträge bearbeiten.',
            'Abgebende Primarschulen über notwendige organisatorische Informationen orientieren.',
        ],
        result: 'Eltern und beteiligte Stellen verfügen über die notwendigen Informationen.',
    },
    {
        title: 'Schuleintritt vorbereiten',
        period: 'Juni – August',
        intro: 'Die administrativen und technischen Voraussetzungen für den Schuleintritt werden geschaffen.',
        tasks: [
            'Schülerdossiers vervollständigen.',
            'Schuladministrationssoftware aktualisieren.',
            'Klassenlisten bereitstellen.',
            'Pädagogische Übergabe koordinieren.',
            'Notwendige sonderpädagogische Informationen an berechtigte Stellen weiterleiten.',
            'Fördermassnahmen mit den zuständigen Stellen koordinieren.',
            'Informationen für das ICT-Onboarding bereitstellen.',
            'Ein- und Austrittsmutationen kontrollieren.',
            'Noch offene Pendenzen bearbeiten.',
        ],
        result: 'Administrative und technische Eintrittsbereitschaft.',
        registry:
            'Unterschriebene Formulare ins Schulverwaltungsprogramm übertragen (einzeln oder als Sammellauf); die Beilage «Fördermassnahmen» sehen nur berechtigte Rollen.',
        extra: (
            <div className="flex flex-col gap-1">
                <p className="font-semibold">
                    Aufgaben der Administration der Schule:
                </p>
                <ul className={bullets}>
                    <li>Benutzerkonten erstellen.</li>
                    <li>Gruppen und Berechtigungen zuweisen.</li>
                    <li>Microsoft-365-Konten und Lizenzen bereitstellen.</li>
                    <li>
                        Benutzer auf schulische Plattformen synchronisieren.
                    </li>
                    <li>ICT-Geräte vorbereiten und zuweisen.</li>
                    <li>Zugangsinformationen bereitstellen.</li>
                    <li>Technische Aufnahme überprüfen.</li>
                </ul>
            </div>
        ),
    },
    {
        title: 'Schuleintritt durchführen',
        period: 'August',
        intro: 'Die Schülerinnen und Schüler treten in die Sekundarschule ein.',
        tasks: [
            'Tatsächliche Eintritte kontrollieren.',
            'Nicht erschienene Schülerinnen und Schüler abklären.',
            'Kurzfristige Mutationen bearbeiten.',
            'Klassenlisten aktualisieren.',
            'Nachträgliche Eintritte koordinieren.',
            'Fehlende Unterlagen nachfordern.',
        ],
        result: 'Aktueller und kontrollierter Schülerbestand.',
        registry: 'Übernahme in die Schullaufbahn mit dem Eintritt.',
    },
    {
        title: 'Übertrittsverfahren abschliessen',
        period: 'August – September',
        intro: 'Nach dem Schuleintritt wird der Übertrittsprozess administrativ abgeschlossen.',
        tasks: [
            'Vollständigkeit aller Übertrittsdossiers kontrollieren.',
            'Offene Pendenzen abschliessen oder an Folgeprozesse übergeben.',
            'Schülerzahlen überprüfen.',
            'Entscheide und Dokumente gemäss Aktenplan ablegen.',
            'Nicht mehr benötigte Planungsdaten gemäss den geltenden Vorgaben entfernen.',
            'Prozess auswerten.',
            'Verbesserungspotenziale für das Folgejahr dokumentieren.',
        ],
        result: 'Abgeschlossener und nachvollziehbarer Übertrittsprozess.',
        registry: 'Einschulung abschliessen.',
    },
];

const SOURCES: { title: string; href: string; publisher: string }[] = [
    {
        title: 'Sekundarschule – Planungshinweise für Schulen',
        href: 'https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-organisation/schulstufen-uebergaenge/sekundarschule-planungshinweise-fuer-schulen.html',
        publisher: 'Volksschulamt',
    },
    {
        title: 'Beurteilung und Schullaufbahnentscheide (PDF)',
        href: 'https://www.zh.ch/content/dam/zhweb/bilder-dokumente/themen/bildung/informationen-fuer-schulen/informationen-fuer-die-volksschule/unterricht/beurteilung-und-zeugnis/beurteilung_schullaufbahnentscheide.pdf',
        publisher: 'Volksschulamt',
    },
    {
        title: 'Beurteilung, Zeugnisse und Übertrittsformulare',
        href: 'https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-schulinfo-unterricht/schulinfo-beurteilung-zeugnis.html',
        publisher: 'Volksschulamt',
    },
    {
        title: 'Datenschutz und Archivierung',
        href: 'https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-organisation/volksschule-datenschutz-archivierung.html',
        publisher: 'Volksschulamt',
    },
    {
        title: 'Zentrale Aufnahmeprüfung',
        href: 'https://www.zh.ch/de/bildung/schulen/maturitaetsschule/zentrale-aufnahmepruefung.html',
        publisher: 'Bildungsdirektion',
    },
];

export default function InfoVerwaltung() {
    return (
        <InfoLayout
            title="Übertritt Primarschule – Sekundarschule"
            lead="Interne Informations- und Prozessseite für die Schulverwaltung der Sekundarschule: wiederkehrender Jahresprozess von August bis August des Folgejahres."
        >
            <InfoSection id="zweck" title="Ziel und Zweck">
                <p>
                    Der Übertritt von der Primarschule in die Sekundarschule ist
                    ein jährlich wiederkehrender, schulübergreifender Prozess.
                    Er umfasst die pädagogische Beurteilung, die Zuteilung zu
                    einer Abteilung und gegebenenfalls zu Anforderungsstufen
                    sowie die administrative und organisatorische Aufnahme der
                    Schülerinnen und Schüler.
                </p>
                <p>
                    Die Schulverwaltung der Sekundarschule koordiniert die
                    administrativen Aufgaben aufseiten der aufnehmenden Schule
                    und stellt sicher, dass die erforderlichen Informationen,
                    Unterlagen und Entscheidungen rechtzeitig vorliegen.
                </p>
                <p>
                    Ziel ist es, einen vollständigen, nachvollziehbaren und
                    datenschutzkonformen Übertritt aller Schülerinnen und
                    Schüler sicherzustellen. Registry unterstützt die Schritte
                    mit dem Hinweis «In Registry»; der Assistent in der{' '}
                    <Link
                        href="/verwaltung/einschulungen"
                        className="underline"
                    >
                        Verwaltung
                    </Link>{' '}
                    führt durch sie.
                </p>
            </InfoSection>

            <InfoSection id="recht" title="Rechtliche Grundlagen">
                <p>
                    Die wesentlichen Vorgaben für den Übertritt ergeben sich aus
                    § 32 des Volksschulgesetzes (VSG) sowie den §§ 33, 34 und 39
                    der Volksschulverordnung (VSV).
                </p>
                <LegalBasis withAdministration />
            </InfoSection>

            <InfoSection id="beteiligte" title="Beteiligte Stellen">
                <SimpleTable
                    label="Beteiligte Stellen"
                    head={['Beteiligte Stelle', 'Aufgaben und Verantwortung']}
                    rows={[
                        [
                            'Schulverwaltung Primarschule',
                            'Bereitstellung und Übermittlung der erforderlichen Schülerdaten',
                        ],
                        [
                            'Klassenlehrperson Primarschule',
                            'Gesamtbeurteilung, Übertrittsempfehlung und Elterngespräche',
                        ],
                        [
                            'Schulleitung Primarschule',
                            'Koordination des pädagogischen Verfahrens und Überweisung strittiger Fälle',
                        ],
                        [
                            'Schulverwaltung Sekundarschule',
                            'Administrative Aufnahme, Koordination, Fristenkontrolle und Datenverwaltung',
                        ],
                        [
                            'Schulleitung Sekundarschule',
                            'Schulorganisation, Klassenplanung und pädagogische Koordination',
                        ],
                        [
                            'Lehrpersonen Sekundarschule',
                            'Mitwirkung bei zweiten Übertrittsgesprächen',
                        ],
                        [
                            'Schulpflege Sekundarschule',
                            'Entscheid bei Uneinigkeit',
                        ],
                        [
                            'Eltern / Erziehungsberechtigte',
                            'Mitwirkung am Übertrittsentscheid',
                        ],
                        [
                            'Schülerinnen und Schüler',
                            'Mitwirkung an den Gesprächen',
                        ],
                        [
                            'Sonderpädagogische Fachpersonen',
                            'Abklärung und Koordination des Förderbedarfs',
                        ],
                        [
                            'Schulpsychologischer Dienst',
                            'Fachliche Abklärungen bei Bedarf',
                        ],
                        [
                            'Administration der Schule',
                            'Technische Aufnahme und Bereitstellung der digitalen Arbeitsumgebung',
                        ],
                    ]}
                />
                <p className="text-sm text-muted-foreground">
                    Die administrativen Zuständigkeiten sind als
                    Organisationsvorschlag zu verstehen und mit den lokalen
                    Kompetenzregelungen abzugleichen.
                </p>
            </InfoSection>

            <InfoSection id="entscheid" title="Ablauf des Entscheids">
                <TransitionFlow />
            </InfoSection>

            <InfoSection id="prozess" title="Prozessschritte">
                <p>
                    Zwölf Schritte im Jahreszyklus. Öffnen Sie einen Schritt für
                    die Aufgaben der Schulverwaltung.
                </p>
                <Accordion
                    multiple
                    level={3}
                    items={STEPS.map((step, index) => ({
                        id: `schritt-${index + 1}`,
                        title: `${index + 1}. ${step.title} · ${step.period}`,
                        content: (
                            <div className="flex flex-col gap-3">
                                <p>{step.intro}</p>
                                <div className="flex flex-col gap-1">
                                    <p className="font-semibold">
                                        Aufgaben der Schulverwaltung:
                                    </p>
                                    <ul className={bullets}>
                                        {step.tasks.map((task) => (
                                            <li key={task}>{task}</li>
                                        ))}
                                    </ul>
                                </div>
                                {step.extra}
                                <p>
                                    <span className="font-semibold">
                                        Ergebnis:
                                    </span>{' '}
                                    {step.result}
                                </p>
                                {step.registry ? (
                                    <p className="rounded-md bg-info-soft p-3 text-sm">
                                        <span className="font-semibold">
                                            In Registry:
                                        </span>{' '}
                                        {step.registry}
                                    </p>
                                ) : null}
                            </div>
                        ),
                    }))}
                />
            </InfoSection>

            <InfoSection
                id="meilensteine"
                title="Jahresplanung und Meilensteine"
            >
                <SimpleTable
                    label="Meilensteine"
                    head={['Meilenstein', 'Termin', 'Verbindlichkeit']}
                    rows={[
                        [
                            'Elterninformation',
                            '1. oder 2. Quartal',
                            'VSA-Zeitplan',
                        ],
                        ['Standortgespräch', 'Mitte Februar', 'VSA-Zeitplan'],
                        [
                            'Erstes Übertrittsgespräch',
                            'Bis Ende März',
                            'VSA-Zeitplan',
                        ],
                        ['Zweites Übertrittsgespräch', 'April', 'VSA-Zeitplan'],
                        [
                            'Ordentliche Zuteilungsentscheide',
                            '30. April',
                            'Gesetzliche Frist',
                        ],
                        [
                            'Überweisung strittiger Fälle',
                            '30. April',
                            'Gesetzliche Frist',
                        ],
                        [
                            'Entscheid der Schulpflege',
                            'Mai / Juni',
                            'VSA-Zeitplan',
                        ],
                        [
                            'Definitive Klassenplanung',
                            'Juni',
                            'Interne Planung',
                        ],
                        [
                            'Information Klassenzuteilung',
                            'Juni / Juli',
                            'Interne Planung',
                        ],
                        ['Schuleintritt', 'August', 'Schuljahresbeginn'],
                        ['Prozessabschluss', 'September', 'Interne Planung'],
                    ]}
                />
                <p className="text-sm text-muted-foreground">
                    Der kantonale Zeitplan ist in der VSA-Publikation
                    «Beurteilung und Schullaufbahnentscheide» auf Seite 14
                    beschrieben.
                </p>
            </InfoSection>

            <InfoSection id="daten" title="Erforderliche Daten">
                <p>
                    Die Datenkategorien bilden einen möglichen Datenkatalog für
                    das administrative Übertrittsverfahren. Welche Felder
                    tatsächlich erhoben und übermittelt werden dürfen, ist
                    anhand des konkreten Verwendungszwecks und der
                    Rechtsgrundlagen festzulegen. Registry bearbeitet davon nur,
                    was für den Übertritt nötig ist.
                </p>
                <SimpleTable
                    label="Erforderliche Daten"
                    head={['Datenkategorie', 'Mögliche Inhalte']}
                    rows={[
                        ['Personalien', 'Name, Vorname, Geburtsdatum'],
                        [
                            'Identifikation',
                            'Schüler-ID, erforderliche Identifikatoren',
                        ],
                        ['Wohnadresse', 'Strasse, Hausnummer, PLZ, Ort'],
                        ['Erziehungsberechtigte', 'Namen, Kontaktdaten'],
                        [
                            'Gesetzliche Vertretung',
                            'Sorgerecht, Vertretungsregelungen, relevante Einschränkungen',
                        ],
                        [
                            'Bisherige Schule',
                            'Schulgemeinde, Schulhaus, Klasse',
                        ],
                        [
                            'Bisherige Lehrperson',
                            'Name, dienstliche Kontaktdaten',
                        ],
                        ['Übertritt', 'Eintrittsdatum, Übertrittsart'],
                        ['Zuteilung', 'Abteilung, Anforderungsstufen'],
                        [
                            'Zuteilungsentscheid',
                            'Datum, Entscheidstatus, erforderliche Dokumente',
                        ],
                        [
                            'Weiterführende Schule',
                            'Gymnasium, Privatschule oder andere Schule',
                        ],
                        ['Schulorganisation', 'Neues Schulhaus, neue Klasse'],
                        [
                            'Sonderpädagogik',
                            'Erforderliche Fördermassnahmen und Unterstützungsbedarf',
                        ],
                        [
                            'Nachteilsausgleich',
                            'Relevante bestehende Massnahmen',
                        ],
                        [
                            'Administration',
                            'Bearbeitungsstatus, Pendenzen, Zuständigkeiten',
                        ],
                    ]}
                />
            </InfoSection>

            <InfoSection id="formulare" title="Dokumente und Formulare">
                <SimpleTable
                    label="Dokumente und Formulare"
                    head={['Dokument', 'Zweck', 'Herkunft']}
                    rows={[
                        [
                            'Zuteilungsentscheid 1',
                            'Regulärer Übertritt bei Einigkeit',
                            'VSA-Formular',
                        ],
                        [
                            'Zuteilungsentscheid 2',
                            'Weiterführendes Verfahren bei Uneinigkeit',
                            'VSA-Formular',
                        ],
                        [
                            'Schülerüberweisung',
                            'Administrative Überweisung oder Adressänderung',
                            'VSA-Formular',
                        ],
                        [
                            'Provisorische Schülerliste',
                            'Grundlage für die Ressourcen- und Klassenplanung',
                            'Lokal',
                        ],
                        [
                            'Definitive Schülerliste',
                            'Konsolidierter Schülerbestand',
                            'Lokal',
                        ],
                        [
                            'Übertrittsdossier',
                            'Relevante Entscheide, Unterlagen und Bearbeitungsstand',
                            'Lokal',
                        ],
                        [
                            'Behördenentscheid',
                            'Entscheid der Schulpflege bei Uneinigkeit',
                            'Lokal',
                        ],
                        [
                            'Klassenzuteilung',
                            'Organisatorische Zuteilung zur Sekundarschule',
                            'Lokal',
                        ],
                        [
                            'Pädagogische Übergabe',
                            'Erforderliche Informationen für die Weiterführung der Förderung',
                            'Lokal',
                        ],
                        [
                            'Eintrittsinformation',
                            'Informationen für Eltern und Schülerinnen und Schüler',
                            'Lokal',
                        ],
                    ]}
                />
                <p className="text-sm text-muted-foreground">
                    Das VSA stellt die beiden Zuteilungsformulare sowie das
                    Formular zur Schülerüberweisung offiziell zur Verfügung.
                    ZE1, ZE2 und das Übertrittsformular erzeugt Registry als
                    PDF.
                </p>
            </InfoSection>

            <InfoSection id="sonderfaelle" title="Sonderfälle und Abweichungen">
                <SimpleTable
                    label="Sonderfälle"
                    head={['Sonderfall', 'Administrative Massnahme']}
                    rows={[
                        [
                            'Uneinigkeit beim ersten Gespräch',
                            'Zweites Übertrittsgespräch koordinieren',
                        ],
                        [
                            'Uneinigkeit beim zweiten Gespräch',
                            'Behördenverfahren eröffnen',
                        ],
                        [
                            'Rekurs gegen Zuteilungsentscheid',
                            'Rechtsmittelverfahren dokumentieren',
                        ],
                        [
                            'Gymnasialübertritt',
                            'Regulären Sekundarschuleintritt entsprechend mutieren',
                        ],
                        [
                            'Nicht bestandene Gymnasialprüfung',
                            'Regulären Sekundarschulübertritt weiterführen',
                        ],
                        [
                            'Nicht bestandene gymnasiale Probezeit',
                            'Aufnahme im zweiten Semester vorbereiten',
                        ],
                        [
                            'Wegzug',
                            'Übertritt stornieren beziehungsweise weiterleiten',
                        ],
                        ['Zuzug', 'Zusätzliches Übertrittsdossier eröffnen'],
                        [
                            'Privatschulübertritt',
                            'Anderweitige Beschulung erfassen',
                        ],
                        [
                            'Wiederholung der 6. Primarklasse',
                            'Übertritt verschieben',
                        ],
                        [
                            'Integrative Förderung (IF)',
                            'Förderbedarf koordinieren',
                        ],
                        [
                            'Integrierte Sonderschulung (ISR / ISS)',
                            'Individuellen Übertritt koordinieren',
                        ],
                        [
                            'Externe Sonderschulung',
                            'Separates Zuweisungsverfahren berücksichtigen',
                        ],
                        [
                            'Nachteilsausgleich',
                            'Erforderliche Weiterführung abklären',
                        ],
                        ['Unvollständige Schülerdaten', 'Pendenz eröffnen'],
                        [
                            'Fehlender Zuteilungsentscheid',
                            'Zuständige Primarschule kontaktieren',
                        ],
                    ]}
                />
            </InfoSection>

            <InfoSection
                id="status"
                title="Statusmodell für die administrative Bearbeitung"
            >
                <p>
                    Ein einheitliches Statusmodell pro Schülerin oder Schüler:
                </p>
                <ol className="list-decimal space-y-1 pl-6">
                    <li>Übertritt angekündigt</li>
                    <li>Stammdaten angefordert</li>
                    <li>Stammdaten erhalten</li>
                    <li>Stammdaten geprüft</li>
                    <li>Zuteilungsentscheid ausstehend</li>
                    <li>
                        Zuteilungsentscheid erhalten: bei Einigkeit regulärer
                        Übertritt und Zuteilung bestätigt; bei Uneinigkeit
                        zweites Gespräch, bei Bedarf Behördenentscheid oder
                        Rechtsmittelverfahren
                    </li>
                    <li>Zuteilung administrativ erfasst</li>
                    <li>Schulhaus zugeteilt</li>
                    <li>Klasse zugeteilt</li>
                    <li>Eltern informiert</li>
                    <li>Eintritt vorbereitet</li>
                    <li>Eingetreten</li>
                    <li>Übertritt abgeschlossen</li>
                </ol>
                <p>
                    Zusätzliche Abschlussstatus können «Gymnasialübertritt»,
                    «Wegzug», «Privatschulübertritt», «Sonderschulung» und
                    «Übertritt verschoben» sein. Der Rechtsmittelstatus wird
                    unabhängig vom allgemeinen Bearbeitungsstatus geführt.
                </p>
            </InfoSection>

            <InfoSection
                id="datenschutz"
                title="Datenschutz und Informationssicherheit"
            >
                <p>
                    Die Übermittlung von Schülerdaten zwischen den
                    Primarschulgemeinden und der Sekundarschulgemeinde muss
                    unter Berücksichtigung der datenschutzrechtlichen Vorgaben
                    erfolgen. Dabei sind insbesondere folgende Grundsätze zu
                    beachten:
                </p>
                <ul className={bullets}>
                    <li>Rechtmässigkeit der Datenbearbeitung.</li>
                    <li>Zweckbindung und Verhältnismässigkeit.</li>
                    <li>Beschränkung auf erforderliche Daten.</li>
                    <li>Sichere und geschützte Datenübermittlung.</li>
                    <li>Rollenbasierte Zugriffsberechtigungen.</li>
                    <li>
                        Trennung administrativer und besonders schützenswerter
                        pädagogischer Informationen.
                    </li>
                    <li>Nachvollziehbarkeit von Änderungen und Entscheiden.</li>
                    <li>Geregelte Aufbewahrungs- und Löschfristen.</li>
                    <li>Ordnungsgemässe Archivierung.</li>
                    <li>
                        Kein unkontrollierter Zugriff durch andere
                        Schulgemeinden.
                    </li>
                </ul>
                <p>
                    Die vollständige Übermittlung sämtlicher Schülerakten ist
                    nicht automatisch erforderlich oder zulässig. Der notwendige
                    Umfang ist je nach Datenkategorie und Verwendungszweck zu
                    bestimmen.
                </p>
            </InfoSection>

            <InfoSection id="quellen" title="Offizielle Informationsquellen">
                <ul className={bullets}>
                    {SOURCES.map((source) => (
                        <li key={source.href}>
                            <a
                                href={source.href}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-link underline underline-offset-2"
                            >
                                {source.title}
                                <span className="sr-only">
                                    {' '}
                                    (öffnet in neuem Fenster)
                                </span>
                            </a>{' '}
                            <span className="text-muted-foreground">
                                · {source.publisher}
                            </span>
                        </li>
                    ))}
                </ul>
            </InfoSection>
        </InfoLayout>
    );
}
