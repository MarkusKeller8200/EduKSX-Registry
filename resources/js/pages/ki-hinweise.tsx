import { Link } from '@inertiajs/react';
import { Alert, cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

const link = cn('underline underline-offset-4', FOCUS_RING);
const list = 'list-disc space-y-2 pl-6';

/** KI-Hinweise (#397, W4): was mit KI-Werkzeugen geht und welche Daten nie hineingehören. */
export default function KiHinweise() {
    return (
        <InfoLayout
            title="KI-Hinweise"
            lead="So nutzen Sie KI-Werkzeuge rund um die Registry, ohne Personendaten preiszugeben."
        >
            <Alert variant="warning" title="Keine Personendaten in KI-Dienste">
                Geben Sie nie Angaben zu Kindern, Eltern oder Lehrpersonen in
                einen KI-Dienst ein. Das gilt auch für Bildschirmfotos, Listen
                und PDF.
            </Alert>
            <InfoSection id="nie" title="Das gehört nicht in einen KI-Dienst">
                <ul className={list}>
                    <li>Namen, Adressen, Geburtsdaten und AHV-Nummern</li>
                    <li>Klassenlisten und Dateien aus der Registry</li>
                    <li>
                        Zuteilungen, Noten, Bemerkungen und Angaben aus
                        Gesprächen
                    </li>
                    <li>sonderpädagogische Massnahmen und Gesundheit</li>
                    <li>persönliche Links, Codes und Passwörter</li>
                </ul>
                <p>
                    Einen Namen wegzulassen, genügt oft nicht. In einer kleinen
                    Klasse erkennt man ein Kind auch an anderen Angaben.
                </p>
            </InfoSection>
            <InfoSection id="moeglich" title="Dabei kann KI helfen">
                <ul className={list}>
                    <li>
                        einen allgemeinen Brief oder eine Einladung formulieren
                    </li>
                    <li>einen Text in einfache Sprache umschreiben</li>
                    <li>öffentliche Informationen übersetzen</li>
                    <li>
                        Fragen zum Ablauf stellen, zum Beispiel mit dem Text der{' '}
                        <Link href="/info" className={link}>
                            Informationen zum Übertritt
                        </Link>
                    </li>
                </ul>
                <p>
                    Beispiel: «Schreibe eine freundliche Einladung an Eltern zu
                    einem Gespräch über den Übertritt in die Sekundarschule.
                    Lass Platz für Name, Datum und Ort.»
                </p>
                <p>
                    Prüfen Sie jede Antwort. KI-Werkzeuge machen Fehler und
                    kennen die Regeln Ihrer Schule nicht.
                </p>
            </InfoSection>
            <InfoSection id="registry" title="KI in der Registry">
                <p>
                    Die Registry sendet keine Daten an KI-Dienste. Den Vorschlag
                    zur Einteilung in Klassen rechnet die Registry selbst nach
                    festen Regeln. Entscheiden müssen immer Personen.
                </p>
                <p>
                    Beim Entwickeln der Software helfen KI-Werkzeuge. Sie
                    arbeiten nur mit erfundenen Daten.
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
