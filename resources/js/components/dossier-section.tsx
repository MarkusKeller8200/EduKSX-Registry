import { useStil } from '@eduksx/ui/experimental';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { IconCard } from '@/components/icon-card';
import type { IconTone } from '@/components/icon-card';
import { PageSection } from '@/components/page-layout';

/** Abschnitt des Dossiers (#999): in «Campus» eine Karte mit Symbol, in «Klassisch» der nummerierte Abschnitt. */
export function DossierSection({
    icon,
    tone,
    id,
    number,
    title,
    description,
    columns,
    panel,
    children,
}: {
    icon: LucideIcon;
    tone: IconTone;
    /** Kennung der Überschrift, Ziel der offenen Aufgaben */
    id?: string;
    /** nur «Klassisch» */
    number?: number;
    title: string;
    description?: ReactNode;
    columns?: 1 | 2;
    panel?: boolean;
    children: ReactNode;
}) {
    if (useStil() === 'klassisch') {
        return (
            <PageSection
                id={id}
                number={number}
                title={title}
                description={description}
                columns={columns}
                panel={panel}
            >
                {children}
            </PageSection>
        );
    }

    return (
        <IconCard icon={icon} tone={tone} title={title} id={id}>
            {description ? (
                <p className="max-w-4xl text-sm text-muted-foreground">
                    {description}
                </p>
            ) : null}
            {children}
        </IconCard>
    );
}
