import { cn } from '@eduksx/ui';
import ExternalLink from '@/components/external-link';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import { FOCUS_RING } from '@/lib/focus';
import { plainDate } from '@/lib/parent-portal';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Props = {
    school: SchoolContact;
    notice: {
        /** Fassung der Texte, `updated` als JJJJ-MM-TT */
        edition: { version: string; updated: string };
        groups: {
            title: string;
            items: {
                label: string;
                purpose: string;
                legal_basis: string;
                retention: string;
            }[];
        }[];
        /** Fristen für Klassenlehrpersonen und Protokoll aus der Konfiguration */
        staff: { teacher_months: number; log_days: number; log_years: number };
        /** Die Schule kann früher löschen */
        earlier: string;
        /** Bedeutung von «vorläufig» */
        provisional: string;
        /** Funktionsadresse; leer = Kontakt der Schule */
        contact: string;
        /** Eigener Datenschutzhinweis der Schule */
        school_url: string | null;
        /** Adresse des eingebundenen Glossary; null = nicht eingebunden */
        glossary: string | null;
    };
};

const link = cn('underline underline-offset-4', FOCUS_RING);
const list = 'list-disc space-y-2 pl-6';

/**
 * Datenschutzhinweise der Instanz (#397, W6) in Einfacher Sprache. Zwecke, Grundlagen und Fristen kommen vom Server
 * (`PrivacyNotice`), gleich wie in der Auskunft. Ändert eine Funktion eine Bearbeitung, wird diese Seite im selben
 * Pull Request nachgeführt.
 */
