import { Link } from '@inertiajs/react';
import { Badge, cn } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { ChevronLeft } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/**
 * Seitenkopf im Stil «Klassisch»: das ursprüngliche Kopfband ohne Bild, mit denselben Angaben wie `PictureHero`.
 * Rücksprung, Titel und Kennzeichen haben feste Plätze; was fehlt, bleibt leer. So ist das Band auf allen Seiten gleich
 * hoch.
 */
export function ClassicBand({
    eyebrow,
    title,
    subtitle,
    back,
    badges,
    action,
    tools,
}: {
    eyebrow?: string;
    title: ReactNode;
    /** steht wie die Überzeile bei den Kennzeichen */
    subtitle?: ReactNode;
    back?: { href: string; label: string };
    badges?: ReactNode;
    action?: ReactNode;
    tools?: ReactNode;
}) {
    return (
        <header
            data-slot="page-band"
            className="-mx-4 -mt-4 flex flex-col gap-2 border-b border-border bg-muted/60 px-4 py-5 sm:-mx-6 sm:-mt-6 sm:px-6"
        >
            <div className="flex min-h-5 items-center">
                {back ? (
                    <Link
                        href={back.href}
                        className={cn(
                            'inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground',
                            FOCUS_RING,
                        )}
                    >
                        <ChevronLeft className="size-4" aria-hidden />
                        {back.label}
                    </Link>
                ) : null}
            </div>
            <div className="flex min-h-10 flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <h1 className="min-w-0 text-2xl font-semibold tracking-tight wrap-anywhere hyphens-auto">
                    {title}
                </h1>
                {action || tools ? (
                    <ButtonRow className="ml-auto max-sm:w-auto max-sm:flex-col sm:w-fit">
                        {action}
                        {tools}
                    </ButtonRow>
                ) : null}
            </div>
            <div className="flex min-h-6 flex-wrap items-center gap-2">
                {eyebrow ? <Badge variant="outline">{eyebrow}</Badge> : null}
                {subtitle ? <Badge variant="outline">{subtitle}</Badge> : null}
                {badges}
            </div>
        </header>
    );
}
