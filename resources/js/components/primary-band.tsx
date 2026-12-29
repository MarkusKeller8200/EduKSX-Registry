import { Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import { PictureBand } from '@/components/picture-band';
import type { TitlePageKey } from '@/lib/title-pictures';

/**
 * Seitenkopf der Schulverwaltung Primar (#851): in «Campus» mit Titelbild wie «Klassenlisten importieren», in «Klassisch» das
 * bisherige Kopfband.
 */
export function PrimaryBand({
    title,
    page,
    round,
    municipality,
    plain = false,
    back,
    actions,
    children,
}: {
    title: string;
    page: TitlePageKey;
    round?: string;
    municipality?: string | null;
    /** in «Klassisch» nur der Name, ohne «Schulgemeinde:» */
    plain?: boolean;
    back?: { href: string; label: string };
    actions?: ReactNode;
    children?: ReactNode;
}) {
    const classic = useStil() === 'klassisch';
    const badge = municipality ? (
        <Badge variant="outline">
            {classic && plain ? municipality : `Schulgemeinde: ${municipality}`}
        </Badge>
    ) : null;

    return (
        <PictureBand
            title={title}
            page={page}
            eyebrow={round}
            back={back}
            badges={badge}
            classicBadges={
                round || badge ? (
                    <>
                        {round ? (
                            <Badge variant="outline">{round}</Badge>
                        ) : null}
                        {badge}
                    </>
                ) : undefined
            }
            actions={actions}
        >
            {children}
        </PictureBand>
    );
}
