import { Link } from '@inertiajs/react';
import LegalBasis from '@/components/legal-basis';
import TransitionFlow from '@/components/transition-flow';
import TransitionTimeline from '@/components/transition-timeline';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

const list = 'list-decimal space-y-2 pl-6';

/**
 * Info-Seite für die Schulverwaltung der Sekundarschule (#152): nur angemeldet mit Recht transition_rounds.read.
 * Beschreibt den Ablauf in Registry, ohne Zahlen oder Namen.
 */
export default function InfoVerwaltung() {
    return (
        <InfoLayout
            title="Informationen für die Schulverwaltung der Sekundarschule"
            lead="Der Übertritt in Registry, von der Einschulung bis zur Übertragung ins Schulverwaltungsprogramm."
        >
            <InfoSection id="schritte" title="Ablauf in Registry">
                <ol className={list}>
                    <li>
                        Einschulung für das neue Schuljahr eröffnen: Fristen,
                        Abteilungen und Niveaus prüfen.
                    </li>
                    <li>
                        Schulverwaltungen der Primarschulgemeinden einladen oder
                        ihre Listen selbst importieren.
                    </li>
                    <li>
                        Klassenlehrpersonen der Primarschule einladen; sie
                        erfassen die Formulare über ihren persönlichen Link.
                    </li>
                    <li>
                        Formulare prüfen, zweite Gespräche planen und strittige
                        Fälle bis Ende April an die Schulpflege überweisen.
                    </li>
                    <li>
                        Entscheid der Schulpflege und allfälligen Rekurs
                        festhalten.
                    </li>
                    <li>
                        Unterschriebene Formulare ins Schulverwaltungsprogramm
                        übertragen und die Schullaufbahn weiterführen.
                    </li>
                </ol>
                <p>
                    Der Assistent in der{' '}
                    <Link
                        href="/verwaltung/einschulungen"
                        className="underline"
                    >
                        Verwaltung
                    </Link>{' '}
                    führt Sie Schritt für Schritt durch diese Punkte.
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
