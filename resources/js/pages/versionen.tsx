import { usePage } from '@inertiajs/react';
import { Badge } from '@eduksx/ui';
import ExternalLink from '@/components/external-link';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type Props = {
    releases: { version: string; date: string; notes: string[] }[];
    /** Letzte veröffentlichte Version (VERSION) */
    current: string;
    changelogUrl: string;
};

/** Versionshinweise in Einfacher Sprache (#397, W1), aus «In Kürze» im CHANGELOG.md. */
export default function Versionen({ releases, current, changelogUrl }: Props) {
    const { footer } = usePage<SharedProps>().props;

    return (
        <InfoLayout
            title="Versionen"
            lead="Das ist neu in der Registry, Version für Version."
        >
            <p className="max-w-prose">
                Hier läuft die Version {footer.version}. Alle Änderungen mit
                Einzelheiten stehen in den{' '}
                <ExternalLink href={changelogUrl}>
                    vollständigen Versionshinweisen
                </ExternalLink>
                .
            </p>
            {releases.map((release) => (
                <InfoSection
                    key={release.version}
                    id={`version-${release.version.replaceAll('.', '-')}`}
                    title={`Version ${release.version}`}
                >
                    <p className="flex flex-wrap items-center gap-2 text-muted-foreground">
                        {formatDate(release.date)}
                        {release.version === current ? (
                            <Badge variant="info">Aktuell</Badge>
                        ) : null}
                    </p>
                    {release.notes.length > 0 ? (
                        <ul className="list-disc space-y-2 pl-6">
                            {release.notes.map((note) => (
                                <li key={note}>{note}</li>
                            ))}
                        </ul>
                    ) : (
                        <p>
                            Die Einzelheiten stehen in den vollständigen
                            Versionshinweisen.
                        </p>
                    )}
                </InfoSection>
            ))}
        </InfoLayout>
    );
}
