import { usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import type { CSSProperties } from 'react';
import { SeasonParts, SeasonPicture } from '@/components/season-picture';
import { useSeason } from '@/hooks/use-season';
import { TITLE_FORMAT } from '@/lib/crop-image';
import {
    TITLE_PAGES,
    TITLE_PICTURES,
    type TitlePageKey,
    type TitlePictureKey,
} from '@/lib/title-pictures';
import type { SharedProps } from '@/types/shared';

export type ShownPicture =
    | { motif: TitlePictureKey; image?: undefined }
    | { image: string; animated?: boolean; motif?: undefined };

/** Zeichnung oder Bild mit bewegter Jahreszeit: Dann gehört das Symbol zum Wechseln dazu. */
export const hasSeason = (shown: ShownPicture) =>
    shown.motif !== undefined || shown.animated === true;

/** Bilder je Seite: die Wahl der Administration (#932), sonst die Vorgabe. */
export function useTitlePictures(): (page: TitlePageKey) => ShownPicture {
    const { titlePictures } = usePage<SharedProps>().props;

    return (page) =>
        titlePictures?.[page] ?? { motif: TITLE_PAGES[page].motif };
}

/** Titelbild: Zeichnung in der Jahreszeit oder eigenes Bild, auf Wunsch mit der Bewegung der Jahreszeit darüber. Reiner Schmuck, Ausschnitt in beiden Fällen gleich. */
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

    if (shown.image !== undefined && shown.animated) {
        const quiet = still ?? paused;

        return (
            <span
                aria-hidden
                data-slot="season-image"
                data-season={season}
                data-ruhig={quiet === 'fest' ? 'fest' : quiet ? '' : undefined}
                className={cn('titelbild', className)}
            >
                <span
                    className="titelbild-buehne"
                    style={{ '--format': TITLE_FORMAT } as CSSProperties}
                >
                    <img src={shown.image} alt="" />
                    <SeasonParts season={season} />
                </span>
            </span>
        );
    }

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
