import {
    Check,
    CircleCheck,
    CircleX,
    Copy,
    FileText,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { StateBadge, type StateTone } from '@/components/state-badge';
import type { IntakeState } from '@/types/document-intake';

/** Status im Dokumenteneingang mit Farbe, Symbol, Text und Bedeutung, gleich in beiden Registern */
export const INTAKE_STATE: Record<
    IntakeState,
    { label: string; meaning: string; tone: StateTone; icon: LucideIcon }
> = {
    recognized: {
        label: 'Erkannt',
        meaning: 'Papier bestätigen, ein Scan wird verschlüsselt abgelegt.',
        tone: 'green',
        icon: CircleCheck,
    },
    paper_only: {
        label: 'Nur Papier',
        meaning:
            'Auf dem Blatt kann die AHV-Nummer stehen. Das Papier wird bestätigt, der Scan nicht gespeichert.',
        tone: 'blue',
        icon: FileText,
    },
    unknown: {
        label: 'Code unbekannt',
        meaning: 'Code auf dem Blatt ablesen und von Hand eintragen.',
        tone: 'orange',
        icon: TriangleAlert,
    },
    existing: {
        label: 'Bereits vorhanden',
        meaning: 'Dieses Blatt gibt es schon, bitte prüfen.',
        tone: 'violet',
        icon: Copy,
    },
    invalid: {
        label: 'Ungültig',
        meaning:
            'Älterer Stand, noch nicht abgeschlossen oder kein Recht. Keine Zuordnung möglich.',
        tone: 'red',
        icon: CircleX,
    },
    processed: {
        label: 'Verarbeitet',
        meaning: 'In diesem Stapel erledigt.',
        tone: 'gray',
        icon: Check,
    },
};

export function IntakeBadge({ state }: { state: IntakeState }) {
    const { label, tone, icon: Icon } = INTAKE_STATE[state];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}
