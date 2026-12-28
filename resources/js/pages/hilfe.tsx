import { Link } from '@inertiajs/react';
import { buttonClasses, cn } from '@eduksx/ui';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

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

/**
 * Hilfe (#97, Pflichtlink der Fusszeile, GUIDELINE §4.1): Kurzanleitung für Klassenlehrpersonen der Primarschule und
 * die Verwaltung der Sekundarschule. Öffentlich, ohne Personendaten, ohne Zahlen oder Termine einer Einschulung.
 */
export default function Hilfe({ school, loginUrl, demoContact }: Props) {
    return (
        <InfoLayout
            title="Hilfe"
            lead="Kurzanleitung zur Registry für Klassenlehrpersonen der Primarschule und die Verwaltung der Sekundarschule."
        >
            <nav aria-label="Inhalt dieser Seite" className="max-w-prose">
                <ul className="flex flex-col gap-2">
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
                        Die Rückseite «Sonderpädagogische Massnahmen» füllen Sie
                        nur aus, wenn Massnahmen bestehen. Sie ist besonders
                        geschützt: Dafür bestätigen Sie mit einem neuen Code.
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
                        </strong>{' '}
                        und ins Escola-Dossier übertragen: Das macht die
                        Administration, wenn alle Klassen fertig sind.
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
