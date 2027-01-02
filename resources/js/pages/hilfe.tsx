import { Link } from '@inertiajs/react';
import { buttonClasses, cn } from '@eduksx/ui';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import IMG_ABLAUF from '../../images/hilfe/ablauf.webp';
import IMG_DATEN_PRUEFEN from '../../images/hilfe/daten-pruefen.webp';
import IMG_EINSTELLUNGEN from '../../images/hilfe/einstellungen.webp';
import IMG_EINTEILEN from '../../images/hilfe/einteilen.webp';
import IMG_ELTERN_TERMIN from '../../images/hilfe/eltern-termin.webp';
import IMG_ELTERN_UEBERSICHT from '../../images/hilfe/eltern-uebersicht.webp';
import IMG_FORMULAR from '../../images/hilfe/formular.webp';
import IMG_KLASSE from '../../images/hilfe/klasse.webp';
import IMG_KLASSENLISTE from '../../images/hilfe/klassenliste.webp';
import IMG_ZUGAENGE from '../../images/hilfe/zugaenge.webp';

type Props = {
    /** Kontakt und Anschrift aus den Einstellungen (#314), nur Funktionsangaben */
    school: SchoolContact;
    /** Anmeldung der Verwaltung; null, wenn das lokale Login ausgeschaltet ist */
    loginUrl: string | null;
    /** Nur Demo: verantwortliche Stelle für die Demo und das Formular «Ich habe Interesse» */
    demoContact?: string | null;
};

const link = cn('underline underline-offset-4', FOCUS_RING);
const list = 'list-decimal space-y-2 pl-6';

/** Bildschirmfoto mit erfundenen Daten (#397, W5); `narrow` für Bilder vom Handy */
function Shot({
    src,
    alt,
    caption,
    narrow = false,
}: {
    src: string;
    alt: string;
    caption: string;
    narrow?: boolean;
}) {
    return (
        <figure className={cn('flex flex-col gap-2', narrow && 'max-w-xs')}>
            <img
                src={src}
                alt={alt}
                width={narrow ? 640 : 1280}
                height={narrow ? 1017 : 723}
                loading="lazy"
                className="h-auto w-full rounded-md border border-border"
            />
            <figcaption className="text-sm text-muted-foreground">
                {caption}
            </figcaption>
        </figure>
    );
}

/**
 * Hilfe (#97, Pflichtlink der Fusszeile, GUIDELINE §4.1): Anleitung je Rolle in Einfacher Sprache mit
 * Bildschirmfotos und Links (#397). Öffentlich, ohne Personendaten, ohne Zahlen oder Termine einer Einschulung.
 */
