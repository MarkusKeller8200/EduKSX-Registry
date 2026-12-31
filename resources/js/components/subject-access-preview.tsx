import { Alert, Button, Dialog } from '@eduksx/ui';
import { useEffect, useId, useRef } from 'react';
import type { ReactNode } from 'react';

type Field = { label: string; value: string | number };

/** Inhalt der Datei, wie ihn `SubjectAccessReport` zusammenstellt */
export type SubjectAccessContent = {
    notices: string[];
    categories: {
        key: string;
        title: string;
        purpose: string;
        legal_basis: string;
        retention: string;
        retention_note?: string;
        status_label: string;
        entries: Field[][];
    }[];
    recipients: string[];
    not_included: string[];
};

function Part({ title, children }: { title: string; children: ReactNode }) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="flex flex-col gap-2 border-t border-border pt-4"
        >
            <h3 id={id} className="font-semibold wrap-anywhere">
                {title}
            </h3>
            {children}
        </section>
    );
}

const Lines = ({ lines }: { lines: string[] }) => (
    <ul className="list-disc pl-5 text-sm">
        {lines.map((line) => (
            <li key={line} className="wrap-anywhere">
                {line}
            </li>
        ))}
    </ul>
);

/** Vorschau der Auskunft (#1022): derselbe Inhalt wie in der Datei, nur auf dem Bildschirm. */
export function SubjectAccessPreview({
    content,
    onClose,
}: {
    content: SubjectAccessContent;
    onClose: () => void;
}) {
    const start = useRef<HTMLDivElement>(null);
    // Der einzige Knopf steht ganz unten: Fokus auf den Anfang und zurückrollen, damit die Vorschau oben beginnt
    useEffect(() => {
        start.current?.focus({ preventScroll: true });
        for (
            let box: HTMLElement | null = start.current;
            box !== null && box !== document.body;
            box = box.parentElement
        ) {
            box.scrollTop = 0;
        }
    }, []);

    return (
        <Dialog
            open
            size="lg"
            onOpenChange={(open) => (open ? undefined : onClose())}
            title="Vorschau der Auskunft"
            description="Genau diese Angaben kommen in die Datei. Das Öffnen der Vorschau steht im Protokoll."
            footer={
                <Button variant="outline" onClick={onClose}>
                    Vorschau schliessen
                </Button>
            }
        >
            <div
                ref={start}
                tabIndex={-1}
                className="flex flex-col gap-4 outline-none"
            >
                <Alert variant="info">
                    Bitte auf Angaben über Dritte achten, bevor Sie die Datei
                    herunterladen.
                </Alert>
                {content.categories.map((category) => (
                    <Part key={category.key} title={category.title}>
                        {category.retention_note ? (
                            <p className="text-sm italic">
                                {category.retention_note}
                            </p>
                        ) : null}
                        {category.entries.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {category.status_label}
                            </p>
                        ) : (
                            category.entries.map((entry, index) => (
                                <dl
                                    key={index}
                                    className="grid gap-x-4 gap-y-1 rounded-md bg-muted/60 p-3 text-sm sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
                                >
                                    {entry.map((field, position) => (
                                        <div
                                            key={position}
                                            className="contents"
                                        >
                                            <dt className="wrap-anywhere text-muted-foreground">
                                                {field.label}
                                            </dt>
                                            <dd className="wrap-anywhere whitespace-pre-line max-sm:mb-1">
                                                {field.value}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            ))
                        )}
                        <p className="text-xs text-muted-foreground">
                            Zweck: {category.purpose}
                            <br />
                            Rechtsgrundlage: {category.legal_basis}
                            <br />
                            Löschfrist: {category.retention}
                        </p>
                    </Part>
                ))}
                {content.recipients.length > 0 ? (
                    <Part title="Empfänger ausserhalb der Registry">
                        <Lines lines={content.recipients} />
                    </Part>
                ) : null}
                <Part title="Nicht enthalten">
                    <Lines lines={content.not_included} />
                </Part>
                <Part title="Hinweise in der Datei">
                    <Lines lines={content.notices} />
                </Part>
            </div>
        </Dialog>
    );
}
