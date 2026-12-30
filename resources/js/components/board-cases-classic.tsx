import { NativeSelect, SearchField, TableCell, TableRow } from '@eduksx/ui';
import { hearingLabel, hearingNoticeState } from '@/components/board-hearing';
import {
    ClassicActions,
    type ClassicAction,
} from '@/components/classic-actions';
import { ClassicTable } from '@/components/classic-table';
import { EmptyResult } from '@/components/empty-result';
import { PageSection, SectionNote } from '@/components/page-layout';
import { TextLink } from '@/components/text-link';
import type { BoardCasesState } from '@/hooks/use-board-cases';
import { FILTERS, filterKeys, type FilterKey } from '@/lib/board-case';
import type { BoardCase } from '@/types/board-case';
import { formatDate } from '@/types/shared';

const COLUMNS = [
    { label: 'Kind', width: 'w-[7.5rem]' },
    { label: 'Stand', width: 'w-[8.5rem]' },
    { label: 'Überwiesen', width: 'w-[6.5rem]' },
    { label: 'Entschieden', width: 'w-[6.5rem]' },
    { label: 'Eröffnet', width: 'w-[6.5rem]' },
    { label: 'Rekurs eingereicht', width: 'w-[6.5rem]' },
    { label: 'Rekurs entschieden', width: 'w-[6.5rem]' },
    { label: 'Massgebende Abteilung', width: 'w-[8.5rem]' },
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
            title="Schulpflege und Rekurse"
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
                    {filterKeys(canWrite).map((key) => (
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
                              // wie ursprünglich: Knöpfe unter dem Termin
                              {
                                  label: 'Anhörung und Aktionen',
                                  width: 'w-[11.5rem]',
                              },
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
                minWidth={canWrite ? 'min-w-[68rem]' : 'min-w-[56rem]'}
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
                            {row.referral.state === 'done' ? null : (
                                <span className="block text-sm">
                                    {row.referral.label}
                                </span>
                            )}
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
                            <TableCell>
                                <div className="flex flex-col gap-2">
                                    <div>
                                        <Hearing row={row} />
                                    </div>
                                    <ClassicActions
                                        id={row.id}
                                        name={row.name}
                                        columns={1}
                                        items={actionsFor(row, {
                                            onEdit,
                                            onHearing,
                                            onInvite,
                                            onDelete,
                                        })}
                                    />
                                </div>
                            </TableCell>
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
    if (row.hearing_absence) {
        return row.steps.find((s) => s.key === 'hearing')?.label ?? '–';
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