export default function Hilfe({ school, loginUrl, demoContact }: Props) {
    return (
        <InfoLayout
            title="Hilfe"
            lead="So arbeiten Sie mit der Registry. Wählen Sie Ihre Rolle. Alle Bilder zeigen erfundene Daten."
        >
            <nav aria-label="Inhalt dieser Seite" className="max-w-prose">
                <ul className="flex flex-col gap-2">
                    <li>
                        <a href="#eltern" className={link}>
                            Eltern
                        </a>
                    </li>
                    <li>
                        <a href="#klassenlehrpersonen" className={link}>
                            Klassenlehrpersonen der Primarschule
                        </a>
                    </li>
                    <li>
                        <a href="#primarschulverwaltung" className={link}>
                            Schulverwaltung der Primarschulgemeinde
                        </a>
                    </li>
                    <li>
                        <a href="#verwaltung" className={link}>
                            Verwaltung der Sekundarschule
                        </a>
                    </li>
                    <li>
                        <a href="#schulleitung" className={link}>
                            Schulleitung der Sekundarschule
                        </a>
                    </li>
                    <li>
                        <a href="#administration" className={link}>
                            Administration
                        </a>
                    </li>
                    <li>
                        <a href="#probleme" className={link}>
                            Wenn etwas nicht klappt
                        </a>
                    </li>
                    <li>
                        <a href="#kontakt" className={link}>
                            Kontakt
                        </a>
                    </li>
                </ul>
            </nav>

            <InfoSection id="eltern" title="Eltern">
                <p>
                    Sie brauchen kein Konto. Nutzt Ihre Schule den Elternzugang,
                    erhalten Sie von der Klassenlehrperson einen Brief oder eine
                    E-Mail.
                </p>
                <ol className={list}>
                    <li>Öffnen Sie den Link aus der E-Mail.</li>
                    <li>
                        Geben Sie den Code vom Brief ein. Danach erhalten Sie
                        einen zweiten Code per E-Mail. Haben Sie die Anmeldung
                        ohne Brief abgemacht, fordern Sie nur den Code per
                        E-Mail an.
                    </li>
                    <li>
                        Prüfen Sie die Angaben zu Ihrem Kind. Ist etwas falsch,
                        melden Sie es gleich dort.
                    </li>
                    <li>Wählen Sie einen Termin für das Gespräch.</li>
                </ol>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Shot
                        narrow
                        src={IMG_ELTERN_UEBERSICHT}
                        alt="Elternzugang auf dem Handy: Übersicht mit der Karte «Ihr nächster Schritt: Angaben prüfen» und dem Menü am unteren Rand"
                        caption="Die Übersicht zeigt, was als Nächstes kommt."
                    />
                    <Shot
                        narrow
                        src={IMG_ELTERN_TERMIN}
                        alt="Elternzugang auf dem Handy: Seite «Gesprächstermin» mit dem Stand «Termine verfügbar» und dem Hinweis «Bitte wählen Sie unten eine Zeit, die Ihnen passt»"
                        caption="Die freien Termine stehen weiter unten auf der Seite."
                    />
                </div>
                <p>
                    Mehr zum Ablauf lesen Sie unter{' '}
                    <Link href="/info/eltern" className={link}>
                        Informationen für Eltern
                    </Link>
                    .
                </p>
            </InfoSection>

            <InfoSection
                id="klassenlehrpersonen"
                title="Klassenlehrpersonen der Primarschule"
            >
                <p>
                    Sie brauchen kein Konto. Die Sekundarschule schickt Ihnen
                    einen persönlichen Link für Ihre Klasse.
                </p>
                <ol className={list}>
                    <li>
                        Öffnen Sie den Link aus der E-Mail der Sekundarschule.
                        Geben Sie ihn nicht weiter: Er gilt nur für Sie und Ihre
                        Klasse.
                    </li>
                    <li>
                        Lassen Sie sich einen Code per E-Mail senden und geben
                        Sie ihn ein. Der Code gilt nur wenige Minuten.
                    </li>
                    <li>
                        Füllen Sie für jedes Kind das Übertrittsformular aus.
                        Mit «Entwurf speichern» können Sie später
                        weiterarbeiten.
                    </li>
                    <li>
                        Die Beilage «Fördermassnahmen» füllen Sie nur aus, wenn
                        Massnahmen bestehen und die Seite des Kindes sie
                        anbietet. Dafür bestätigen Sie mit einem neuen Code.
                        Fehlt sie dort, melden Sie sich bei der Sekundarschule.
                    </li>
                    <li>
                        Ist ein Formular fertig, wählen Sie «Formular
                        abschliessen». Danach ist es nur noch lesbar.
                    </li>
                    <li>
                        Drucken Sie danach das Dokument aus und lassen Sie es
                        unterschreiben. Bietet die Schule die digitale
                        Unterschrift an, wählen Sie beim Kind «Zur Unterschrift
                        senden»; die Einladungen kommen dann per E-Mail von
                        Deepsign. Ob Sie den Ausdruck trotzdem brauchen, steht
                        unter «Unterschriften».
                    </li>
                    <li>
                        Sind alle Formulare abgeschlossen, öffnen Sie in der
                        Übersicht «Klassenabschluss prüfen», bestätigen die
                        Hinweise und wählen «Klasse abschliessen».
                    </li>
                </ol>
                <Shot
                    src={IMG_KLASSE}
                    alt="Startseite der Klassenlehrperson mit Checkliste zu Gesprächen, Formularen, Unterschriften und Abschlüssen und der Liste der Kinder"
                    caption="Die Startseite Ihrer Klasse zeigt, was noch offen ist."
                />
                <Shot
                    src={IMG_FORMULAR}
                    alt="Übertrittsformular eines Kindes im Schritt «Zuteilungsentscheid 1» mit der Liste der offenen Angaben"
                    caption="Das Formular nennt oben, was für den Abschluss noch fehlt."
                />
                <p>
                    Mehr zum Ablauf lesen Sie unter{' '}
                    <Link href="/info/lehrpersonen" className={link}>
                        Informationen für Lehrpersonen
                    </Link>
                    .
                </p>
                <p>
                    Nach Ablauf der Frist übernimmt die Verwaltung den Versand
                    zur Unterschrift.
                </p>
                <p>
                    Brauchen Sie mehr Zeit oder müssen Sie ein abgeschlossenes
                    Formular ändern, wenden Sie sich an die Verwaltung der
                    Sekundarschule (Kontakt unten).
                </p>
            </InfoSection>

            <InfoSection
                id="primarschulverwaltung"
                title="Schulverwaltung der Primarschulgemeinde"
            >
                <p>
                    Die Sekundarschule lädt Sie per E-Mail ein, die Liste der 6.
                    Klassen Ihrer Schulgemeinde selbst hochzuladen. Ihr Konto
                    ist persönlich und gilt nur für Ihre Schulgemeinde.
                </p>
                <ol className={list}>
                    <li>
                        Öffnen Sie den Link aus der Einladung und setzen Sie Ihr
                        Passwort.
                    </li>
                    <li>
                        Richten Sie den zweiten Faktor mit einer
                        Authenticator-App ein. Bei jeder Anmeldung geben Sie den
                        Einmalcode aus der App ein.
                    </li>
                    <li>
                        Nach der Anmeldung sehen Sie die Übersicht mit Frist und
                        Stand für Ihre Schulgemeinde.
                    </li>
                    <li>
                        Wählen Sie «Klassenlisten importieren»: Datei wählen
                        (Excel oder CSV), Spalten zuordnen, Daten prüfen,
                        importieren. Die Sekundarschule sieht danach, dass Ihre
                        Liste geliefert ist.
                    </li>
                </ol>
                <Shot
                    src={IMG_KLASSENLISTE}
                    alt="Seite «Klassenlisten importieren», Schritt 1: Datei ablegen oder auswählen"
                    caption="Schritt 1: Sie wählen die Datei. Die Datei selbst wird nicht gespeichert."
                />
                <Shot
                    src={IMG_DATEN_PRUEFEN}
                    alt="Seite «Klassenlisten importieren», Schritt 3: Tabelle der Kinder mit dem Stand «Bereit»"
                    caption="Schritt 3: Sie prüfen jede Zeile, bevor etwas gespeichert wird."
                />
                <p>
                    Mehr zum Ablauf lesen Sie unter{' '}
                    <Link href="/info/primarschulverwaltung" className={link}>
                        Informationen für Primarschulverwaltungen
                    </Link>
                    .
                </p>
            </InfoSection>

            <InfoSection id="verwaltung" title="Verwaltung der Sekundarschule">
                <p>
                    Sie melden sich mit Passwort und zweitem Faktor (App mit
                    Einmalcode) an. Was Sie sehen und tun dürfen, hängt von
                    Ihrer Rolle ab.
                </p>
                {loginUrl !== null ? (
                    <p>
                        <Link
                            href={loginUrl}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Anmelden (Verwaltung)
                        </Link>
                    </p>
                ) : null}
                <ol className={list}>
                    <li>
                        <strong className="font-medium">
                            Einschulung anlegen
                        </strong>{' '}
                        unter «Vorbereitung und Planung» mit Schuljahr und
                        Fristen.
                    </li>
                    <li>
                        <strong className="font-medium">
                            Schülerlisten importieren
                        </strong>{' '}
                        (Excel oder CSV der Primarschulgemeinden): Datei wählen,
                        Spalten zuordnen, Vorschau prüfen, übernehmen.
                    </li>
                    <li>
                        <strong className="font-medium">
                            Klassenlehrpersonen einladen
                        </strong>{' '}
                        je Klasse. Sie können Zugänge widerrufen oder
                        entsperren, an die Frist erinnern und die Frist
                        verlängern.
                    </li>
                    <li>
                        <strong className="font-medium">Stand je Kind</strong>{' '}
                        verfolgen: Formular, Unterschriften und Formular als
                        PDF. Ein Formular lässt sich mit Begründung wieder
                        öffnen.
                    </li>
                    <li>
                        <strong className="font-medium">
                            Einschulung abschliessen
                        </strong>{' '}
                        und ins Escola-Dossier übertragen: Das macht die
                        Administration, wenn alle Klassen fertig sind.
                    </li>
                </ol>
                <Shot
                    src={IMG_ABLAUF}
                    alt="Seite «Ablauf» mit den nächsten Fristen und ihrem Stand"
                    caption="Der Ablauf zeigt alle Schritte mit Frist und Stand."
                />
                <Shot
                    src={IMG_ZUGAENGE}
                    alt="Seite «Klassen und LP-Zugänge» mit Klassen, Klassenlehrpersonen und Knöpfen je Klasse"
                    caption="Hier laden Sie Klassenlehrpersonen ein und ändern Fristen."
                />
                <p>
                    Direkt zu den Seiten, nach der Anmeldung:{' '}
                    <Link href="/verwaltung/einschulungen" className={link}>
                        Einschulungen
                    </Link>{' '}
                    und{' '}
                    <Link href="/verwaltung/schulen" className={link}>
                        Schulgemeinden
                    </Link>
                    .
                </p>
            </InfoSection>

            <InfoSection
                id="schulleitung"
                title="Schulleitung der Sekundarschule"
            >
                <ol className={list}>
                    <li>
                        Planen Sie zweite Gespräche, wenn sich Eltern und
                        Klassenlehrperson nicht einig sind.
                    </li>
                    <li>
                        Bereiten Sie die Anhörung vor der Schulpflege vor und
                        erfassen Sie den Entscheid.
                    </li>
                    <li>
                        Teilen Sie die Kinder in Schulhäuser und Klassen ein.
                        Die Registry macht auf Wunsch einen Vorschlag. Sie
                        entscheiden.
                    </li>
                </ol>
                <p>
                    Hat Ihre Schule mehrere Schulhäuser, sehen Sie nur Kinder
                    Ihres Schulhauses und Kinder ohne Schulhaus. Fehlt ein Kind,
                    fragen Sie die Verwaltung.
                </p>
                <Shot
                    src={IMG_EINTEILEN}
                    alt="Seite «Schulhaus- und Klasseneinteilung» mit Filtern nach Abteilung, Schulhaus und Klasse"
                    caption="Bei der Einteilung filtern Sie die Kinder und sehen offene Wünsche."
                />
            </InfoSection>

            <InfoSection id="administration" title="Administration">
                <ol className={list}>
                    <li>
                        Erfassen Sie unter «Einstellungen» die Angaben der
                        Schule. Sie erscheinen in Briefen, E-Mails und im{' '}
                        <Link href="/impressum" className={link}>
                            Impressum
                        </Link>
                        .
                    </li>
                    <li>
                        Legen Sie unter «Benutzer» Konten an. Rollen mit
                        besonderen Rechten bestätigt immer eine zweite Person.
                    </li>
                    <li>Prüfen Sie unter «System», ob alles richtig läuft.</li>
                </ol>
                <Shot
                    src={IMG_EINSTELLUNGEN}
                    alt="Seite «Einstellungen» der Administration mit den Terminen für den Übertritt"
                    caption="In den Einstellungen stehen die Vorgaben für neue Einschulungen."
                />
                <p>
                    Direkt zu den{' '}
                    <Link href="/admin/einstellungen" className={link}>
                        Einstellungen
                    </Link>
                    , nach der Anmeldung.
                </p>
            </InfoSection>

            <InfoSection id="probleme" title="Wenn etwas nicht klappt">
                <ul className="list-disc space-y-2 pl-6">
                    <li>
                        <strong className="font-medium">
                            Kein Code erhalten:
                        </strong>{' '}
                        Schauen Sie im Spam-Ordner nach. Nach einer Minute
                        können Sie einen neuen Code anfordern.
                    </li>
                    <li>
                        <strong className="font-medium">
                            Link abgelaufen oder gesperrt:
                        </strong>{' '}
                        Nach zu vielen falschen Codes oder nach Ablauf ist der
                        Zugang gesperrt. Wenden Sie sich an die Verwaltung
                        (Kontakt unten): Sie schickt Ihnen einen neuen Link oder
                        entsperrt Ihren Zugang.
                    </li>
                    <li>
                        <strong className="font-medium">Abgemeldet:</strong> Aus
                        Sicherheitsgründen endet die Sitzung nach einer Zeit
                        ohne Aktivität. Klassenlehrpersonen öffnen den Link
                        erneut, die Verwaltung meldet sich neu an.
                    </li>
                    <li>
                        <strong className="font-medium">
                            Fehler in der Registry:
                        </strong>{' '}
                        Melden Sie ihn über «Fehler melden» in der Fusszeile.
                        Schreiben Sie dort keine Namen oder anderen Angaben zu
                        Kindern.
                    </li>
                </ul>
            </InfoSection>

            <InfoSection id="kontakt" title="Kontakt">
                <SchoolAddress school={school} />
                {demoContact ? (
                    <p>
                        Demo und Formular «Ich habe Interesse»: verantwortlich
                        und Empfänger der Angaben ist {demoContact}. Die Schule
                        oben ist erfunden.
                    </p>
                ) : null}
            </InfoSection>
        </InfoLayout>
    );
}
