import { Check, Circle, RefreshCw, TriangleAlert } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { StateBadge, type StateTone } from '@/components/state-badge';
import type { ReviewStatus } from '@/types/class-review';

/** Prüfstatus einer Schulgemeinde (#690) mit Farbe, Symbol und Text */
export const REVIEW_STATES: Record<
    ReviewStatus,
    { label: string; tone: StateTone; icon: ReactNode }
> = {
    open: { label: 'Nicht geprüft', tone: 'gray', icon: <Circle /> },
    error: { label: 'Fehler', tone: 'red', icon: <TriangleAlert /> },
    changed: { label: 'Erneut prüfen', tone: 'orange', icon: <RefreshCw /> },
    checked: { label: 'Geprüft', tone: 'green', icon: <Check /> },
};

export function ReviewStatusBadge({ status }: { status: ReviewStatus }) {
    const { label, tone, icon } = REVIEW_STATES[status];

    return (
        <StateBadge tone={tone} icon={icon}>
            {label}
        </StateBadge>
    );
}
