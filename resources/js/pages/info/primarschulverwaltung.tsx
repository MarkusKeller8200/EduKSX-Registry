import TransitionTimeline from '@/components/transition-timeline';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

const list = 'list-decimal space-y-2 pl-6';

/** Info-Seite für Schulverwaltungen der Primarschulgemeinden (#152): öffentlich, ohne Anmeldung. */
export default function InfoPrimarschulverwaltung() {
    return (
        <InfoLayout
            title="Informationen für Schulverwaltungen der Primarschule"
            lead="Sie liefern der Sekundarschule die Liste der 6. Klassen Ihrer Gemeinde. Damit beginnt der Übertritt in Registry."
        >
            <InfoSection id="aufgabe" title="Ihre Aufgabe">
                <ol className={list}>
                    <li>
                        Die Sekundarschule lädt Sie per E-Mail ein. Sie setzen
                        Ihr Passwort und richten den zweiten Faktor mit einer
                        Authenticator-App ein.
                    </li>
                    <li>
                        Nach der Anmeldung sehen Sie Frist und Stand für Ihre
                        Gemeinde.
                    </li>
                    <li>
                        Sie laden die Liste der 6. Klassen hoch (Excel oder
                        CSV), ordnen die Spalten zu und prüfen die Vorschau.
                    </li>
                    <li>
                        Die Sekundarschule sieht danach, dass Ihre Liste
                        geliefert ist, und lädt die Klassenlehrpersonen ein.
                    </li>
                </ol>
                <p>
                    Ihr Konto gilt nur für Ihre Gemeinde. Formulare und
                    Entscheide sehen Sie nicht. Die ausführliche Anleitung steht
                    unter{' '}
                    <a
                        href="/hilfe#primarschulverwaltung"
                        className="underline"
                    >
                        Hilfe
                    </a>
                    .
                </p>
            </InfoSection>

            <InfoSection id="zeitplan" title="Zeitplan im Schuljahr">
                <p>
                    Die Liste wird gebraucht, bevor die Übertrittsgespräche
                    beginnen. Die genaue Frist nennt Ihnen die Sekundarschule in
                    der Einladung.
                </p>
                <TransitionTimeline />
            </InfoSection>
        </InfoLayout>
    );
}
