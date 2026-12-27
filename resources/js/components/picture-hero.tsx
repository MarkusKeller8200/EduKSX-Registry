import { Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { ChevronLeft } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ClassicBand } from '@/components/classic-band';
import { FOCUS_RING } from '@/lib/focus';

/**
 * Seitenkopf mit Bild: Überzeile und Titel links, das Bild läuft rechts hinter dem Text aus. Das Bild ist Schmuck
 * (leerer Alternativtext); auf dem Handy steht es über dem Text. Farben und Titelschrift folgen dem gewählten Stil. Im
 * Stil «Klassisch» steht dafür das ursprüngliche Kopfband ohne Bild.
 */
export function PictureHero(props: PictureHeroProps) {
    return useStil() === 'klassisch' ? (
        <ClassicBand {...props} />
    ) : (
        <PictureHeader {...props} />
    );
}

type PictureHeroProps = {
    /** Überzeile, z. B. «Primarschulgemeinde» */
    eyebrow?: string;
    title: string;
    /** Adresse des Bildes, am besten 5:2 mit dem Motiv rechts */
    image: string;
    /** Rücksprung zur übergeordneten Seite */
    back?: { href: string; label: string };
    badges?: ReactNode;
    /** Aktion unter dem Titel, z. B. «Stammdaten bearbeiten» */
    action?: ReactNode;
    /** Symbolknöpfe und Menü oben rechts auf dem Bild */
    tools?: ReactNode;
    /** `low`: niedriger, wenn der Inhalt darunter wichtiger ist */
    size?: 'normal' | 'low';
};

function PictureHeader({
    eyebrow,
    title,
    image,
    back,
    badges,
    action,
    tools,
    size = 'normal',
}: PictureHeroProps) {
    return (
        // ohne overflow-hidden: Ein Menü in `tools` ragt über den Kopf hinaus
        <header
            data-slot="picture-hero"
            className={cn(
                'relative flex flex-col rounded-xl border border-border bg-(--stil-hero) bg-(image:--stil-hero-bild) sm:flex-row sm:items-center',
                size === 'low' ? 'sm:min-h-44' : 'sm:min-h-64 lg:min-h-72',
            )}
        >
            <img
                src={image}
                alt=""
                className={cn(
                    'w-full rounded-t-xl mask-b-from-70% mask-b-to-100% object-cover object-[85%_100%] dark:brightness-75',
                    'sm:absolute sm:inset-y-0 sm:right-0 sm:h-full sm:w-3/4 sm:rounded-tl-none sm:rounded-r-xl sm:mask-b-from-100% sm:mask-l-from-55% sm:mask-l-to-100%',
                    size === 'low' ? 'h-28' : 'h-36',
                )}
            />
            <div
                className={cn(
                    'relative flex min-w-0 flex-col gap-3 px-5 pt-1 pb-5',
                    // schmaler Kopf: lange Titel umbrechen, statt über das Bild zu laufen (Kontrast im Dunkeln)
                    size === 'low'
                        ? 'sm:max-w-[45%] sm:px-8 sm:py-5'
                        : 'sm:max-w-[55%] sm:p-8',
                )}
            >
                {back ? (
                    <Link
                        href={back.href}
                        className={cn(
                            'inline-flex w-fit items-center gap-1 rounded-sm text-sm text-foreground hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        <ChevronLeft className="size-4" aria-hidden />
                        {back.label}
                    </Link>
                ) : null}
                <div className="flex flex-col gap-1">
                    {eyebrow ? (
                        <p className="text-sm font-semibold tracking-[0.2em] text-link uppercase">
                            {eyebrow}
                        </p>
                    ) : null}
                    <h1
                        className={cn(
                            'font-title font-bold tracking-tight wrap-anywhere hyphens-auto',
                            size === 'low'
                                ? 'text-3xl lg:text-4xl'
                                : 'text-3xl sm:text-4xl lg:text-5xl',
                        )}
                    >
                        {title}
                    </h1>
                </div>
                {badges ? (
                    <div className="flex flex-wrap items-center gap-2">
                        {badges}
                    </div>
                ) : null}
                {action}
            </div>
            {tools ? (
                <div className="absolute top-3 right-3 flex gap-1 rounded-lg border border-border bg-card p-1 text-card-foreground">
                    {tools}
                </div>
            ) : null}
        </header>
    );
}
