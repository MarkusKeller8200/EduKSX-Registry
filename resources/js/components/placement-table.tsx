import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import type { ReactNode } from 'react';
import {
    ChildName,
    ClearButton,
    DivisionButtons,
    GROUP_ATTRIBUTE,
    LevelSelect,
    PlacementBadge,
    ROWS_ATTRIBUTE,
    ROWS_CLASS,
    TalkLink,
    placementKeys,
} from '@/components/placement-parts';
import type { Placements } from '@/hooks/use-placements';
import { FOCUS_RING } from '@/lib/focus';
import type { PlacementModel, PlacementStudent } from '@/types/placement';

/**
 * Ab welcher Breite des Inhalts die Tabelle ganz Platz hat; darunter steht eine Liste. So scrollt sie nie seitwärts, und
 * der Tabellenkopf kann beim Scrollen der Seite oben stehen bleiben.
 */
const LAYOUTS = [
    { table: '@3xl:block', list: '@3xl:hidden' },
    { table: '@4xl:block', list: '@4xl:hidden' },
    { table: '@min-[60rem]:block', list: '@min-[60rem]:hidden' },
];

type Props = {
    students: PlacementStudent[];
    model: PlacementModel;
    errors: Placements['errors'];
    change: Placements['change'];
    /** ohne Treffer */
    empty: ReactNode;
    classic: boolean;
};

/** Zuteilung der Klasse: eine Zeile je Kind; auf schmalen Bildschirmen eine Liste mit denselben Eingaben. */
export function PlacementTable(props: Props) {
    const { students, model, errors, change, empty, classic } = props;
    const layout = LAYOUTS[Math.ceil(model.subjects.length / 2)];

    return (
        <div className="@container">
            <div
                className={cn(
                    // ohne eigenen Scrollbereich, sonst bliebe der Kopf nicht stehen
                    'hidden [&_[data-slot=table-container]]:overflow-visible',
                    layout.table,
                    ROWS_CLASS,
                )}
                {...ROWS_ATTRIBUTE}
            >
                <Table className="[&_td]:py-1.5 [&_td:first-child]:pl-4 [&_td:last-child]:pr-4 [&_th:first-child]:pl-4 [&_th:last-child]:pr-4">
                    <TableCaption className="sr-only">
                        Zuteilung der Klasse
                    </TableCaption>
                    <TableHeader
                        className={cn(
                            'sticky top-12 z-(--layer-raised) [&_th]:text-inherit',
                            classic
                                ? 'bg-card'
                                : 'bg-secondary text-secondary-foreground',
                        )}
                    >
                        <TableRow>
                            <TableHead>Kind</TableHead>
                            {classic ? (
                                model.divisions.map((d) => (
                                    <TableHead
                                        key={d.value}
                                        className="w-14 text-center!"
                                    >
                                        {d.label}
                                    </TableHead>
                                ))
                            ) : (
                                <TableHead className="w-48">
                                    Abteilung
                                </TableHead>
                            )}
                            {model.subjects.map((s) => (
                                <TableHead key={s.value} className="w-24">
                                    {s.label}
                                </TableHead>
                            ))}
                            <TableHead className="w-10">
                                <span className="sr-only">Leeren</span>
                            </TableHead>
                            <TableHead className="w-40">Stand</TableHead>
                            <TableHead className="w-32">Formular</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {students.length === 0 ? (
                            <TableEmpty
                                colSpan={
                                    4 +
                                    model.subjects.length +
                                    (classic ? model.divisions.length : 1)
                                }
                            >
                                {empty}
                            </TableEmpty>
                        ) : (
                            students.map((student) => {
                                const row = {
                                    student,
                                    model,
                                    onChange: (
                                        part: Parameters<typeof change>[1],
                                    ) => change(student, part),
                                };

                                return (
                                    <TableRow
                                        key={student.id}
                                        {...(classic ? GROUP_ATTRIBUTE : {})}
                                    >
                                        <TableCell>
                                            <ChildName
                                                student={student}
                                                error={errors[student.id]}
                                            />
                                        </TableCell>
                                        {classic ? (
                                            <DivisionCells {...row} />
                                        ) : (
                                            <TableCell>
                                                <DivisionButtons {...row} />
                                            </TableCell>
                                        )}
                                        {model.subjects.map((subject) => (
                                            <TableCell key={subject.value}>
                                                <LevelSelect
                                                    {...row}
                                                    subject={subject}
                                                />
                                            </TableCell>
                                        ))}
                                        <TableCell className="px-0">
                                            <ClearButton {...row} />
                                        </TableCell>
                                        <TableCell>
                                            <PlacementBadge student={student} />
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            <TalkLink student={student} />
                                        </TableCell>
                                    </TableRow>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </div>
            <div className={cn(layout.list, ROWS_CLASS)} {...ROWS_ATTRIBUTE}>
                {students.length === 0 ? (
                    <p className="p-4 text-center text-sm">{empty}</p>
                ) : null}
                <ul className="flex flex-col divide-y divide-border">
                    {students.map((student) => {
                        const row = {
                            student,
                            model,
                            onChange: (part: Parameters<typeof change>[1]) =>
                                change(student, part),
                        };

                        return (
                            <li
                                key={student.id}
                                className="flex flex-col gap-3 p-4"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <ChildName
                                        student={student}
                                        error={errors[student.id]}
                                    />
                                    <PlacementBadge student={student} />
                                </div>
                                <div className="flex items-center gap-1">
                                    <DivisionButtons
                                        {...row}
                                        className="max-w-md flex-1"
                                    />
                                    <ClearButton {...row} />
                                </div>
                                {model.subjects.length > 0 ? (
                                    <dl className="grid max-w-md grid-cols-2 gap-3 text-sm">
                                        {model.subjects.map((subject) => (
                                            <div
                                                key={subject.value}
                                                className="flex flex-col gap-1"
                                            >
                                                <dt>{subject.label}</dt>
                                                <dd>
                                                    <LevelSelect
                                                        {...row}
                                                        subject={subject}
                                                    />
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                ) : null}
                                <TalkLink student={student} />
                            </li>
                        );
                    })}
                </ul>
            </div>
        </div>
    );
}

/** «Klassisch»: je Abteilung eine Spalte mit Auswahlknopf, dieselben Tasten. */
function DivisionCells({
    student,
    model,
    onChange,
}: Parameters<typeof DivisionButtons>[0]) {
    return model.divisions.map((d) => (
        <TableCell key={d.value} className="text-center">
            <input
                type="radio"
                className={cn('size-5 accent-primary-mark', FOCUS_RING)}
                name={`division-${student.id}`}
                value={d.value}
                data-division={d.value}
                checked={student.division === d.value}
                disabled={!student.editable}
                aria-label={`Abteilung ${d.label}, ${student.name}`}
                onChange={() => onChange({ division: d.value })}
                onKeyDown={(event) => placementKeys(event, { model, onChange })}
            />
        </TableCell>
    ));
}
