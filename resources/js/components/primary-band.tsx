import { Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import { PageBand } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';

/**
 * Seitenkopf der Schulverwaltung Primar (#851): in «Campus» mit Titelbild wie «Klassenlisten importieren», in «Klassisch» das
 * bisherige Kopfband.
 */
export function PrimaryBand({
    title,
    round,
    municipality,
    plain = false,
    back,
    actions,
    children,
}: {
    title: string;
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
    if (classic) {
        return (
            <PageBand
                title={title}
                back={back}
                badges={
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
            </PageBand>
        );
    }

    return (
        <>
            <PictureHero
                eyebrow={round}
                title={title}
                picture="municipality"
                back={back}
                badges={badge}
            />
            {children || actions ? (
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    {children ? (
                        <div className="max-w-3xl text-sm text-muted-foreground">
                            {children}
                        </div>
                    ) : null}
                    {actions ? (
                        <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
                            {actions}
                        </div>
                    ) : null}
                </div>
            ) : null}
        </>
    );
}
