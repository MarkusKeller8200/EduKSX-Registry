import { Button, TableCell, TableRow } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { SlotBadge } from '@/components/slot-look';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { clock, minutesOf } from '@/lib/day-time';
import { weekday } from '@/lib/schedule-items';
import type { Problem, Slot, SlotState } from '@/lib/slot-plan';
import { formatDate } from '@/types/shared';

export type SlotRow = { slot: Slot; state: SlotState; problems: Problem[] };

/** Alle Terminfenster als Liste, mit denselben Aktionen wie im Wochenkalender (#679). */
export function SlotList({
    rows,
    locked,
    releasing,
    onSelect,
    onRelease,
}: {
    rows: SlotRow[];
    locked: boolean;
    releasing: boolean;
    onSelect: (slot: Slot) => void;
    onRelease: (slots: Slot[]) => void;
}) {
    return (
        <ClassicTable
            title="Alle Terminfenster"
            columns={[
                { label: 'Datum', width: 'w-56' },
                { label: 'Zeit', width: 'w-36' },
                { label: 'Ort' },
                { label: 'Stand' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
            ]}
            empty="Noch keine Terminfenster."
        >
            {rows.map(({ slot, state, problems }) => {
                const when = `${formatDate(slot.date)}, ${slot.time} Uhr`;

                return (
                    <TableRow key={slot.id}>
                        <TableCell>
                            {weekday(slot.date)}, {formatDate(slot.date)}
                        </TableCell>
                        <TableCell className="tabular-nums">
                            {slot.time} bis{' '}
                            {clock(minutesOf(slot.time) + slot.duration)}
                        </TableCell>
                        <TableCell>{slot.place ?? '–'}</TableCell>
                        <TableCell>
                            <div className="flex flex-wrap gap-1.5">
                                <SlotBadge look={state}>
                                    {slot.booked_by
                                        ? `Gebucht: ${slot.booked_by}`
                                        : undefined}
                                </SlotBadge>
                                {problems.map((p) => (
                                    <SlotBadge key={p.text} look="conflict">
                                        {p.text}
                                    </SlotBadge>
                                ))}
                            </div>
                        </TableCell>
                        <TableCell>
                            <ButtonRow
                                stack={false}
                                className={BUTTON_COLUMNS[2]}
                            >
                                <Button
                                    variant="outline"
                                    aria-label={`Fenster ${when} ${slot.booked_by || locked ? 'ansehen' : 'ändern'}`}
                                    onClick={() => onSelect(slot)}
                                >
                                    {slot.booked_by || locked
                                        ? 'Ansehen'
                                        : 'Ändern'}
                                </Button>
                                {state === 'hidden' && !locked ? (
                                    <Button
                                        variant="outline"
                                        aria-label={`Fenster ${when} freigeben`}
                                        disabled={releasing}
                                        onClick={() => onRelease([slot])}
                                    >
                                        Freigeben
                                    </Button>
                                ) : null}
                            </ButtonRow>
                        </TableCell>
                    </TableRow>
                );
            })}
        </ClassicTable>
    );
}
