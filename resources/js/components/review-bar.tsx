import { Link } from '@inertiajs/react';
import { Alert, Button, buttonClasses } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import {
    REVIEW_SCOPE,
    REVIEW_STATUS,
    ReviewBadge,
    isPending,
} from '@/components/review-badge';
import { TextLink } from '@/components/text-link';
import { useFooterHeight } from '@/hooks/use-footer-height';
import type { ReviewQueue, ReviewStatus } from '@/types/form-review';

/**
 * Leiste des Prüfmodus (#691) unten auf der Seite des Kindes: bestätigen, rückfragen oder überspringen und gleich weiter
 * zum nächsten Formular der Auswahl. Bleibt beim Blättern sichtbar.
 */
export function ReviewBar({
    queue,
    state,
    editable,
    decisionsVisible,
    error,
    busy,
    ready,
    onReviewed,
    onQuery,
}: {
    queue: ReviewQueue;
    state: ReviewStatus;
    /** Schreibrecht und laufende Einschulung */
    editable: boolean;
    /** Zuteilung und Elternerklärung sichtbar (eigenes Leserecht) */
    decisionsVisible: boolean;
    error?: string;
    busy: boolean;
    /** kurz nach dem Wechsel gesperrt (Doppelklick) */
    ready: boolean;
    onReviewed: () => void;
    onQuery: () => void;
}) {
    const review = editable && isPending(state);
    const next = queue.next_url;
    const bottom = useFooterHeight();

    return (
        <section
            aria-label="Prüfmodus"
            style={{ bottom }}
            className="sticky z-(--layer-raised) -mx-4 flex flex-col gap-3 border-t border-border bg-background/95 px-4 py-3 backdrop-blur-sm sm:-mx-6 sm:px-6"
        >
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <ReviewBadge state={state} />
                    <span>
                        {queue.pending === 0
                            ? 'Nichts mehr zu prüfen'
                            : `Noch ${queue.pending} zu prüfen`}
                    </span>
                    <TextLink href={queue.list_url}>Zur Liste</TextLink>
                </div>
                <ButtonRow className="ml-auto max-sm:grid max-sm:grid-cols-2 sm:w-fit max-sm:[&>:last-child:nth-child(odd)]:col-span-2">
                    {next !== null ? (
                        <Link
                            href={next}
                            className={buttonClasses({
                                variant: review ? 'outline' : 'default',
                            })}
                        >
                            {review ? 'Überspringen' : 'Nächstes Formular'}
                        </Link>
                    ) : null}
                    {review ? (
                        <>
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={onQuery}
                            >
                                Rückfrage …
                            </Button>
                            <Button
                                loading={busy}
                                disabled={!ready}
                                onClick={onReviewed}
                            >
                                {next !== null
                                    ? 'Geprüft und nächstes Formular'
                                    : 'Geprüft und zur Liste'}
                            </Button>
                        </>
                    ) : null}
                </ButtonRow>
            </div>
            {review && !decisionsVisible ? (
                <p className="text-sm text-muted-foreground">{REVIEW_SCOPE}</p>
            ) : (
                <p className="text-sm text-muted-foreground max-sm:sr-only">
                    {REVIEW_STATUS[state].meaning}
                </p>
            )}
        </section>
    );
}
