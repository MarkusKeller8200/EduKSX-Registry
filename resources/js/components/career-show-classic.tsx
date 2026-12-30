import { Button, TableCell, TableRow } from '@eduksx/ui';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { HouseLabel } from '@/components/house-label';
import { PageSection } from '@/components/page-layout';
import {
    type CareerEvent,
    careerRows,
    type ClassAssignment,
} from '@/lib/career-timeline';
import { formatDate } from '@/types/shared';

/**
 * Ereignisse und Klassenzuteilungen im Stil «Klassisch»: die ursprünglichen Tabellen, mit denselben Angaben und Aktionen wie
 * die Zeitleiste in «Campus», neueste zuerst.
 */
export function CareerShowClassic({
    events,
    assignments,
    showHouses,
    sensitive,
    onEdit,
    onDelete,
    onAssign,
    onCorrect,
}: {
    /** älteste zuerst */
    events: CareerEvent[];
    /** neueste zuerst */
    assignments: ClassAssignment[];
    showHouses: boolean;
    sensitive: boolean;
    /** null = ohne Recht */
    onEdit: ((event: CareerEvent) => void) | null;
    onDelete: ((event: CareerEvent) => void) | null;
    onAssign: (() => void) | null;
    onCorrect: ((a: ClassAssignment) => void) | null;
}) {
    const levels = events.some((e) => e.levels);
    // dieselbe Bezeichnung wie in der Zeitleiste, z. B. «Umstufung»
    const rows = careerRows(events, []);
    const actions = (onEdit ? 1 : 0) + (onDelete ? 1 : 0);

    return (
        <>
            <PageSection
                number={1}
                title="Ereignisse"
                description={
                    !sensitive ? (
                        <p>
                            Abteilung und Bemerkungen sehen nur Schulleitung und
                            Administration.
                        </p>
                    ) : null
                }
                panel={false}
            >
                <ClassicTable
                    title="Ereignisse der Schullaufbahn"
                    note="neueste zuerst"
                    minWidth="min-w-[66rem]"
                    columns={[
                        { label: 'Datum', width: 'w-[7rem]' },
                        { label: 'Schuljahr', width: 'w-[6.5rem]' },
                        { label: 'Ereignis', width: 'w-[8rem]' },
                        { label: 'Stufe danach', width: 'w-[7rem]' },
                        ...(sensitive
                            ? [
                                  {
                                      label: levels
                                          ? 'Abteilung und Anforderungsstufen'
                                          : 'Abteilung',
                                      width: levels ? undefined : 'w-[6rem]',
                                  },
                              ]
                            : []),
                        { label: 'Herkunft' },
                        { label: 'Ziel' },
                        ...(sensitive ? [{ label: 'Bemerkung' }] : []),
                        ...(actions === 0
                            ? []
                            : [
                                  {
                                      label: 'Aktionen',
                                      width: ACTIONS_WIDTH[1],
                                  },
                              ]),
                    ]}
                    empty="Keine Ereignisse."
                >
                    {rows.map(({ event, label }) =>
                        event === null ? null : (
                            <TableRow key={event.id}>
                                <TableCell>
                                    {formatDate(event.occurred_on)}
                                </TableCell>
                                <TableCell>{event.school_year}</TableCell>
                                <TableCell>{label}</TableCell>
                                <TableCell>{event.placement ?? '–'}</TableCell>
                                {sensitive ? (
                                    <TableCell>
                                        {event.division ?? '–'}
                                        {event.levels ? (
                                            <span className="block text-sm text-muted-foreground">
                                                {event.levels}
                                            </span>
                                        ) : null}
                                    </TableCell>
                                ) : null}
                                <TableCell>
                                    {event.origin_school ?? '–'}
                                </TableCell>
                                <TableCell>
                                    {event.destination_school ?? '–'}
                                </TableCell>
                                {sensitive ? (
                                    <TableCell className="whitespace-pre-line">
                                        {event.note ?? '–'}
                                    </TableCell>
                                ) : null}
                                {actions > 0 ? (
                                    <TableCell>
                                        <ClassicActions
                                            id={event.id}
                                            name={`${label} vom ${formatDate(event.occurred_on)}`}
                                            columns={1}
                                            items={[
                                                ...(onEdit
                                                    ? [
                                                          {
                                                              label: 'Bearbeiten',
                                                              blocked: null,
                                                              run: () =>
                                                                  onEdit(event),
                                                          },
                                                      ]
                                                    : []),
                                                ...(onDelete
                                                    ? [
                                                          {
                                                              label: 'Löschen',
                                                              blocked: null,
                                                              run: () =>
                                                                  onDelete(
                                                                      event,
                                                                  ),
                                                          },
                                                      ]
                                                    : []),
                                            ]}
                                        />
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ),
                    )}
                </ClassicTable>
            </PageSection>
            {showHouses ? (
                <PageSection
                    number={2}
                    id="klassen-titel"
                    title="Schulhaus und Klasse"
                    description={
                        onAssign !== null && assignments.length === 0 ? (
                            <p>
                                Ohne Eintrag gilt das Schulhaus aus dem
                                Übertritt. Fehlt es auch dort, sehen alle
                                Schulleitungen die Person.
                            </p>
                        ) : null
                    }
                    panel={false}
                >
                    <ClassicTable
                        title="Klassenzuteilungen"
                        note="neueste zuerst"
                        minWidth="min-w-[48rem]"
                        actions={
                            onAssign !== null ? (
                                <Button variant="outline" onClick={onAssign}>
                                    Schulhaus zuordnen
                                </Button>
                            ) : null
                        }
                        columns={[
                            { label: 'Schuljahr', width: 'w-[7rem]' },
                            { label: 'Zeitraum' },
                            { label: 'Schulhaus' },
                            { label: 'Klasse' },
                            ...(onCorrect !== null
                                ? [
                                      {
                                          label: 'Aktionen',
                                          width: ACTIONS_WIDTH[1],
                                      },
                                  ]
                                : []),
                        ]}
                        empty="Noch kein Schulhaus erfasst."
                    >
                        {assignments.map((a) => (
                            <TableRow key={a.id}>
                                <TableCell>{a.school_year}</TableCell>
                                <TableCell>
                                    ab {formatDate(a.starts_on)}
                                    {a.ends_on
                                        ? ` bis ${formatDate(a.ends_on)}`
                                        : ''}
                                </TableCell>
                                <TableCell>
                                    <HouseLabel name={a.school_house_name} />
                                </TableCell>
                                <TableCell>
                                    {a.class_name ?? 'Klasse noch offen'}
                                </TableCell>
                                {onCorrect !== null ? (
                                    <TableCell>
                                        <ClassicActions
                                            id={a.id}
                                            name={`Schulhaus ab ${formatDate(a.starts_on)}`}
                                            columns={1}
                                            items={[
                                                {
                                                    label: 'Korrigieren',
                                                    blocked: null,
                                                    run: () => onCorrect(a),
                                                },
                                            ]}
                                        />
                                    </TableCell>
                                ) : null}
                            </TableRow>
                        ))}
                    </ClassicTable>
                </PageSection>
            ) : null}
        </>
    );
}
