import LegalBasis from '@/components/legal-basis';
import TransitionFlow from '@/components/transition-flow';
import TransitionTimeline from '@/components/transition-timeline';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

const list = 'list-decimal space-y-2 pl-6';

/** Info-Seite für Klassenlehrpersonen der Primarschule (#152): öffentlich, ohne Anmeldung. */
export default function InfoLehrpersonen() {
    return (
        <InfoLayout
            title="Informationen für Lehrpersonen der Primarschule"
            lead="Sie erfassen das Übertrittsformular für jedes Kind Ihrer 6. Klasse online, ohne eigenes Konto."
        >
            <InfoSection id="zugang" title="So arbeiten Sie mit Registry">
                <ol className={list}>
                    <li>
                        Die Sekundarschule schickt Ihnen einen persönlichen Link
                        für Ihre Klasse. Nach dem Öffnen erhalten Sie einen Code
                        per E-Mail.
                    </li>
                    <li>
                        Die Angaben aus der Liste Ihrer Schulverwaltung sind
                        vorausgefüllt. Sie prüfen sie und ergänzen das Formular
                        im Gespräch mit den Eltern.
                    </li>
                    <li>
                        Sie halten die Zuteilungsempfehlung und den Entscheid
                        aus dem ersten Gespräch fest (ZE1). Bei Uneinigkeit
                        folgt das zweite Gespräch (ZE2).
                    </li>
                    <li>
                        Eltern und Lehrperson unterschreiben digital. Das
                        unterschriebene Formular geht direkt an die
                        Sekundarschule.
                    </li>
                </ol>
                <p>
                    Beachten Sie die Frist Ende April. Die Schritt-für-Schritt-
                    Anleitung steht unter{' '}
                    <a href="/hilfe#klassenlehrpersonen" className="underline">
                        Hilfe
                    </a>
                    .
                </p>
            </InfoSection>

            <InfoSection id="ablauf" title="Ablauf des Entscheids">
                <TransitionFlow />
            </InfoSection>

            <InfoSection id="zeitplan" title="Zeitplan im Schuljahr">
                <TransitionTimeline />
            </InfoSection>

            <InfoSection id="recht" title="Rechtliche Grundlagen">
                <LegalBasis />
            </InfoSection>
        </InfoLayout>
    );
}
