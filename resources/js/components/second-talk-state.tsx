import {
    Ban,
    CalendarCheck,
    Check,
    CheckCheck,
    FileText,
    Gavel,
    Send,
    UserCheck,
    UserPlus,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { StateBadge, type StateTone } from '@/components/state-badge';
import type { RequestStatus, TalkState } from '@/types/second-talk';

/** Bearbeitungsstand mit Farbe, Symbol, Text und Bedeutung, in der Reihenfolge des Ablaufs */
export const TALK_STATE: Record<
    TalkState,
    { label: string; meaning: string; tone: StateTone; icon: LucideIcon }
> = {
    recorded: {
        label: 'Erfasst',
        meaning: 'Die Eltern sind mit dem ZE1 nicht einverstanden.',
        tone: 'gray',
        icon: FileText,
    },
    requested: {
        label: 'Lehrperson ausstehend',
        meaning: 'Die Anfrage liegt vor, eine Lehrperson der Sek fehlt noch.',
        tone: 'orange',
        icon: UserPlus,
    },
    assigned: {
        label: 'Lehrperson zugewiesen',
        meaning: 'Die Mitteilung an die Lehrpersonen steht aus.',
        tone: 'blue',
        icon: UserCheck,
    },
    notified: {
        label: 'Mitteilung versendet',
        meaning: 'Die Lehrpersonen wissen Bescheid, der Termin fehlt noch.',
        tone: 'violet',
        icon: Send,
    },
    scheduled: {
        label: 'Gespräch geplant',
        meaning: 'Datum und Zeit stehen fest.',
        tone: 'blue',
        icon: CalendarCheck,
    },
    completed: {
        label: 'ZE2 abgeschlossen',
        meaning: 'Die Klassenlehrperson hat das Formular abgeschlossen.',
        tone: 'green',
        icon: Check,
    },
    reviewed: {
        label: 'ZE2 geprüft',
        meaning: 'Die Verwaltung hat das Formular geprüft.',
        tone: 'green',
        icon: CheckCheck,
    },
    no_agreement: {
        label: 'Keine Einigung',
        meaning: 'Weiterleitung an die Schulpflege.',
        tone: 'red',
        icon: Gavel,
    },
    cancelled: {
        label: 'Entfällt',
        meaning: 'Die Eltern haben dem ZE1 inzwischen zugestimmt.',
        tone: 'gray',
        icon: Ban,
    },
};

export const TALK_STATES = Object.keys(TALK_STATE) as TalkState[];

export function TalkStateBadge({ state }: { state: TalkState }) {
    const { label, tone, icon: Icon } = TALK_STATE[state];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}

export const REQUEST_STATUS: Record<
    RequestStatus,
    { label: string; tone: StateTone; icon: LucideIcon }
> = {
    open: { label: 'Offen', tone: 'orange', icon: UserPlus },
    planned: { label: 'Geplant', tone: 'blue', icon: UserCheck },
    done: { label: 'Erledigt', tone: 'green', icon: Check },
    cancelled: { label: 'Entfällt', tone: 'gray', icon: Ban },
};

export function RequestBadge({ status }: { status: RequestStatus }) {
    const { label, tone, icon: Icon } = REQUEST_STATUS[status];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}
