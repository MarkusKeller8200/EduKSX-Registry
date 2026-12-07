import { Link } from '@inertiajs/react';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Props = {
    /** Funktionsadresse der Schulverwaltung (keine Person) */
    contact: string;
    /** Anmeldung der Verwaltung; null, wenn das lokale Login ausgeschaltet ist */
    loginUrl: string | null;
};

const link = 'underline underline-offset-4';
const list = 'flex list-decimal flex-col gap-2 pl-6';

/**
 * Hilfe (#97, Pflichtlink der Fusszeile, GUIDELINE §4.1): Kurzanleitung für Klassenlehrpersonen der Primarschule und
 * die Verwaltung der Sekundarschule. Öffentlich, ohne Personendaten, ohne Zahlen oder Termine einer Einschulung.
 */
export default function Hilfe({ contact, loginUrl }: Props) {
    return (
        <InfoLayout
            title="Hilfe"
            lead="Kurzanleitung zur Registry für Klassenlehrpersonen der Primarschule und die Verwaltung der Sekundarschule."
        >
            <nav aria-label="Inhalt dieser Seite" className="max-w-prose">
                <ul className="flex flex-col gap-1">
                    <li>
                        <a href="#klassenlehrpersonen" className={link}>
                            Klassenlehrpersonen der Primarschule
                        </a>
                    </li>
                    <li>
                        <a href="#verwaltung" className={link}>
                            Verwaltung der Sekundarschule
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
                        Geben Sie ihn nicht weiter: er gilt nur für Sie und Ihre
                        Klasse.
                    </li>
                    <li>
                        Lassen Sie sich einen Code per E-Mail senden und geben
                        Sie ihn ein. Der Code gilt nur wenige Minuten.
                    </li>
                    <li>
                        Füllen Sie für jedes Kind das Übertrittsformular aus.
                        Die Angaben werden gespeichert; Sie können später
                        weiterarbeiten.
                    </li>
                    <li>
                        Die Rückseite «Sonderpädagogische Massnahmen» füllen Sie
                        nur aus, wenn Massnahmen bestehen. Sie ist besonders
                        geschützt: Dafür bestätigen Sie mit einem neuen Code.
                    </li>
                    <li>
                        Sind alle Formulare fertig, wählen Sie bis zur Frist
                        «Erfassung der Klasse abschliessen». Danach sind die
                        Formulare nur noch lesbar.
                    </li>
                    <li>
                        Nach dem Abschluss erhalten die Unterzeichnenden die
                        Formulare zur digitalen Unterschrift per E-Mail.
                    </li>
                </ol>
                <p>
                    Brauchen Sie mehr Zeit oder müssen Sie ein abgeschlossenes
                    Formular ändern, wenden Sie sich an die Verwaltung der
                    Sekundarschule (Kontakt unten).
                </p>
            </InfoSection>

            <InfoSection id="verwaltung" title="Verwaltung der Sekundarschule">
                <p>
                    Die Verwaltung meldet sich mit Passwort und zweitem Faktor
                    (App mit Einmalcode) an
                    {loginUrl !== null ? (
                        <>
                            {' '}
                            (
                            <Link href={loginUrl} className={link}>
                                Anmelden
                            </Link>
                            )
                        </>
                    ) : null}
                    . Was Sie sehen und tun dürfen, hängt von Ihrer Rolle ab.
                </p>
                <ol className={list}>
                    <li>
                        <strong className="font-medium">
                            Einschulung anlegen
                        </strong>{' '}
                        unter «Verwaltung» mit Schuljahr und Fristen.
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
                        </strong>
                        , wenn alle Klassen fertig sind. Die Übertragung ins
                        Escola-Dossier macht die Administration.
                    </li>
                </ol>
                <p>
                    Unter «Schullaufbahn» führen Sie Eintritt, Promotion,
                    Wechsel und Austritt der Lernenden. Die Administration
                    verwaltet Benutzer, Rollen und Primarschulgemeinden;
                    besonders geschützte Rollen vergibt sie nur nach dem
                    Vier-Augen-Prinzip.
                </p>
            </InfoSection>

            <InfoSection id="probleme" title="Wenn etwas nicht klappt">
                <ul className="flex list-disc flex-col gap-2 pl-6">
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
                        Nach zu vielen falschen Codes oder nach Ablauf wird der
                        Zugang gesperrt. Die Verwaltung schickt Ihnen einen
                        neuen Link oder entsperrt ihn.
                    </li>
                    <li>
                        <strong className="font-medium">Abgemeldet:</strong> Aus
                        Sicherheitsgründen endet die Sitzung nach einer Zeit
                        ohne Aktivität. Öffnen Sie den Link erneut.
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
                <p>{contact}</p>
            </InfoSection>
        </InfoLayout>
    );
}
