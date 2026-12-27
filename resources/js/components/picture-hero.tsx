import { Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { ChevronLeft } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ClassicBand } from '@/components/classic-band';
import { SeasonControl } from '@/components/season-control';
import { SeasonPicture } from '@/components/season-picture';
import { useSeason } from '@/hooks/use-season';
import { FOCUS_RING } from '@/lib/focus';
import { TITLE_PICTURES, type TitlePictureKey } from '@/lib/title-pictures';

/** Bild über dem Text (schmal) bzw. rechts dahinter, zum Text hin auslaufend */
const PICTURE_CLASS =
    'h-28 w-full rounded-t-xl mask-b-from-70% mask-b-to-100% dark:brightness-75 lg:h-full lg:rounded-tl-none lg:rounded-r-xl lg:mask-b-from-100% lg:mask-l-from-55% lg:mask-l-to-100%';

/** Schriftgrösse nach der Breite des Textfelds, damit die Titel der Seiten auf zwei Zeilen Platz haben */
const TITLE_CLASS =
    'font-title text-[clamp(1.5rem,10cqi,2.25rem)] leading-[1.15] font-bold tracking-tight';

/**
 * Seitenkopf mit Bild: Überzeile und Titel links, das Bild läuft rechts hinter dem Text aus. Das Bild ist Schmuck
 * (leerer Alternativtext); auf Handy und Tablet steht es über dem Text. Farben und Titelschrift folgen dem gewählten Stil.
 * Das gezeichnete Bild folgt der Jahreszeit und bewegt sich; das Symbol unten rechts wechselt sie (#654).
 *
 * Der Kopf ist auf jeder Seite gleich hoch, damit beim Seitenwechsel nichts springt: Unsichtbare Platzhalter halten den Platz
 * des vollsten Kopfs frei (Rücksprung, Überzeile, zwei Titelzeilen, eine Zeile Kennzeichen und Aktion).
 *
 * Im Stil «Klassisch» steht dafür das ursprüngliche Kopfband ohne Bild.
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
    /** gezeichnetes Bild aus `lib/title-pictures.ts` */
    picture: TitlePictureKey;
    /** Adresse eines eigenen Bildes; ersetzt das gezeichnete, ohne Jahreszeit. Am besten 5:2 mit dem Motiv rechts */
    image?: string | null;
    /** Rücksprung zur übergeordneten Seite */
    back?: { href: string; label: string };
    badges?: ReactNode;
    /** Aktion neben den Kennzeichen, z. B. «Stammdaten bearbeiten» */
    action?: ReactNode;
    /** Symbolknöpfe und Menü oben rechts auf dem Bild */
    tools?: ReactNode;
};

function PictureHeader({
    eyebrow,
    title,
    picture,
    image = null,
    back,
    badges,
    action,
    tools,
}: PictureHeroProps) {
    const { season, paused } = useSeason();

    return (
        // ohne overflow-hidden: Ein Menü in `tools` ragt über den Kopf hinaus
        <header
            data-slot="picture-hero"
            className="relative flex flex-col rounded-xl border border-border bg-(--stil-hero) bg-(image:--stil-hero-bild) lg:flex-row lg:items-center"
        >
            <div className="relative lg:absolute lg:inset-y-0 lg:right-0 lg:w-3/4">
                {image === null ? (
                    <>
                        <SeasonPicture
                            picture={TITLE_PICTURES[picture]}
                            season={season}
                            still={paused}
                            className={PICTURE_CLASS}
                        />
                        {/* liegt auf dem Bild, ohne Einfluss auf die Höhe des Kopfs */}
                        <SeasonControl className="absolute right-3 bottom-3" />
                    </>
                ) : (
                    <img
                        src={image}
                        alt=""
                        className={cn(
                            'object-cover object-[85%_100%]',
                            PICTURE_CLASS,
                        )}
                    />
                )}
            </div>
            {/* schmal: lange Titel umbrechen, statt über das Bild zu laufen (Kontrast im Dunkeln) */}
            <div className="relative w-full px-5 pt-1 pb-5 lg:w-[45%] lg:px-8 lg:py-5">
                {/* Inhalt und Platzhalter liegen in derselben Zelle, der höhere bestimmt die Höhe */}
                <div className="@container grid *:col-start-1 *:row-start-1">
                    <div
                        aria-hidden
                        data-slot="picture-hero-placeholder"
                        className="pointer-events-none invisible flex flex-col gap-3 select-none"
                    >
                        <div className="h-5" />
                        <div className="flex flex-col gap-1">
                            <div className="h-5" />
                            <div className={TITLE_CLASS}>
                                &nbsp;
                                <br />
                                &nbsp;
                            </div>
                        </div>
                        <div className="h-9" />
                    </div>
                    <div className="flex min-w-0 flex-col gap-3">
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
                        ) : (
                            <div aria-hidden className="h-5" />
                        )}
                        <div className="flex flex-col gap-1">
                            {eyebrow ? (
                                <p className="text-sm font-semibold tracking-widest text-link uppercase">
                                    {eyebrow}
                                </p>
                            ) : (
                                <div aria-hidden className="h-5" />
                            )}
                            <h1
                                className={cn(
                                    TITLE_CLASS,
                                    'wrap-anywhere hyphens-auto',
                                )}
                            >
                                {title}
                            </h1>
                        </div>
                        {badges || action ? (
                            <div className="flex min-h-9 flex-wrap items-center gap-2">
                                {badges}
                                {action}
                            </div>
                        ) : null}
                    </div>
                </div>
            </div>
            {tools ? (
                <div className="absolute top-3 right-3 flex gap-1 rounded-lg border border-border bg-card p-1 text-card-foreground">
                    {tools}
                </div>
            ) : null}
        </header>
    );
}
