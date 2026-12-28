import { Link } from '@inertiajs/react';
import { Button, SearchField, TableCell, TableRow } from '@eduksx/ui';
import { ChoiceGroup } from '@/components/choice-group';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import {
    WishDetail,
    WishReasonText,
    editLabel,
} from '@/components/placement-wishes';
import { emptyText } from '@/components/wish-cards';
import {
    WISH_STATES,
    WishFulfilment,
    WishRelations,
} from '@/components/wish-parts';
import { wishState } from '@/lib/wish-check';
import type { WishEntry, WishList, WishView } from '@/types/wishes';
import { formatDate } from '@/types/shared';

/** Wünsche der Eltern im Stil «Klassisch»: Auswahl und Tabelle, Erfassen und Ändern im Fenster (#704) */
export function WishesClassic({
    list,
    hint,
}: {
    list: WishList;
    hint: string;
}) {
    const { shown, counts, assignment, sensitive } = list;

    return (
        <PageSection
            title={`Zuteilungswünsche (${counts.offen} offen)`}
            panel={false}
            description={<p>{hint}</p>}
        >
            <div className="flex flex-wrap items-end gap-x-6 gap-y-3">
                <ChoiceGroup
                    legend="Anzeigen"
                    name="wish-filter"
                    value={list.view}
                    options={[
                        { value: 'offen', label: 'Nur offene' },
                        { value: 'alle', label: 'Alle' },
                        {
                            value: 'widersprueche',
                            label: `Widersprüche (${counts.widersprueche})`,
                        },
                    ]}
                    onChange={(view) => list.setView(view as WishView)}
                />
                <div className="w-full sm:w-64">
                    <SearchField
                        aria-label="Kind suchen"
                        placeholder="Kind suchen"
                        value={list.search}
                        onValueChange={list.setSearch}
                    />
                </div>
            </div>
            {assignment !== null ? (
                <WishFulfilment
                    wishes={list.wishes.filter((w) => w.placeable)}
                    placeOf={(id) => assignment[id]}
                />
            ) : null}
            <ClassicTable
                title="Wünsche der Eltern"
                note={shown.length}
                actions={
                    <Button variant="outline" onClick={list.create}>
                        Wunsch erfassen
                    </Button>
                }
                minWidth="min-w-[66rem]"
                empty={emptyText(list)}
                columns={[
                    { label: 'Kind', width: 'w-[9rem]' },
                    { label: 'Art', width: 'w-[7rem]' },
                    { label: 'Wunsch' },
                    { label: 'Eingegangen', width: 'w-[7rem]' },
                    { label: 'Ergebnis', width: 'w-[8rem]' },
                    ...(assignment !== null
                        ? [{ label: 'Einteilung', width: 'w-[10rem]' }]
                        : []),
                    { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                ]}
            >
                {shown.map((wish) => (
                    <TableRow key={wish.id}>
                        <TableCell>
                            <Link
                                href={`/verwaltung/kinder/${wish.student_id}`}
                                className="underline underline-offset-4"
                            >
                                {wish.student}
                            </Link>
                            <span className="block text-sm text-muted-foreground">
                                {wish.class}
                            </span>
                        </TableCell>
                        <TableCell>{wish.kind_label}</TableCell>
                        <TableCell>
                            <span className="whitespace-pre-wrap">
                                <WishDetail wish={wish} />
                            </span>
                            <span className="block text-sm text-muted-foreground">
                                Herkunft: {wish.source_label}
                            </span>
                            {wish.reason_label ? (
                                <span className="block text-sm text-muted-foreground">
                                    Grund der Eltern:{' '}
                                    <WishReasonText wish={wish} />
                                </span>
                            ) : null}
                            <WishRelations relations={wish.relations} />
                        </TableCell>
                        <TableCell>{formatDate(wish.received_on)}</TableCell>
                        <TableCell>
                            {wish.outcome_label}
                            {wish.outcome_reason ? (
                                <span className="block text-sm whitespace-pre-wrap text-muted-foreground">
                                    Grund: {wish.outcome_reason}
                                </span>
                            ) : null}
                        </TableCell>
                        {assignment !== null ? (
                            <TableCell>
                                {
                                    WISH_STATES[
                                        wishState(wish, (id) => assignment[id])
                                    ].label
                                }
                                <span className="block text-sm text-muted-foreground">
                                    {assignment[wish.student_id]?.label ??
                                        'nicht eingeteilt'}
                                </span>
                            </TableCell>
                        ) : null}
                        <TableCell>
                            <ClassicActions
                                columns={1}
                                id={wish.id}
                                name={`Wunsch «${wish.kind_label}» für ${wish.student}`}
                                items={actions(wish, list, sensitive)}
                            />
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </PageSection>
    );
}

const actions = (wish: WishEntry, list: WishList, sensitive: boolean) => [
    ...(wish.editable
        ? [
              {
                  label: editLabel(wish),
                  blocked: null,
                  run: () => list.edit(wish),
              },
          ]
        : []),
    ...(sensitive
        ? [
              {
                  label: 'Ergebnis setzen',
                  blocked: null,
                  run: () => list.decide(wish),
              },
          ]
        : []),
    { label: 'Löschen …', blocked: null, run: () => list.remove(wish) },
];
