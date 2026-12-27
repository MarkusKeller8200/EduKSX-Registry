import { Badge, TableCell, TableHead, TableRow } from '@eduksx/ui';
import { router } from '@inertiajs/react';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import {
    SeatsBar,
    SourceBadge,
    headName,
} from '@/components/house-class-parts';
import { classDeleteBlocked } from '@/components/house-detail';
import { HouseLabel } from '@/components/house-label';
import { type HouseActions, HouseCounts } from '@/components/house-overview';
import { PageSection } from '@/components/page-layout';
import { type House, divisionLabel, houseSeats } from '@/lib/house-seats';

/** Stil «Klassisch» (#710): je Schulhaus ein nummerierter Abschnitt mit Knöpfen und Tabelle, alle untereinander */
export function HousesClassic({
    houses,
    listed,
    actions,
}: {
    houses: House[];
    listed: boolean;
    actions: HouseActions;
}) {
    return houses.map((house, index) => {
        const seats = houseSeats(house);

        return (
            <PageSection
                key={house.id}
                number={index + 1}
                panel={false}
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        <HouseLabel name={house.name} />
                        <SourceBadge source={house.source} />
                        {house.archived ? (
                            <Badge variant="outline">Archiviert</Badge>
                        ) : null}
                    </span>
                }
                description={
                    <>
                        <p>
                            <span className="font-medium text-foreground">
                                Schulleitung:{' '}
                            </span>
                            {house.heads.length === 0
                                ? 'noch nicht festgelegt'
                                : house.heads.map(headName).join(', ')}
                        </p>
                        <HouseCounts house={house} />
                        <ClassicActions
                            id={house.id}
                            name={house.name}
                            columns="row"
                            items={
                                house.archived
                                    ? [
                                          {
                                              label: 'Wieder aktivieren',
                                              blocked: null,
                                              run: () => actions.restore(house),
                                          },
                                      ]
                                    : [
                                          {
                                              label: 'Klasse hinzufügen …',
                                              blocked: null,
                                              run: () =>
                                                  actions.addClass(house),
                                          },
                                          {
                                              label: 'Schulleitung …',
                                              blocked: null,
                                              run: () => actions.heads(house),
                                          },
                                          {
                                              label: 'Umbenennen …',
                                              blocked: null,
                                              run: () => actions.rename(house),
                                          },
                                          {
                                              label: 'Farbe ändern …',
                                              blocked: null,
                                              run: () => actions.color(house),
                                          },
                                          {
                                              label: house.has_classes
                                                  ? 'Archivieren …'
                                                  : 'Löschen …',
                                              blocked: null,
                                              run: () => actions.remove(house),
                                          },
                                      ]
                            }
                        />
                    </>
                }
            >
                <ClassicTable
                    title={`Klassen, ${house.name}`}
                    note={
                        seats === null ? undefined : `${seats} Plätze insgesamt`
                    }
                    columns={[
                        { label: 'Klasse', width: 'w-[7rem]' },
                        { label: 'Abteilung', width: 'w-[8rem]' },
                        { label: 'Klassenlehrperson' },
                        {
                            label: 'Belegung',
                            width: 'w-[6.5rem]',
                            numeric: true,
                        },
                        {
                            label: 'Kapazität',
                            width: 'w-[6.5rem]',
                            numeric: true,
                        },
                        { label: 'Auslastung', width: 'w-[11rem]' },
                        {
                            label: 'Aktionen',
                            width: ACTIONS_WIDTH[listed ? 3 : 2],
                        },
                    ]}
                    minWidth={listed ? 'min-w-[78rem]' : 'min-w-[68rem]'}
                    empty="Noch keine Klasse in dieser Einschulung."
                >
                    {house.classes.map((c) => (
                        <TableRow key={c.id}>
                            <TableHead scope="row">
                                {c.name}{' '}
                                {c.source === 'connect' ? (
                                    <SourceBadge source={c.source} />
                                ) : null}
                            </TableHead>
                            <TableCell>{divisionLabel(c.division)}</TableCell>
                            <TableCell>{c.teacher_name ?? '–'}</TableCell>
                            <TableCell numeric>{c.assigned}</TableCell>
                            <TableCell numeric>{c.seats ?? '–'}</TableCell>
                            <TableCell>
                                <SeatsBar
                                    assigned={c.assigned}
                                    seats={c.seats}
                                    color={house.color}
                                />
                            </TableCell>
                            <TableCell>
                                <ClassicActions
                                    id={c.id}
                                    name={`Klasse ${c.name}`}
                                    columns={listed ? 3 : 2}
                                    items={[
                                        {
                                            label: 'Bearbeiten …',
                                            blocked: null,
                                            run: () =>
                                                actions.editClass(house, c),
                                        },
                                        ...(listed
                                            ? [
                                                  {
                                                      label: 'Klassenliste',
                                                      blocked: null,
                                                      run: () =>
                                                          router.visit(
                                                              `/verwaltung/sek-klassen/${c.id}/liste`,
                                                          ),
                                                  },
                                              ]
                                            : []),
                                        {
                                            label: 'Löschen …',
                                            blocked: classDeleteBlocked(c),
                                            run: () => actions.deleteClass(c),
                                        },
                                    ]}
                                />
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            </PageSection>
        );
    });
}
