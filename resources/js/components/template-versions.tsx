import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Badge, Button } from '@eduksx/ui';
import { useState } from 'react';
import { InputWindow } from '@/components/input-window';
import { PageSection } from '@/components/page-layout';
import TemplateBlocks from '@/components/template-preview';
import type { Block } from '@/components/template-preview';

export type TemplateVersion = {
    id: string;
    /** Zeitpunkt nach ISO 8601 */
    saved_at: string;
    /** geltende Fassung */
    current: boolean;
};

const dateTime = new Intl.DateTimeFormat('de-CH', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    timeZone: 'Europe/Zurich',
});

/**
 * Frühere Fassungen einer Dokumentvorlage (#642): ansehen, in den Editor übernehmen, löschen. Übernehmen speichert nicht;
 * gespeichert wird bewusst mit «Vorlage speichern».
 */
export function TemplateVersions({
    url,
    versions,
    keep,
    changed,
    disabled,
    onRestore,
}: {
    /** Adresse der Vorlage */
    url: string;
    versions: TemplateVersion[];
    keep: number;
    /** ungespeicherte Änderungen im Editor */
    changed: boolean;
    disabled: boolean;
    onRestore: (body: string) => void;
}) {
    const [shown, setShown] = useState<{
        version: TemplateVersion;
        body: string;
        blocks: Block[];
    } | null>(null);
    const [removing, setRemoving] = useState<TemplateVersion | null>(null);
    const [failed, setFailed] = useState(false);

    const show = async (version: TemplateVersion) => {
        setFailed(false);
        try {
            const response = await fetch(`${url}/fassungen/${version.id}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const data = (await response.json()) as {
                body: string;
                blocks: Block[];
            };
            setShown({ version, ...data });
        } catch {
            setFailed(true);
        }
    };

    return (
        <PageSection
            number={2}
            title="Frühere Fassungen"
            description={`Registry behält die letzten ${keep} Fassungen, ohne zu zeigen, wer sie gespeichert hat.`}
            panel={false}
        >
            {failed ? (
                <Alert variant="destructive">
                    Die Fassung lässt sich nicht laden. Laden Sie die Seite neu.
                </Alert>
            ) : null}
            {versions.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Noch keine. Mit dem nächsten Speichern entsteht die erste.
                </p>
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                    {versions.map((version) => {
                        const time = dateTime.format(
                            new Date(version.saved_at),
                        );

                        return (
                            <li
                                key={version.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3"
                            >
                                <time
                                    dateTime={version.saved_at}
                                    className="font-medium"
                                >
                                    {time}
                                </time>
                                {version.current ? (
                                    <Badge variant="info">gilt jetzt</Badge>
                                ) : null}
                                <div className="ml-auto flex flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        aria-label={`Fassung vom ${time} ansehen`}
                                        onClick={() => void show(version)}
                                    >
                                        Ansehen
                                    </Button>
                                    {version.current ? null : (
                                        <Button
                                            variant="outline"
                                            aria-label={`Fassung vom ${time} löschen`}
                                            onClick={() => setRemoving(version)}
                                        >
                                            Löschen …
                                        </Button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            <InputWindow
                open={shown !== null}
                onOpenChange={(open) => (open ? undefined : setShown(null))}
                title={
                    shown
                        ? `Fassung vom ${dateTime.format(new Date(shown.version.saved_at))}`
                        : ''
                }
                description="Vorschau mit erfundenen Werten"
                size="lg"
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setShown(null)}
                        >
                            Schliessen
                        </Button>
                        <Button
                            disabled={disabled}
                            onClick={() => {
                                if (shown) {
                                    onRestore(shown.body);
                                    setShown(null);
                                }
                            }}
                        >
                            In den Editor übernehmen
                        </Button>
                    </>
                }
            >
                {shown ? (
                    <div className="flex flex-col gap-4">
                        {changed ? (
                            <Alert variant="warning">
                                Beim Übernehmen ersetzt diese Fassung Ihre noch
                                nicht gespeicherten Änderungen.
                            </Alert>
                        ) : null}
                        <TemplateBlocks blocks={shown.blocks} />
                    </div>
                ) : null}
            </InputWindow>
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => (open ? undefined : setRemoving(null))}
                title="Fassung löschen?"
                description="Sie lässt sich danach nicht wiederherstellen."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    const id = removing?.id;
                    setRemoving(null);
                    router.delete(`${url}/fassungen/${id}`, {
                        preserveScroll: true,
                        preserveState: true,
                    });
                }}
            />
        </PageSection>
    );
}
