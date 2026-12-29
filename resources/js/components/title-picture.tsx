import { usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { SeasonPicture } from '@/components/season-picture';
import { useSeason } from '@/hooks/use-season';
import {
    TITLE_PAGES,
    TITLE_PICTURES,
    type TitlePageKey,
    type TitlePictureKey,
} from '@/lib/title-pictures';
import type { SharedProps } from '@/types/shared';

export type ShownPicture =
    | { motif: TitlePictureKey; image?: undefined }
    | { image: string; motif?: undefined };

/** Bilder je Seite: die Wahl der Administration (#932), sonst die Vorgabe. */
export function useTitlePictures(): (page: TitlePageKey) => ShownPicture {
    const { titlePictures } = usePage<SharedProps>().props;

    return (page) =>
        titlePictures?.[page] ?? { motif: TITLE_PAGES[page].motif };
}

/** Titelbild: Zeichnung in der Jahreszeit oder eigenes Bild. Reiner Schmuck, Ausschnitt in beiden Fällen gleich. */
export function TitlePicture({
    shown,
    still,
    className,
}: {
    shown: ShownPicture;
    /** wie bei `SeasonPicture`; ohne Angabe gilt die Wahl der Person */
    still?: 'fest';
    className?: string;
}) {
    const { season, paused } = useSeason();

    return shown.image !== undefined ? (
        <img
            src={shown.image}
            alt=""
            className={cn('object-cover object-[85%_100%]', className)}
        />
    ) : (
        <SeasonPicture
            picture={TITLE_PICTURES[shown.motif]}
            season={season}
            still={still ?? paused}
            className={className}
        />
    );
}
