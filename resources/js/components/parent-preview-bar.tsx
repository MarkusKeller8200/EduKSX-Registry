import { Link, router } from '@inertiajs/react';
import { Button, buttonClasses, cn, Dialog } from '@eduksx/ui';
import { ArrowLeft, Eye } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import { blockedInPreview } from '@/lib/parent-preview';

/**
 * Leiste «Vorschau» über den Elternseiten in der Verwaltung (#913, U141). Solange sie steht, geht keine Aktion ab: Statt zu senden, erscheint
 * ein Hinweis (Auflage 2301). Sie bleibt deutsch, auch wenn die Seite eine andere Sprache zeigt.
 */
export default function ParentPreviewBar({
    widthClassName,
}: {
    /** Breite und Ausrichtung wie der Inhalt der Seite */
    widthClassName: string;
}) {
    const [blocked, setBlocked] = useState(false);
    useEffect(
        () =>
            router.on('before', ({ detail: { visit } }) => {
                if (blockedInPreview(visit.method, visit.url.pathname)) {
                    // im Hintergrund vorausgeladene Seiten ohne Hinweis
                    if (!visit.prefetch) {
                        setBlocked(true);
                    }

                    return false;
                }
            }),
        [],
    );

    return (
        <section
            lang="de-CH"
            aria-label="Vorschau"
            className="border-b border-border bg-accent text-accent-foreground print:hidden"
        >
            <div
                className={cn(
                    'flex w-full flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2 sm:px-6',
                    widthClassName,
                )}
            >
                <p className="flex min-w-0 flex-1 basis-64 items-start gap-3 text-sm">
                    <Eye
                        className="size-5 shrink-0 text-primary-mark"
                        aria-hidden
                    />
                    <span>
                        <strong>
                            Vorschau: So sehen die Eltern diese Seite.
                        </strong>{' '}
                        Beispielfamilie, keine echten Daten. Eingaben werden
                        nicht gespeichert.
                    </span>
                </p>
                <Link
                    href="/verwaltung/einschulung/elternzugaenge"
                    className={buttonClasses({
                        variant: 'outline',
                        className: 'min-h-11',
                    })}
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    Zurück zur Verwaltung
                </Link>
            </div>
            <Dialog
                open={blocked}
                onOpenChange={setBlocked}
                title="Nur eine Vorschau"
                description="Hier wird nichts gespeichert und nichts verschickt. Bei den Eltern geht die Eingabe an dieser Stelle an die Schule."
                footer={
                    <Button onClick={() => setBlocked(false)}>
                        Verstanden
                    </Button>
                }
            />
        </section>
    );
}
