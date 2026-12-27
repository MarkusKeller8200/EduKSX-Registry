import { NativeSelect, SearchField, TableCell, TableRow } from '@eduksx/ui';
import { hearingLabel, hearingNoticeState } from '@/components/board-hearing';
import {
    ClassicActions,
    type ClassicAction,
} from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import { PageSection, SectionNote } from '@/components/page-layout';
import { TextLink } from '@/components/text-link';
import type { BoardCasesState } from '@/hooks/use-board-cases';
import { FILTERS, FILTER_KEYS, type FilterKey } from '@/lib/board-case';
import type { BoardCase } from '@/types/board-case';
import { formatDate } from '@/types/shared';

const COLUMNS = [
    { label: 'Kind', width: 'w-40' },
    { label: 'Stand', width: 'w-44' },
    { label: 'Überwiesen', width: 'w-28' },
    { label: 'Entschieden', width: 'w-28' },
    { label: 'Eröffnet', width: 'w-28' },
    { label: 'Rekurs eingereicht', width: 'w-28' },
    { label: 'Rekurs entschieden', width: 'w-28' },
    { label: 'Massgebende Abteilung', width: 'w-44' },
];

/** Schulpflege und Rekurse im Stil «Klassisch» (#706): die ursprüngliche Tabelle, Eingaben in der Detailansicht. */
export function BoardCasesClassic({
    total,
    state,
    canWrite,
    onEdit,
    onHearing,
    onInvite,
    onDelete,
    rules,
}: {
    total: number;
    state: BoardCasesState;
    canWrite: boolean;
    onEdit: (row: BoardCase) => void;
    onHearing: (row: BoardCase) => void;
    onInvite: (row: BoardCase) => void;
    onDelete: (row: BoardCase) => void;
    rules: string[];
}) {
    return (
        <PageSection
            number={1}
            title="Schulpflege und Rekurs"
            panel={false}
            description={
                <>
                    <p>
                        Planen Sie je überwiesenes Kind die Anhörung der Eltern
                        und halten Sie Entscheid, Eröffnung und einen
                        allfälligen Rekurs fest.
                    </p>
                    <SectionNote>{rules.join(' ')}</SectionNote>
                </>
            }
        >
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <SearchField
                    value={state.search}
                    onValueChange={state.setSearch}
                    placeholder="Kind suchen"
                    aria-label="Kind suchen"
                />
                <NativeSelect
                    aria-label="Fälle"
                    value={state.filter}
                    onChange={(e) =>
                        state.setFilter(e.target.value as FilterKey)
                    }
                >
                    {FILTER_KEYS.map((key) => (
                        <option key={key} value={key}>
                            {FILTERS[key].label} ({state.counts[key]})
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <ClassicTable
                title="Kinder mit Entscheid der Schulpflege oder Rekurs"
                note={
                    <span role="status">
                        {state.shown.length === total
                            ? total
                            : `${state.shown.length} von ${total}`}
                    </span>
                }
                columns={
                    canWrite
                        ? [
                              ...COLUMNS,
                              { label: 'Anhörung', width: 'w-48' },
                              { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
                          ]
                        : COLUMNS
                }
                empty={
                    total === 0 ? (
                        'Kein Fall der Schulpflege.'
                    ) : (
                        <EmptyResult
                            text="Kein Fall passt zu Suche und Filter."
                            onReset={state.reset}
                        />
                    )
                }
                minWidth={canWrite ? 'min-w-[94rem]' : 'min-w-[61rem]'}
            >
                {state.shown.map((row) => (
                    <TableRow key={row.id}>
                        <TableCell>
                            <TextLink href={`/verwaltung/kinder/${row.id}`}>
                                {row.name}
                            </TextLink>
                            <span className="block text-sm text-muted-foreground">
                                {row.class}
                            </span>
                        </TableCell>
                        <TableCell>{row.status_label}</TableCell>
                        <TableCell>
                            {formatDate(row.board.referred_on)}
                        </TableCell>
                        <TableCell>
                            {formatDate(row.board.decided_on)}
                        </TableCell>
                        <TableCell>
                            {formatDate(row.board.notified_on)}
                        </TableCell>
                        <TableCell>
                            {formatDate(row.board.appeal_filed_on)}
                        </TableCell>
                        <TableCell>
                            {formatDate(row.board.appeal_decided_on)}
                        </TableCell>
                        <TableCell>{row.placement ?? '–'}</TableCell>
                        {canWrite ? (
                            <>
                                <TableCell>
                                    <Hearing row={row} />
                                </TableCell>
                                <TableCell>
                                    <ClassicActions
                                        id={row.id}
                                        name={row.name}
                                        items={actionsFor(row, {
                                            onEdit,
                                            onHearing,
                                            onInvite,
                                            onDelete,
                                        })}
                                    />
                                </TableCell>
                            </>
                        ) : null}
                    </TableRow>
                ))}
            </ClassicTable>
        </PageSection>
    );
}

function Hearing({ row }: { row: BoardCase }) {
    if (row.hearing_held_on) {
        return `Durchgeführt am ${formatDate(row.hearing_held_on)}`;
    }
    if (!row.hearing) {
        return row.hearing_open ? hearingLabel(null) : '–';
    }

    return (
        <>
            {hearingLabel(row.hearing)}
            <span className="block text-sm text-muted-foreground">
                {hearingNoticeState(row.hearing)}
            </span>
        </>
    );
}

type Handlers = Record<
    'onEdit' | 'onHearing' | 'onInvite' | 'onDelete',
    (row: BoardCase) => void
>;

/** Nur was beim Stand des Verfahrens möglich ist, wie in der ursprünglichen Tabelle */
function actionsFor(row: BoardCase, on: Handlers): ClassicAction[] {
    const { hearing, hearing_open: open } = row;
    const item = (
        label: string,
        run: (row: BoardCase) => void,
        primary = false,
    ): ClassicAction => ({
        label,
        blocked: null,
        run: () => run(row),
        primary,
    });

    return [
        item('Bearbeiten …', on.onEdit, true),
        ...(open
            ? [
                  item(
                      hearing ? 'Termin ändern …' : 'Termin erfassen …',
                      on.onHearing,
                  ),
              ]
            : []),
        ...(open && hearing
            ? [
                  item(
                      hearing.notified_at ? 'Erneut einladen …' : 'Einladen …',
                      on.onInvite,
                  ),
              ]
            : []),
        ...(hearing ? [item('Termin löschen …', on.onDelete)] : []),
    ];
}