export default function Datenschutz({ school, notice }: Props) {
    const contact = notice.contact || school.email;

    return (
        <InfoLayout
            title="Datenschutz"
            lead="Welche Personendaten die Registry enthält, wozu, wie lange, und welche Rechte Sie haben."
        >
            <p className="text-sm text-muted-foreground">
                Version {notice.edition.version}, aktualisiert am{' '}
                {plainDate(notice.edition.updated)}
            </p>
            <InfoSection id="verantwortlich" title="Wer ist verantwortlich?">
                <p>Verantwortlich ist die Schule, die diese Registry führt:</p>
                {school.name !== '' ? (
                    <SchoolAddress school={school} />
                ) : (
                    <p>Die Schule hat ihren Kontakt noch nicht erfasst.</p>
                )}
                {notice.school_url !== null ? (
                    <p>
                        Die Schule hat dazu einen eigenen{' '}
                        <ExternalLink href={notice.school_url}>
                            Datenschutzhinweis
                        </ExternalLink>
                        .
                    </p>
                ) : null}
            </InfoSection>

            <InfoSection id="zweck" title="Wozu dient die Registry?">
                <p>
                    Die Registry unterstützt den Übertritt von der Primarschule
                    in die Sekundarschule. Die Schule teilt damit die Kinder zu,
                    plant Gespräche und bildet Klassen. Danach kann sie die
                    Schullaufbahn führen.
                </p>
                <p>
                    Werbung gibt es nicht. Die Schule verkauft keine Daten. Die
                    Registry entscheidet nie allein: Vorschläge zur Einteilung
                    prüft immer eine Person.
                </p>
            </InfoSection>

            <InfoSection id="daten" title="Welche Daten, wozu und wie lange?">
                <p>
                    Die Angaben kommen von der Primarschule, von den
                    Klassenlehrpersonen und von den Eltern. Nicht jede Schule
                    nutzt alle Teile.
                </p>
                <p>
                    {notice.earlier} {notice.provisional}
                </p>
                <p>
                    In Sicherungen können gelöschte Daten noch kurze Zeit
                    vorhanden sein.
                </p>
                {notice.groups.map((group) => (
                    <details
                        key={group.title}
                        className="rounded-md border border-border"
                    >
                        <summary
                            className={cn(
                                'min-h-11 cursor-pointer rounded-md px-4 py-3 font-medium',
                                FOCUS_RING,
                            )}
                        >
                            {group.title}
                        </summary>
                        <dl className="flex flex-col gap-4 px-4 pb-4">
                            {group.items.map((item) => (
                                <div key={item.label}>
                                    <dt className="font-medium">
                                        {item.label}
                                    </dt>
                                    <dd className="flex flex-col gap-1">
                                        <span>Wozu: {item.purpose}.</span>
                                        <span>
                                            Grundlage: {item.legal_basis}
                                        </span>
                                        <span>Wie lange: {item.retention}</span>
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </details>
                ))}
            </InfoSection>

            <InfoSection id="fachpersonen" title="Lehrpersonen und Konten">
                <ul className={list}>
                    <li>
                        Von Klassenlehrpersonen der Primarschule speichert die
                        Registry Name, dienstliche E-Mail-Adresse, Klasse und
                        Termine.
                    </li>
                    <li>
                        Wer ein Konto hat, ist mit Name, dienstlicher
                        E-Mail-Adresse, Rolle und Anmeldungen erfasst. Der
                        zweite Faktor schützt das Konto.
                    </li>
                    <li>
                        Ein Protokoll hält fest, wer wichtige Angaben geöffnet
                        oder geändert hat. Es dient der Sicherheit und dem
                        Nachweis.
                    </li>
                    <li>
                        Angaben zu Klassenlehrpersonen löscht die Registry
                        spätestens {notice.staff.teacher_months} Monate nach
                        Beginn der Sekundarschule. Läuft noch ein Verfahren,
                        löscht sie erst danach.
                    </li>
                    <li>
                        Einträge im Protokoll bleiben in der Regel{' '}
                        {notice.staff.log_days} Tage, solche zu Rollen und
                        Konten {notice.staff.log_years} Jahre. In besonderen
                        Fällen bleiben sie länger.
                    </li>
                    <li>
                        Wie lange ein Konto bleibt, hängt von seiner Art ab. Das
                        und die Angaben zu Ihrem Konto sagt Ihnen die Schule.
                    </li>
                </ul>
            </InfoSection>

            <InfoSection id="zugriff" title="Wer sieht die Daten?">
                <ul className={list}>
                    <li>
                        Klassenlehrpersonen sehen nur die Kinder ihrer Klasse.
                    </li>
                    <li>
                        Die Verwaltung der Primarschule sieht nur die Kinder
                        ihrer Schulgemeinde.
                    </li>
                    <li>
                        In der Sekundarschule bestimmt die Rolle, wer was sieht.
                        Sonderpädagogische Angaben sehen nur wenige Rollen, die
                        AHV-Nummer nur das Sekretariat. Bis zum Abschluss der
                        Klasse können sie auch die Klassenlehrperson und die
                        Schulgemeinde sehen, um sie zu kontrollieren.
                    </li>
                    <li>
                        Eltern sehen nur Angaben zum eigenen Kind, ihre eigenen
                        Angaben sowie Name und dienstliche E-Mail-Adresse der
                        Klassenlehrperson. Adresse, Telefon und Notfallkontakte
                        des Kindes sehen sie nur, wenn sie an der gleichen
                        Adresse wohnen. Name und E-Mail-Adresse der anderen
                        erziehungsberechtigten Person sehen sie, wenn beide an
                        der gleichen Adresse wohnen oder die andere Person es
                        freigibt. Wer als zweite Person eingeladen ist und noch
                        nicht erfasst ist, sieht nichts zum Kind. Die Schule
                        kann Angaben auch aus anderen Gründen ausblenden.
                    </li>
                </ul>
            </InfoSection>

            <InfoSection id="weitergabe" title="Wer erhält Daten von uns?">
                <p>
                    Die Schule gibt Daten nur weiter, wenn es für ihre Aufgabe
                    nötig ist:
                </p>
                <ul className={list}>
                    <li>
                        an ihre Schulverwaltung und das elektronische Dossier
                        der Lernenden (zum Beispiel CMI und Escola)
                    </li>
                    <li>
                        an den Dienst für digitale Unterschriften (Deepsign),
                        wenn die Schule ihn nutzt
                    </li>
                    <li>
                        an die Schulpflege, wenn Eltern und Schule sich nicht
                        einigen
                    </li>
                    <li>
                        an die Bildungsstatistik des Kantons, über die
                        Schulverwaltung
                    </li>
                    <li>
                        an Firmen, die den Server, den E-Mail-Versand und die
                        Verbindung zu diesen Diensten betreiben. Welche das
                        sind, sagt Ihnen die Schule.
                    </li>
                </ul>
                <p>
                    Beim Übertritt erhält die Sekundarschule Name, Geburtsdatum,
                    Geschlecht, Adresse und Kontakt, Notfallkontakt, Klasse,
                    Zuteilungsentscheid, Nationalität, Erstsprache und
                    AHV-Nummer. Weitere Angaben, zum Beispiel Bemerkungen,
                    Fördermassnahmen, Werdegang und Angaben zur Gesundheit,
                    erhält sie nur mit dem Ja einer Person mit elterlicher
                    Sorge. Das Ja ist freiwillig und lässt sich jederzeit
                    widerrufen. Ohne Ja löscht die Registry diese Angaben nach
                    dem Abschluss der Klasse, bei einem Nein sofort; läuft ein
                    Rekurs, sind sie bis zu dessen Ende gesperrt. Schreibt die
                    Klassenlehrperson eine Nachricht für das Zweitgespräch,
                    liest die Sekundarschule diese auch ohne Ja, aber nur für
                    das Gespräch.
                </p>
            </InfoSection>

            <InfoSection id="browser" title="Cookies und fremde Seiten">
                <ul className={list}>
                    <li>
                        Die Registry setzt nur Cookies, die für die Anmeldung
                        und die Sicherheit nötig sind.
                    </li>
                    <li>
                        Ihr Browser merkt sich Einstellungen zur Ansicht, zum
                        Beispiel Farben, Breite und im Elternzugang die Sprache.
                        Sie bleiben auf Ihrem Gerät.
                    </li>
                    <li>
                        Der Server hält technische Angaben zu Aufrufen fest, zum
                        Beispiel Zeit, IP-Adresse und Browser. Er braucht sie
                        für Betrieb und Sicherheit.
                    </li>
                    {notice.glossary !== null ? (
                        <li>
                            Erklärungen zu Fachbegriffen lädt Ihr Browser von{' '}
                            {notice.glossary}. Dabei sieht dieser Server
                            IP-Adresse, Zeit, Browser und die Adresse dieser
                            Registry, aber keine Inhalte. Im Elternzugang ist
                            das ausgeschaltet.
                        </li>
                    ) : null}
                    <li>
                        Links in der Fusszeile führen zum Teil auf fremde
                        Seiten, zum Beispiel GitHub, Ko-fi und markussx.ch.
                        Daten fliessen erst dorthin, wenn Sie darauf klicken.
                    </li>
                </ul>
            </InfoSection>

            <InfoSection id="rechte" title="Ihre Rechte">
                <p>Sie können bei der Schule verlangen:</p>
                <ul className={list}>
                    <li>
                        Auskunft, welche Daten sie über Sie oder Ihr Kind hat
                    </li>
                    <li>dass falsche Daten berichtigt werden</li>
                    <li>
                        dass Daten gelöscht werden, die nicht mehr nötig sind
                    </li>
                    <li>dass sie unrechtmässige Bearbeitungen beendet</li>
                </ul>
                <p>
                    {contact !== '' ? (
                        <>
                            Schreiben Sie dafür an{' '}
                            <a href={`mailto:${contact}`} className={link}>
                                {contact}
                            </a>
                            .{' '}
                        </>
                    ) : (
                        'Wenden Sie sich dafür an die Schule. '
                    )}
                    Senden Sie keine AHV-Nummern und keine Angaben zur
                    Gesundheit per E-Mail.
                </p>
                <p>
                    Unabhängig berät Sie die{' '}
                    <ExternalLink href="https://www.datenschutz.ch">
                        Datenschutzbeauftragte des Kantons Zürich
                    </ExternalLink>
                    . Es gilt das Gesetz über die Information und den
                    Datenschutz (IDG) des Kantons Zürich.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
