import { Link } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import SchoolAddress, { type SchoolContact } from '@/components/school-address';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/*
 * Info-Seite für Lehrpersonen der Primarschule (#152): öffentlich, ohne Anmeldung, nur einfache Beschreibung und die
 * Schritte in Kurzform. Der ausführliche Leitfaden steht nur angemeldet zur Verfügung (KLP unter /uebertritt/leitfaden,
 * Verwaltung unter /info/lehrpersonen/details).
 */

const STEPS: { title: string; when: string; text: string }[] = [
    {
        title: 'Information',
        when: 'Erstes Quartal der 6. Klasse',
        text: 'Eltern sowie Schülerinnen und Schüler erhalten die Informationen zum Übertritt.',
    },
    {
        title: 'Gesamtbeurteilung vorbereiten',
        when: 'Während der 6. Klasse',
        text: 'Sie beobachten Leistung, Lern- und Arbeitsverhalten und halten die Grundlagen fest.',
    },
    {
        title: 'Standortgespräch',
        when: 'Bis Mitte Februar',
        text: 'Sie besprechen den Stand mit den Eltern und dem Kind.',
    },
    {
        title: 'Übertrittsempfehlung',
        when: 'Bis Mitte März',
        text: 'Sie formulieren eine begründete Übertrittsempfehlung für Abteilung und Anforderungsstufen.',
    },
    {
        title: 'Erstes Übertrittsgespräch',
        when: 'Bis Ende März',
        text: 'Gespräch mit Eltern und Kind. Bei Einigkeit halten Sie den Entscheid fest (ZE1).',
    },
    {
        title: 'Zweites Übertrittsgespräch',
        when: 'April, nur bei Uneinigkeit',
        text: 'Weiteres Gespräch mit der Schulleitung. Das Ergebnis wird festgehalten (ZE2).',
    },
    {
        title: 'Entscheid der Schulpflege',
        when: 'Mai bis Juni',
        text: 'Kommt keine Einigung zustande, wird der Fall bis 30. April der Schulpflege überwiesen. Sie entscheidet.',
    },
    {
        title: 'Pädagogische Übergabe',
        when: 'Vor den Sommerferien',
        text: 'Sie geben die für den Unterricht wichtigen Informationen an die Sekundarschule weiter.',
    },
    {
        title: 'Eintritt in die Sekundarschule',
        when: 'August',
        text: 'Die Schülerinnen und Schüler beginnen in der zugeteilten Abteilung.',
    },
];

export default function InfoLehrpersonen({
    school,
}: {
    school: SchoolContact;
}) {
    return (
        <InfoLayout
            title="Informationen für Lehrpersonen der Primarschule"
            lead="Der Übertritt in die Sekundarschule ist ein wichtiger Schritt für Ihre Schülerinnen und Schüler. Als Lehrperson begleiten Sie ihn."
        >
            <InfoSection id="worum" title="Worum es geht">
                <p>
                    In der 6. Klasse beurteilen Sie jedes Kind gesamthaft und
                    empfehlen eine Abteilung der Sekundarschule. Im Gespräch mit
                    den Eltern und dem Kind kommt es zu einem gemeinsamen
                    Entscheid. Ziel ist eine Zuteilung, die den Fähigkeiten des
                    Kindes entspricht und einen guten Start ermöglicht.
                </p>
            </InfoSection>

            <InfoSection id="schritte" title="Die Schritte im Überblick">
                <ol className="flex flex-col gap-3">
                    {STEPS.map((step, i) => (
                        <li key={step.title} className="flex gap-3">
                            <span
                                aria-hidden="true"
                                className="flex size-7 shrink-0 items-center justify-center rounded-full bg-info-soft text-sm font-semibold"
                            >
                                {i + 1}
                            </span>
                            <div>
                                <p className="font-medium">
                                    {step.title}{' '}
                                    <span className="font-normal text-muted-foreground">
                                        · {step.when}
                                    </span>
                                </p>
                                <p>{step.text}</p>
                            </div>
                        </li>
                    ))}
                </ol>
            </InfoSection>

            <InfoSection id="registry" title="So arbeiten Sie mit Registry">
                <p>
                    Die Sekundarschule schickt Ihnen einen persönlichen Link für
                    Ihre Klasse. Nach dem Öffnen erhalten Sie einen Code per
                    E-Mail. Ein eigenes Konto brauchen Sie nicht. Die Formulare
                    sind vorausgefüllt, Sie ergänzen sie im Gespräch und lassen
                    sie unterschreiben: immer auf dem Ausdruck, je nach
                    Einstellung der Schule zusätzlich digital.
                </p>
            </InfoSection>

            <Alert
                variant="info"
                title="Ausführlicher Leitfaden nur angemeldet"
            >
                Kriterien der Gesamtbeurteilung, Abteilungen und Stufen,
                Gesprächsvorbereitung, Vorgehen bei Uneinigkeit, Termine,
                Formulare und Rechtsgrundlagen finden Sie nach der Anmeldung
                über den Link Ihrer Klasse.{' '}
                <Link href="/uebertritt/leitfaden" className="underline">
                    Zum Leitfaden
                </Link>
            </Alert>

            <InfoSection id="kontakt" title="Kontakt">
                <p>
                    Bei Fragen zum Übertritt wenden Sie sich an die
                    Schulverwaltung der Sekundarschule.
                </p>
                <SchoolAddress school={school} />
            </InfoSection>
        </InfoLayout>
    );
}
