import {
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Check, Clock, RotateCcw, Send } from '@eduksx/ui/lucide';
import { useStil } from '@eduksx/ui/experimental';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { TalkCard } from '@/components/second-talk-parts';
import { StateBadge } from '@/components/state-badge';
import { appointmentText, primaryHeadText } from '@/lib/second-talk';
import type { TalkActions, TalkCase } from '@/types/second-talk';
import { formatDate } from '@/types/shared';

const TITLE = 'Mitteilungen zum Zweitgespräch';
const EMPTY =
    'Noch keine Lehrperson zugewiesen. Nach der Zuweisung können Sie die Beteiligten informieren.';

function NoticeBadge({ row }: { row: TalkCase }) {
    if (!row.plan?.notified_at) {
        return (
            <StateBadge tone="orange" icon={<Clock />}>
                Nicht gesendet
            </StateBadge>
        );
    }

    return row.plan.changed_since_notice ? (
        <StateBadge tone="red" icon={<RotateCcw />}>
            Seither geändert
        </StateBadge>
    ) : (
        <StateBadge tone="green" icon={<Check />}>
            Gesendet
        </StateBadge>
    );
}

function NotifyButton({
    row,
    disabled,
    onNotify,
}: {
    row: TalkCase;
    disabled: boolean;
    onNotify: (row: TalkCase) => void;
}) {
    const label = row.plan?.notified_at ? 'Erneut senden' : 'Senden';

    return (
        <Button
            variant="outline"
            className="w-36"
            aria-label={`${label}: Mitteilung für ${row.name}`}
            disabled={disabled}
            onClick={() => onNotify(row)}
        >
            {label}
        </Button>
    );
}

/** Register «Mitteilungen»: wer über welches Zweitgespräch informiert ist */
export function Notices({
    students,
    pending,
    onNotifyAll,
    editable,
    edited,
    onNotify,
}: TalkActions & {
    students: TalkCase[];
    /** Planungen ohne bisherige Mitteilung */
    pending: number;
    onNotifyAll: () => void;
}) {
    const classic = useStil() === 'klassisch';
    const rows = students.filter((row) => row.plan !== null && !row.cancelled);
    const sendAll = editable ? (
        <Button
            className="max-sm:w-full"
            disabled={pending === 0 || edited !== null}
            onClick={onNotifyAll}
        >
            <Send className="size-4" aria-hidden />
            {`Mitteilungen senden (${pending})`}
        </Button>
    ) : null;
    const columns = [
        { label: 'Kind' },
        { label: 'Lehrperson Sek' },
        { label: 'Klassenlehrperson', width: 'w-40' },
        { label: 'Schulleitung Primar' },
        { label: 'Termin und Ort' },
        { label: 'Versand', width: 'w-44' },
        { label: 'Gesendet am', width: 'w-32' },
        { label: 'Aktion', width: ACTIONS_WIDTH[1] },
    ];
    const lines = rows.map((row) => (
        <TableRow key={row.id}>
            <TableCell>
                <span className={classic ? undefined : 'whitespace-nowrap'}>
                    {row.name}
                </span>
                <span className="block text-sm text-muted-foreground">
                    {row.class}
                </span>
            </TableCell>
            <TableCell>{row.plan?.secondary_teacher_name}</TableCell>
            <TableCell>{row.class_teachers.join(', ') || '–'}</TableCell>
            <TableCell>{primaryHeadText(row)}</TableCell>
            <TableCell>{appointmentText(row.plan)}</TableCell>
            <TableCell>
                <NoticeBadge row={row} />
            </TableCell>
            <TableCell>{formatDate(row.plan?.notified_at)}</TableCell>
            <TableCell>
                {editable ? (
                    <NotifyButton
                        row={row}
                        disabled={edited === row.id}
                        onNotify={onNotify}
                    />
                ) : null}
            </TableCell>
        </TableRow>
    ));

    if (classic) {
        return (
            <ClassicTable
                title={TITLE}
                actions={sendAll}
                empty={EMPTY}
                columns={columns}
            >
                {lines}
            </ClassicTable>
        );
    }

    return (
        <TalkCard
            title={TITLE}
            id="mitteilungen-titel"
            note={
                edited === null
                    ? 'Die E-Mail hat keinen Link. Beide Lehrpersonen erhalten die Adresse der anderen für das Vorgespräch, die Schulleitung Primar nur die Angaben zum Gespräch.'
                    : 'In der Gesprächsplanung ist eine Eingabe noch nicht gespeichert. Speichern Sie sie, bevor Sie senden.'
            }
            actions={sendAll}
        >
            <Table scrollLabel={TITLE}>
                <TableCaption className="sr-only">{TITLE}</TableCaption>
                <TableHeader>
                    <TableRow>
                        {columns.map(({ label }) => (
                            <TableHead key={label} scope="col">
                                {label}
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {lines.length === 0 ? (
                        <TableEmpty colSpan={columns.length}>
                            {EMPTY}
                        </TableEmpty>
                    ) : (
                        lines
                    )}
                </TableBody>
            </Table>
        </TalkCard>
    );
}
