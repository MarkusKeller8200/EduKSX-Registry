import { useStil } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import { PageBand } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import type { TitlePageKey } from '@/lib/title-pictures';

/**
 * Seitenkopf für Seiten mit Erklärung oder Knöpfen im Kopf (#851): in «Campus» das Titelbild, Text und Knöpfe darunter; in
 * «Klassisch» das bisherige Kopfband.
 */
export function PictureBand({
    title,
    page,
    eyebrow,
    back,
    badges,
    classicBadges = badges,
    actions,
    actionsInPicture = false,
    tools,
    children,
}: {
    title: string;
    page: TitlePageKey;
    /** Überzeile, nur in «Campus» */
    eyebrow?: string;
    back?: { href: string; label: string };
    badges?: ReactNode;
    /** Kennzeichen in «Klassisch», wenn sie dort anders sind, z. B. mit dem Schuljahr statt der Überzeile */
    classicBadges?: ReactNode;
    actions?: ReactNode;
    /** in «Campus» die Knöpfe im Kopf statt darunter, wenn dort kein Text steht */
    actionsInPicture?: boolean;
    /** in «Campus» oben rechts auf dem Bild, in «Klassisch» rechts neben dem Titel */
    tools?: ReactNode;
    children?: ReactNode;
}) {
    if (useStil() === 'klassisch') {
        return (
            <PageBand
                title={title}
                back={back}
                badges={classicBadges}
                actions={
                    tools ? (
                        <>
                            {actions}
                            {tools}
                        </>
                    ) : (
                        actions
                    )
                }
            >
                {children}
            </PageBand>
        );
    }

    const below = actionsInPicture ? null : actions;

    return (
        <>
            <PictureHero
                eyebrow={eyebrow}
                title={title}
                page={page}
                back={back}
                badges={badges}
                action={actionsInPicture ? actions : undefined}
                tools={tools}
            />
            {children || below ? (
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    {children ? (
                        <div className="max-w-3xl text-sm text-muted-foreground">
                            {children}
                        </div>
                    ) : null}
                    {below ? (
                        <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
                            {below}
                        </div>
                    ) : null}
                </div>
            ) : null}
        </>
    );
}
