import { Badge, TableCell, TableHead, TableRow } from '@eduksx/ui';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import {
    SeatsBar,
    SourceBadge,
    headName,
} from '@/components/house-class-parts';
import { ClassName, classDeleteBlocked } from '@/components/house-detail';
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
                        {house.image_url !== null && !house.archived ? (
                            <img
                                src={house.image_url}
                                alt={`Schulhaus ${house.name.replace(/^Schulhaus\s+/, '')}`}
                                className="mb-2 h-28 w-64 max-w-full rounded-lg border border-border object-cover"
                            />
                        ) : null}
                        <p>
                            <span className="font-medium text-foreground">
                                Schulleitung:{' '}
                            </span>
                            {house.heads.length === 0
                                ? 'noch nicht festgelegt'
                                : house.heads.map(headName).join(', ')}
                        </p>
                        <HouseCounts house={house} />
                        {actions.manage || house.can_edit_classes ? (
                            <ClassicActions
                                id={house.id}
                                name={house.name}
                                columns="row"
                                items={
                                    !actions.manage
                                        ? house.archived
                                            ? []
                                            : [
                                                  {
                                                      label: 'Neue Klasse …',
                                                      blocked: null,
                                                      run: () =>
                                                          actions.addClass(
                                                              house,
                                                          ),
                                                  },
                                              ]
                                        : house.archived
                                          ? [
                                                {
                                                    label: 'Wieder aktivieren',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.restore(house),
                                                },
                                            ]
                                          : [
                                                {
                                                    label: 'Neue Klasse …',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.addClass(house),
                                                },
                                                {
                                                    label: 'Schulleitung …',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.heads(house),
                                                },
                                                {
                                                    label: 'Umbenennen …',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.rename(house),
                                                },
                                                {
                                                    label: 'Farbe ändern …',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.color(house),
                                                },
                                                {
                                                    label: 'Bild …',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.picture(house),
                                                },
                                                {
                                                    label: house.in_use
                                                        ? 'Archivieren …'
                                                        : 'Löschen …',
                                                    blocked: null,
                                                    run: () =>
                                                        actions.remove(house),
                                                },
                                            ]
                                }
                            />
                        ) : null}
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
                            width: ACTIONS_WIDTH[2],
                        },
                    ]}
                    minWidth="min-w-[66rem]"
                    empty="Noch keine Klasse in dieser Einschulung."
                >
                    {house.classes.map((c) => (
                        <TableRow key={c.id}>
                            <TableHead scope="row">
                                <ClassName sekClass={c} listed={listed} />{' '}
                                {c.source === 'connect' ? (
                                    <SourceBadge source={c.source} />
                                ) : null}
                            </TableHead>
                            <TableCell>{divisionLabel(c.division)}</TableCell>
                            <TableCell>{c.teacher_name ?? '–'}</TableCell>
                            <TableCell numeric>{c.assigned ?? '–'}</TableCell>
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
                                    columns={2}
                                    items={
                                        !house.can_edit_classes
                                            ? []
                                            : [
                                                  {
                                                      label: 'Bearbeiten …',
                                                      blocked: null,
                                                      run: () =>
                                                          actions.editClass(
                                                              house,
                                                              c,
                                                          ),
                                                  },
                                                  {
                                                      label: 'Löschen …',
                                                      blocked:
                                                          classDeleteBlocked(c),
                                                      run: () =>
                                                          actions.deleteClass(
                                                              c,
                                                          ),
                                                  },
                                              ]
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            </PageSection>
        );
    });
}
