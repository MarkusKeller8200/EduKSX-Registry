import { Link } from '@inertiajs/react';
import { Alert, cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

type Props = {
    api: {
        version: string;
        /** Entwurf: keine Operation ist freigeschaltet */
        draft: boolean;
        groups: {
            name: string;
            description: string;
            operations: {
                method: string;
                path: string;
                summary: string;
                ability: string | null;
            }[];
        }[];
    };
};

const link = cn('underline underline-offset-4', FOCUS_RING);

/**
 * API-Beschreibung (#397, W2) aus der OpenAPI-Datei. Scalar mit «Ausprobieren» und Postman (API-Standard D4) folgen mit
 * der ersten freigeschalteten Operation: Heute gäbe es nichts auszuprobieren.
 */
export default function ApiDocs({ api }: Props) {
    return (
        <InfoLayout
            title="API"
            lead="Wie andere Programme mit der Registry Daten austauschen können."
        >
            {api.draft ? (
                <Alert variant="info" title="Entwurf">
                    Diese Schnittstelle ist geplant und noch nicht
                    eingeschaltet. Aufrufe sind heute nicht möglich.
                </Alert>
            ) : null}
            <InfoSection id="einstieg" title="Einstieg">
                <p>
                    Die Beschreibung (Version {api.version}) folgt dem Standard
                    OpenAPI 3.1. Programme lesen sie als{' '}
                    <a href="/openapi/registry-v1.json" className={link}>
                        JSON-Datei
                    </a>
                    .
                </p>
            </InfoSection>
            <InfoSection id="anmeldung" title="Anmeldung und Schutz">
                <ul className="list-disc space-y-2 pl-6">
                    <li>
                        Die API verlangt eine Anmeldung über EduKSX-Ident mit
                        zweitem Faktor.
                    </li>
                    <li>
                        Es gelten dieselben Rechte wie in der Oberfläche. Das
                        nötige Recht steht bei jeder Operation.
                    </li>
                    <li>
                        Wer Angaben zu einem Kind liest, steht danach im
                        Protokoll.
                    </li>
                </ul>
            </InfoSection>
            <InfoSection id="lizenz" title="Lizenz der Daten">
                <p>
                    Die Daten sind nicht zur Weiterverwendung freigegeben: Es
                    sind Personendaten. Mehr dazu unter{' '}
                    <Link href="/rechtliches#daten" className={link}>
                        Rechtliches
                    </Link>
                    .
                </p>
            </InfoSection>
            {api.groups.map((group, index) => (
                <InfoSection
                    key={group.name}
                    id={`gruppe-${index + 1}`}
                    title={group.name}
                >
                    {group.description !== '' ? (
                        <p>{group.description}</p>
                    ) : null}
                    <ul className="flex flex-col gap-3">
                        {group.operations.map((operation) => (
                            <li
                                key={`${operation.method} ${operation.path}`}
                                className="flex flex-col gap-1 rounded-md border border-border p-3"
                            >
                                <span>{operation.summary}</span>
                                <code className="text-sm break-all">
                                    <strong>{operation.method}</strong>{' '}
                                    {operation.path}
                                </code>
                                {operation.ability !== null ? (
                                    <span className="text-sm text-muted-foreground">
                                        Recht: <code>{operation.ability}</code>
                                    </span>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                </InfoSection>
            ))}
        </InfoLayout>
    );
}
