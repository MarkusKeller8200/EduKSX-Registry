import { TableCell, TableRow, formatDateTime } from '@eduksx/ui';
import { Check, Clock, X } from '@eduksx/ui/lucide';
import { StateBadge } from '@/components/state-badge';
import { splitChange } from '@/lib/parent-message';
import type { DecidedMessage, ParentMessage } from '@/types/parent-reports';

/** Gemeldeter Wert, der geänderte Teil fett und unterstrichen. */
export function ReportedValue({
    change: { current, reported },
}: {
    change: ParentMessage['changes'][number];
}) {
    if (reported === null) {
        return '–';
    }
    const [start, changed, end] = splitChange(current, reported);
    // ganz neu oder nur gekürzt: den ganzen Wert hervorheben
    if (
        (start === '' && end === '') ||
        (changed === '' && current !== reported)
    ) {
        return <strong className="font-semibold">{reported}</strong>;
    }

    return (
        <>
            {start}
            {changed === '' ? null : (
                <mark className="bg-transparent font-bold text-inherit underline decoration-2 underline-offset-4">
                    {changed}
                </mark>
            )}
            {end}
        </>
    );
}

/** Spalten der entschiedenen Rückmeldungen, passend zu `DecidedRow` */
export const DECIDED_COLUMNS = [
    { label: 'Kind', width: 'w-[20%]' },
    { label: 'Klasse', width: 'w-[8%]' },
    { label: 'Änderung', width: 'w-[25%]' },
    { label: 'Entscheid', width: 'w-[13%]' },
    { label: 'Zeitpunkt', width: 'w-[14%]' },
    { label: 'Bearbeitungsstatus', width: 'w-[20%]' },
];

/** Entschiedene Rückmeldung: nur Entscheid, Zeitpunkt und Stand, der gemeldete Wert ist gelöscht. */
export function DecidedRow({ message }: { message: DecidedMessage }) {
    return (
        <TableRow>
            <TableCell className="font-medium">{message.student}</TableCell>
            <TableCell>{message.class_name}</TableCell>
            <TableCell>
                {message.label}
                {message.person !== null ? (
                    <span className="block text-sm text-muted-foreground">
                        {message.person}
                    </span>
                ) : null}
            </TableCell>
            <TableCell>
                {message.decision === 'accepted' ? (
                    <StateBadge tone="green" icon={<Check />}>
                        Übernommen
                    </StateBadge>
                ) : (
                    <StateBadge tone="gray" icon={<X />}>
                        Abgelehnt
                    </StateBadge>
                )}
            </TableCell>
            <TableCell>{formatDateTime(message.decided_at ?? '')}</TableCell>
            <TableCell>
                {message.waiting ? (
                    <StateBadge tone="orange" icon={<Clock />}>
                        Bestätigung ausstehend
                    </StateBadge>
                ) : (
                    'Abgeschlossen'
                )}
            </TableCell>
        </TableRow>
    );
}
