import {
    Check,
    Clock,
    MessageCircle,
    MessageCircleReply,
    RotateCcw,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { StateBadge, type StateTone } from '@/components/state-badge';
import type { ReviewStatus } from '@/types/form-review';

/** Prüfstatus mit Farbe, Symbol, Text und Bedeutung, in der Reihenfolge der Kennzahlen */
export const REVIEW_STATUS: Record<
    ReviewStatus,
    { label: string; meaning: string; tone: StateTone; icon: LucideIcon }
> = {
    unreviewed: {
        label: 'Ungeprüft',
        meaning: 'Bereit zur Prüfung.',
        tone: 'blue',
        icon: Clock,
    },
    query: {
        label: 'Mit Rückfrage',
        meaning: 'Die Antwort der Klassenlehrperson steht aus.',
        tone: 'orange',
        icon: MessageCircle,
    },
    answered: {
        label: 'Antwort erhalten',
        meaning: 'Nach der Rückfrage wieder abgeschlossen, bitte prüfen.',
        tone: 'violet',
        icon: MessageCircleReply,
    },
    changed: {
        label: 'Erneut prüfen',
        meaning: 'Formular oder Personalien wurden nachträglich geändert.',
        tone: 'red',
        icon: RotateCcw,
    },
    reviewed: {
        label: 'Geprüft',
        meaning: 'Die Prüfung ist abgeschlossen.',
        tone: 'green',
        icon: Check,
    },
};

export const REVIEW_STATUSES = Object.keys(REVIEW_STATUS) as ReviewStatus[];

/** Hinweis ohne Leserecht auf Zuteilung und Elternerklärung (Auflage 1907) */
export const REVIEW_SCOPE =
    'Abteilung und Elternerklärung sehen Sie mit Ihren Rechten nicht. «Geprüft» bestätigt Personalien und Vollständigkeit.';

/** Wartet das Formular auf die Prüfung durch die Verwaltung? */
export const isPending = (state: ReviewStatus) =>
    state === 'unreviewed' || state === 'answered' || state === 'changed';

export function ReviewBadge({ state }: { state: ReviewStatus }) {
    const { label, tone, icon: Icon } = REVIEW_STATUS[state];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}
