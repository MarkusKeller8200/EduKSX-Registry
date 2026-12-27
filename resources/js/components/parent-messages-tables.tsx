import { Button, TableCell, TableRow } from '@eduksx/ui';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection, SectionNote } from '@/components/page-layout';
import {
    DECIDED_COLUMNS,
    DecidedRow,
    ReportedValue,
} from '@/components/parent-message-parts';
import { MESSAGE_HEADING } from '@/hooks/use-parent-messages';
import { hintsOf } from '@/lib/parent-message';
import type {
    DecidedMessage,
    ParentMessage,
    ParentMessages,
} from '@/types/parent-reports';
import { formatDate } from '@/types/shared';

const COLUMNS = [
    { label: 'Betrifft', width: 'w-[16%]' },
    { label: 'Änderung', width: 'w-[17%]' },
    { label: 'Bisher', width: 'w-[17%]' },
    { label: 'Neu gemeldet' },
    { label: 'Eingang', width: 'w-[7rem]' },
    { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
];

/** Rückmeldungen im Stil «Klassisch» (#658): Abschnitte untereinander, je Kind eine Tabelle. */
export function ParentMessagesTables({
    inbox,
    decided,
    rules,
}: {
    inbox: ParentMessages;
    decided: DecidedMessage[];
    rules: string[];
}) {
    const students = [
        ...Map.groupBy(inbox.messages, (m) => m.student_id).entries(),
    ];

    return (
        <>
            <PageSection
                number={1}
                title={
                    <span id={MESSAGE_HEADING} tabIndex={-1}>
                        Offene Rückmeldungen
                    </span>
                }
                panel={false}
                description={
                    <>
                        <p>
                            Eltern melden im Elternzugang Korrekturen zu den
                            Personalien oder eine zweite erziehungsberechtigte
                            Person.
                        </p>
                        <SectionNote>{rules.join(' ')}</SectionNote>
                    </>
                }
            >
                {students.length === 0 ? (
                    <p>Keine offenen Rückmeldungen.</p>
                ) : (
                    students.map(([id, messages]) => (
                        <ClassicTable
                            key={id}
                            title={messages[0].student}
                            note={`Klasse ${messages[0].class_name}`}
                            columns={COLUMNS}
                            empty=""
                            minWidth="min-w-[68rem]"
                            actions={
                                messages.length > 1 ? (
                                    <Button
                                        disabled={inbox.busy}
                                        onClick={() =>
                                            inbox.acceptAll(messages[0])
                                        }
                                    >
                                        Alle übernehmen
                                    </Button>
                                ) : null
                            }
                        >
                            {messages.map((message) => (
                                <OpenRow
                                    key={message.id}
                                    message={message}
                                    inbox={inbox}
                                />
                            ))}
                        </ClassicTable>
                    ))
                )}
            </PageSection>
            <PageSection
                number={2}
                title="Entschiedene Rückmeldungen"
                panel={false}
            >
                <ClassicTable
                    title="Entschieden"
                    note={decided.length}
                    columns={DECIDED_COLUMNS}
                    empty="Noch keine Rückmeldung entschieden."
                >
                    {decided.map((message) => (
                        <DecidedRow key={message.id} message={message} />
                    ))}
                </ClassicTable>
            </PageSection>
        </>
    );
}

function OpenRow({
    message,
    inbox,
}: {
    message: ParentMessage;
    inbox: ParentMessages;
}) {
    const several = message.kind === 'second_guardian';
    const hints = message.blocked === null ? hintsOf(message) : [];

    return (
        <TableRow>
            <TableCell>{message.person ?? 'Kind'}</TableCell>
            <TableCell>{message.label}</TableCell>
            <TableCell>
                {several ? '–' : (message.changes[0].current ?? '–')}
            </TableCell>
            <TableCell>
                {message.changes.map((change) => (
                    <span key={change.field} className="block">
                        {several ? `${change.label}: ` : null}
                        <ReportedValue change={change} />
                    </span>
                ))}
                {hints.map((hint) => (
                    <span
                        key={hint}
                        className="mt-1 block text-sm text-muted-foreground"
                    >
                        {hint}
                    </span>
                ))}
            </TableCell>
            <TableCell>{formatDate(message.reported_on)}</TableCell>
            <TableCell>
                <ClassicActions
                    id={message.id}
                    name={`${message.label} von ${message.person ?? message.student}`}
                    items={[
                        {
                            label: 'Ablehnen',
                            blocked: null,
                            run: () => inbox.decide(message, false),
                        },
                        {
                            label: 'Übernehmen',
                            blocked: message.blocked,
                            run: () => inbox.decide(message, true),
                            primary: true,
                        },
                    ]}
                />
            </TableCell>
        </TableRow>
    );
}
