import { buttonClasses } from '@eduksx/ui';
import { Eye, FileDown, FileText, FileUp } from '@eduksx/ui/lucide';
import { DOCUMENT_PATH } from '@/lib/document-path';

export type FormDocument = {
    label: string;
    /** Adresse des PDF, mit oder ohne Abfrage */
    href: string;
    /** Datei mit Platzhaltern zum Hochladen bei DeepSign (#825, Auflage 2196) */
    upload?: boolean;
    /** Blatt auch mit der AHV-Nummer zur Kontrolle (#1081); jeder Abruf wird protokolliert */
    withNumber?: boolean;
};

type Person = {
    position: number;
    name: string;
    /** «keine Zustellung»: kein vorausgefülltes Blatt (Auflage 2192) */
    no_delivery?: boolean;
};

const withQuery = (href: string, query: string): string =>
    `${href}${href.includes('?') ? '&' : '?'}${query}`;

/** Blätter der Personaldaten V8: vollständig und je erziehungsberechtigte Person ein eigenes. */
export function personalDocuments(
    base: string,
    persons: Person[],
    withNumber = false,
    /** geschützte Kontaktangaben: auf dem Blatt für eine Person fehlt die Nummer */
    contactsProtected = false,
): FormDocument[] {
    return [
        {
            label: 'Personaldaten (vollständig)',
            href: `${base}/personaldaten.pdf`,
            withNumber,
        },
        ...persons
            .filter((person) => !person.no_delivery && person.name !== '')
            .map((person) => ({
                label: `Personaldaten für ${person.name}`,
                href: `${base}/personaldaten.pdf?person=${person.position}`,
                withNumber: withNumber && !contactsProtected,
            })),
    ];
}

/** Zuteilungsentscheid 1 oder 2; die Blätter vor V8 sind jene des VSA. */
export function decisionDocument(
    base: string,
    stage: 1 | 2,
    v8: boolean,
    upload = false,
): FormDocument {
    return {
        label: `Zuteilungsentscheid ${stage}${v8 ? '' : ' (VSA)'}`,
        href: `${base}/entscheid-${stage === 2 ? DOCUMENT_PATH.ze2 : DOCUMENT_PATH.ze1}.pdf`,
        upload,
    };
}

/**
 * PDF eines Kindes, je Blatt mit Vorschau und Dokument (#825). Die Vorschau trägt einen Vermerk und keinen Dokumentcode; sie lässt
 * sich nicht mit dem gültigen Blatt verwechseln.
 */
export function FormDocuments({ documents }: { documents: FormDocument[] }) {
    if (documents.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-col divide-y divide-border rounded-lg border border-border bg-card">
            {documents.map(({ label, href, upload, withNumber }) => (
                <li
                    key={href}
                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                >
                    <span className="flex min-w-0 items-center gap-3 text-sm font-medium">
                        <FileText
                            aria-hidden
                            className="size-5 shrink-0 text-primary"
                        />
                        <span className="min-w-0 break-words">{label}</span>
                    </span>
                    <span className="flex flex-wrap gap-2">
                        {[
                            {
                                text: 'Vorschau',
                                query: 'vorschau=1',
                                Icon: Eye,
                            },
                            { text: 'PDF', query: null, Icon: FileDown },
                            ...(withNumber
                                ? [
                                      {
                                          text: 'PDF mit AHV-Nummer',
                                          query: 'ahv=1',
                                          Icon: FileDown,
                                      },
                                  ]
                                : []),
                            ...(upload
                                ? [
                                      {
                                          text: 'Für DeepSign',
                                          query: 'ausgabe=deepsign',
                                          Icon: FileUp,
                                      },
                                  ]
                                : []),
                        ].map(({ text, query, Icon }) => (
                            <a
                                key={text}
                                href={
                                    query === null
                                        ? href
                                        : withQuery(href, query)
                                }
                                target="_blank"
                                rel="noreferrer noopener"
                                aria-label={`${text}: ${label}`}
                                className={buttonClasses({
                                    variant: 'outline',
                                    className: 'min-w-28 justify-center',
                                })}
                            >
                                <Icon aria-hidden />
                                {text}
                            </a>
                        ))}
                    </span>
                </li>
            ))}
        </ul>
    );
}
