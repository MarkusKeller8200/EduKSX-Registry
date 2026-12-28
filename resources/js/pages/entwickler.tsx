import { Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import ExternalLink from '@/components/external-link';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

const link = cn('underline underline-offset-4', FOCUS_RING);
const list = 'list-disc space-y-2 pl-6';

/** Öffentliche Entwicklerhinweise (#397, W3): ohne Geheimnisse, interne Adressen und Personendaten. */
export default function Entwickler({ repository }: { repository: string }) {
    return (
        <InfoLayout
            title="Entwickler"
            lead="Für alle, die die Registry anbinden, selbst betreiben oder weiterentwickeln."
        >
            <InfoSection id="aufbau" title="Aufbau">
                <ul className={list}>
                    <li>
                        Der Server läuft mit PHP und Laravel. Die Daten liegen
                        in PostgreSQL oder SQLite.
                    </li>
                    <li>
                        Die Oberfläche ist mit React, TypeScript und Inertia
                        gebaut. Knöpfe, Farben und Seitenleiste kommen aus der
                        Bibliothek <code>@eduksx/ui</code>.
                    </li>
                    <li>
                        Anmeldung, Protokoll und weitere gemeinsame Teile kommen
                        aus dem Paket <code>eduksx/core</code>.
                    </li>
                </ul>
            </InfoSection>
            <InfoSection id="einstieg" title="Einstieg">
                <ul className={list}>
                    <li>
                        <ExternalLink href={repository}>
                            Quellcode auf GitHub
                        </ExternalLink>
                        : Die Startseite dort zeigt, wie Sie die Registry
                        einrichten.
                    </li>
                    <li>
                        <ExternalLink
                            href={`${repository}/blob/main/DEPLOY.md`}
                        >
                            Anleitung zum Betrieb
                        </ExternalLink>
                    </li>
                    <li>
                        <ExternalLink
                            href={`${repository}/blob/main/CONTRIBUTING.md`}
                        >
                            Anleitung zum Mitarbeiten
                        </ExternalLink>
                    </li>
                </ul>
                <p>
                    Testen Sie nur mit erfundenen Daten. Echte Angaben zu
                    Kindern oder Lehrpersonen gehören nie in Tests, Bilder oder
                    Meldungen.
                </p>
            </InfoSection>
            <InfoSection id="api" title="Anbinden">
                <p>
                    Was andere Programme austauschen können, steht unter{' '}
                    <Link href="/api/docs" className={link}>
                        API
                    </Link>
                    . Die Schnittstelle ist noch ein Entwurf.
                </p>
            </InfoSection>
            <InfoSection id="sicherheit" title="Sicherheitslücke gefunden?">
                <p>
                    Melden Sie sie vertraulich und nicht als öffentliche
                    Meldung. Der Weg steht in den{' '}
                    <ExternalLink href={`${repository}/blob/main/SECURITY.md`}>
                        Sicherheitshinweisen
                    </ExternalLink>
                    .
                </p>
            </InfoSection>
        </InfoLayout>
    );
}
