import {
    Field,
    Input,
    NativeSelect,
    Pagination,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { CircleCheck, CircleX, TriangleAlert } from '@eduksx/ui/lucide';
import { useState, type ReactNode } from 'react';
import { EmptyResult } from '@/components/empty-result';
import {
    bistaState,
    bistaText,
    classText,
    filterStudents,
    NO_FILTER,
    sortStudents,
    type BistaField,
    type PrimaryStudent,
    type SortKey,
    type DetailsFilter,
    type StudentFilter,
    type StudentSort,
    type StudentView,
} from '@/lib/primary-students';

const PAGE_SIZE = 10;

const COLUMNS: { key: SortKey; label: string }[] = [
    { key: 'family_name', label: 'Name' },
    { key: 'given_name', label: 'Vorname' },
    { key: 'school', label: 'Schulhaus' },
    { key: 'class', label: 'Klasse' },
    { key: 'bista', label: 'BISTA-Stand' },
];

export const VIEW_LABELS: Record<StudentView, string> = {
    all: 'Alle Lernenden',
    unassigned: 'Ohne Klasse',
    ahv: 'Ohne gültige AHV-Nummer',
};

const BISTA = {
    complete: { icon: CircleCheck, tone: 'text-success' },
    incomplete: { icon: TriangleAlert, tone: 'text-value-amber-foreground' },
    invalid: { icon: CircleX, tone: 'text-destructive-foreground' },
};

/** BISTA-Stand mit Symbol und Namen der Felder; nie ein Wert (Auflage 460). */
function BistaStatus({
    student,
    labels,
}: {
    student: PrimaryStudent;
    labels: Record<BistaField, string>;
}) {
    const { icon: Icon, tone } = BISTA[bistaState(student)];

    return (
        <span className={`flex items-start gap-2 ${tone}`}>
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
            {bistaText(student, labels)}
        </span>
    );
}

/**
 * Lernende der Schulgemeinde (#904): Suche, Filter nach Klasse und fehlenden Angaben, Sortierung je Spalte und Seiten zu zehn
 * Einträgen. `filter` liegt bei der Seite, damit auch die Kennzahlen darüber filtern.
 */
export function PrimaryStudentsTable({
    students,
    labels,
    filter,
    onFilter,
    viewSelect = false,
    actions,
}: {
    students: PrimaryStudent[];
    labels: Record<BistaField, string>;
    filter: StudentFilter;
    onFilter: (filter: StudentFilter) => void;
    /** Auswahl als Feld statt über Kennzahlen («Klassisch») */
    viewSelect?: boolean;
    /** Knöpfe je Zeile; ohne = keine Spalte */
    actions?: (student: PrimaryStudent) => ReactNode;
}) {
    const [sort, setSort] = useState<StudentSort>({
        key: 'family_name',
        direction: 'asc',
    });
    // gilt für die Auswahl, zu der geblättert wurde: Jeder neue Filter und jede Sortierung beginnt auf Seite 1
    const [paged, setPaged] = useState({ filter, sort, page: 1 });
    // die gewählte Klasse steht immer zur Wahl, auch wenn niemand (mehr) darin ist
    const classNames = [
        ...new Set([...students.map(classText), filter.className]),
    ]
        .filter((name) => name !== '')
        .sort((a, b) => a.localeCompare(b, 'de-CH', { numeric: true }));
    const shown = sortStudents(filterStudents(students, filter), sort);
    const pageCount = Math.max(1, Math.ceil(shown.length / PAGE_SIZE));
    const current =
        paged.filter === filter && paged.sort === sort
            ? Math.min(paged.page, pageCount)
            : 1;
    const from = (current - 1) * PAGE_SIZE;
    const rows = shown.slice(from, from + PAGE_SIZE);
    const columns = COLUMNS.length + (actions ? 1 : 0);
    const change = (part: Partial<StudentFilter>) =>
        onFilter({ ...filter, ...part });

    return (
        <div className="flex min-w-0 flex-col gap-4">
            {students.length > 0 ? (
                <div className="flex flex-wrap items-end gap-4">
                    <Field label="Name suchen">
                        <Input
                            type="search"
                            value={filter.query}
                            onChange={(e) => change({ query: e.target.value })}
                        />
                    </Field>
                    <Field label="Klasse">
                        <NativeSelect
                            value={filter.className}
                            onChange={(e) =>
                                change({ className: e.target.value })
                            }
                        >
                            <option value="">Alle Klassen</option>
                            {classNames.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {viewSelect ? (
                        <Field label="Auswahl">
                            <NativeSelect
                                value={filter.view}
                                onChange={(e) =>
                                    change({
                                        view: e.target.value as StudentView,
                                    })
                                }
                            >
                                {Object.entries(VIEW_LABELS).map(
                                    ([view, label]) => (
                                        <option key={view} value={view}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        </Field>
                    ) : null}
                    <Field label="Angaben">
                        <NativeSelect
                            value={filter.details}
                            onChange={(e) =>
                                change({
                                    details: e.target.value as DetailsFilter,
                                })
                            }
                        >
                            <option value="">Alle</option>
                            <option value="offen">Nachzutragen</option>
                            <option value="vollstaendig">
                                Nichts nachzutragen
                            </option>
                        </NativeSelect>
                    </Field>
                </div>
            ) : null}
            <Table scrollLabel="Lernende der Schulgemeinde">
                <TableCaption className="sr-only">
                    Lernende der Schulgemeinde mit Schulhaus, Klasse und
                    BISTA-Stand
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        {COLUMNS.map(({ key, label }) => (
                            <TableHead
                                key={key}
                                sort={
                                    sort.key === key ? sort.direction : 'none'
                                }
                                onSort={() =>
                                    setSort({
                                        key,
                                        direction:
                                            sort.key === key &&
                                            sort.direction === 'asc'
                                                ? 'desc'
                                                : 'asc',
                                    })
                                }
                            >
                                {label}
                            </TableHead>
                        ))}
                        {actions ? <TableHead>Aktion</TableHead> : null}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {students.length === 0 ? (
                        <TableEmpty colSpan={columns}>
                            Noch keine Lernenden. Importieren Sie die
                            Klassenliste oder erfassen Sie die Lernenden
                            einzeln.
                        </TableEmpty>
                    ) : rows.length === 0 ? (
                        <TableEmpty colSpan={columns}>
                            <EmptyResult
                                text="Niemand passt zu dieser Auswahl."
                                onReset={() => change(NO_FILTER)}
                            />
                        </TableEmpty>
                    ) : (
                        rows.map((s) => (
                            <TableRow key={s.id}>
                                <TableCell>{s.family_name}</TableCell>
                                <TableCell>{s.given_name}</TableCell>
                                <TableCell>{s.school || '–'}</TableCell>
                                <TableCell>{s.class || '–'}</TableCell>
                                <TableCell>
                                    <BistaStatus student={s} labels={labels} />
                                </TableCell>
                                {actions ? (
                                    <TableCell>{actions(s)}</TableCell>
                                ) : null}
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            {students.length > 0 ? (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm" role="status">
                        {shown.length === 0
                            ? `0 von ${students.length}`
                            : `${from + 1}–${from + rows.length} von ${shown.length}`}
                        {shown.length > 0 && shown.length < students.length
                            ? ` (insgesamt ${students.length})`
                            : ''}
                    </p>
                    <Pagination
                        page={current}
                        pageCount={pageCount}
                        onPageChange={(page) =>
                            setPaged({ filter, sort, page })
                        }
                        label="Seiten der Lernenden"
                    />
                </div>
            ) : null}
        </div>
    );
}
