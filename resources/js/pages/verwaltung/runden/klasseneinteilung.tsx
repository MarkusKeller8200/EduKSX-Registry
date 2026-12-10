import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    Checkbox,
    Field,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useMemo, useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import { kinder, kindern } from '@/lib/kinder';
import { formatDate } from '@/types/shared';

type WishMark = { kind_label: string; outcome: string; outcome_label: string };

type Row = {
    id: string;
    family_name: string;
    given_name: string;
    primary_school: string;
    primary_class: string;
    division: string | null;
    house_id: string | null;
    class_id: string | null;
    lock_version: number | null;
    division_changed: boolean;
    division_mismatch: boolean;
    changed_after_completion: boolean;
    eligible: boolean;
    wishes: WishMark[] | null;
};

type HouseOption = {
    id: string;
    name: string;
    archived: boolean;
    classes: { id: string; name: string; division: string | null }[];
};

type Counts = {
    entering: number;
    eligible: number;
    with_class: number;
    with_class_total: number;
    house_only: number;
    unassigned: number;
    placement_open: number;
};

type Props = {
    round: {
        id: string;
        name: string;
        lock_version: number;
        completed_at: string | null;
        completed_by: string | null;
    };
    students: Row[];
    counts: Counts;
    houses: HouseOption[];
    divisions: string[];
    show_wishes: boolean;
};

/** Ziel einer Zuteilung: «h:<Schulhaus>» (Klasse offen), «c:<Klasse>» oder leer (nicht eingeteilt). */
function targetOf(row: Row): string {
    if (row.class_id) {
        return `c:${row.class_id}`;
    }

    return row.house_id ? `h:${row.house_id}` : '';
}

function TargetOptions({ houses }: { houses: HouseOption[] }) {
    return (
        <>
            {houses.map((h) => (
                <optgroup key={h.id} label={h.name}>
                    {h.archived ? null : (
                        <option value={`h:${h.id}`}>
                            {`${h.name} – Klasse offen`}
                        </option>
                    )}
                    {h.classes.map((c) => (
                        <option key={c.id} value={`c:${c.id}`}>
                            {`${h.name} – ${c.name}${c.division ? ` (Abteilung ${c.division})` : ''}`}
                        </option>
                    ))}
                </optgroup>
            ))}
        </>
    );
}

const STATES = [
    { value: '', label: 'Alle' },
    { value: 'unassigned', label: 'Noch nicht eingeteilt' },
    { value: 'house_only', label: 'Nur Schulhaus, Klasse offen' },
    { value: 'with_class', label: 'Mit Klasse' },
    { value: 'changed', label: 'Abteilung geändert seit Einteilung' },
];

/**
 * Klasseneinteilung einer Einschulung (#31, K2, K3, K7): nur mit «Einteilen» und «Zuteilung lesen» (Auflage 522).
 * Einzeln je Zeile wählen und speichern oder mehrere Kinder markieren und über die Sammelleiste zuteilen; kein
 * automatisches Speichern. Merkmale immer als Text. Wunsch-Merkmal nur Art und Ergebnis, der Text steht beim Kind
 * (Auflage 523). Kinder ohne massgebende Zuteilung erscheinen nur als Zahl.
 */
export default function ClassAssignment({
    round,
    students,
    counts,
    houses,
    divisions,
    show_wishes,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const classHouse = useMemo(() => {
        const map: Record<string, string> = {};
        houses.forEach((h) => h.classes.forEach((c) => (map[c.id] = h.id)));

        return map;
    }, [houses]);
    const schools = useMemo(
        () =>
            Array.from(new Set(students.map((s) => s.primary_school))).sort(
                (a, b) => a.localeCompare(b, 'de-CH'),
            ),
        [students],
    );

    const [division, setDivision] = useState('');
    const [house, setHouse] = useState('');
    const [sekClass, setSekClass] = useState('');
    const [state, setState] = useState('');
    const [school, setSchool] = useState('');
    const [openWishes, setOpenWishes] = useState(false);
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [bulkTarget, setBulkTarget] = useState('');
    const [bulkError, setBulkError] = useState<string | null>(null);
    const [rowTargets, setRowTargets] = useState<Record<string, string>>({});
    const [completing, setCompleting] = useState(false);
    const [processing, setProcessing] = useState(false);

    const shown = students.filter((s) => {
        if (division && s.division !== division) {
            return false;
        }
        if (
            house === 'none'
                ? s.house_id !== null
                : house && s.house_id !== house
        ) {
            return false;
        }
        if (
            sekClass === 'open'
                ? s.class_id !== null || s.house_id === null
                : sekClass && s.class_id !== sekClass
        ) {
            return false;
        }
        if (state === 'unassigned' && s.house_id !== null) {
            return false;
        }
        if (
            state === 'house_only' &&
            (s.house_id === null || s.class_id !== null)
        ) {
            return false;
        }
        if (state === 'with_class' && s.class_id === null) {
            return false;
        }
        if (state === 'changed' && !s.division_changed) {
            return false;
        }
        if (school && s.primary_school !== school) {
            return false;
        }
        if (openWishes && !(s.wishes ?? []).some((w) => w.outcome === 'open')) {
            return false;
        }

        return true;
    });
    const shownSelected = shown.filter((s) => selected.has(s.id));
    const allShownSelected =
        shown.length > 0 && shownSelected.length === shown.length;

    const versions = (rows: Row[]) =>
        Object.fromEntries(rows.map((r) => [r.id, r.lock_version]));

    const submit = (rows: Row[], target: string, onDone?: () => void) => {
        const done = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => onDone?.(),
        };
        if (target === '') {
            router.post(
                `/verwaltung/einschulungen/${round.id}/klasseneinteilung/entfernen`,
                { versions: versions(rows) },
                done,
            );

            return;
        }
        const [kind, id] = target.split(':');
        router.post(
            `/verwaltung/einschulungen/${round.id}/klasseneinteilung`,
            {
                versions: versions(rows),
                house_id: kind === 'c' ? classHouse[id] : id,
                class_id: kind === 'c' ? id : null,
            },
            done,
        );
    };

    const toggle = (id: string, on: boolean) =>
        setSelected((prev) => {
            const next = new Set(prev);
            if (on) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });

    const classOptions = houses
        .filter((h) => !house || house === 'none' || h.id === house)
        .flatMap((h) => h.classes.map((c) => ({ ...c, house: h.name })));
    const columns = 8 + (show_wishes ? 1 : 0);
    const pageError =
        errors.versions ??
        errors.student_ids ??
        errors.house_id ??
        errors.class_id;

    return (
        <AdminLayout>
            <Head title={`Klasseneinteilung – ${round.name}`} />
            <p className="text-sm">
                <Link
                    href={`/verwaltung/einschulungen/${round.id}`}
                    className="underline underline-offset-4"
                >
                    {round.name}
                </Link>
            </p>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold tracking-tight">
                    Schulhaus- und Klasseneinteilung
                </h1>
                <div className="flex flex-wrap gap-2">
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/sek-klassen`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Schulhäuser und Klassen
                    </Link>
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung/uebersicht`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Übersicht je Klasse
                    </Link>
                </div>
            </div>

            <p>
                {`${counts.with_class} von ${kindern(counts.eligible)} mit Klasse eingeteilt, ${counts.house_only} nur mit Schulhaus, ${counts.unassigned} noch nicht eingeteilt.`}
                {counts.placement_open > 0
                    ? ` Zuteilung noch offen: ${kinder(counts.placement_open)} (erscheinen hier, sobald die Zuteilung massgebend ist).`
                    : ''}
            </p>

            {round.completed_at ? (
                <Alert variant="info">
                    {`Einteilung abgeschlossen am ${formatDate(round.completed_at)} durch ${round.completed_by ?? '–'}. Umteilungen bleiben möglich und werden als «nach Abschluss geändert» markiert.`}
                </Alert>
            ) : (
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        variant="outline"
                        onClick={() => setCompleting(true)}
                    >
                        Einteilung abschliessen
                    </Button>
                    <span className="text-sm text-muted-foreground">
                        Möglich, sobald alle einteilbaren Kinder eine Klasse
                        haben.
                    </span>
                </div>
            )}
            {errors.complete || pageError ? (
                <Alert variant="destructive" announce>
                    {errors.complete ?? pageError}
                </Alert>
            ) : null}

            <fieldset className="flex flex-col gap-3 rounded-md border p-4">
                <legend className="px-1 font-semibold">Filter</legend>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="Abteilung">
                        <NativeSelect
                            value={division}
                            onChange={(e) => setDivision(e.target.value)}
                        >
                            <option value="">Alle</option>
                            {divisions.map((d) => (
                                <option key={d} value={d}>
                                    {`Abteilung ${d}`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Schulhaus Sek">
                        <NativeSelect
                            value={house}
                            onChange={(e) => {
                                setHouse(e.target.value);
                                setSekClass('');
                            }}
                        >
                            <option value="">Alle</option>
                            <option value="none">Ohne Schulhaus</option>
                            {houses.map((h) => (
                                <option key={h.id} value={h.id}>
                                    {h.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Klasse Sek">
                        <NativeSelect
                            value={sekClass}
                            onChange={(e) => setSekClass(e.target.value)}
                        >
                            <option value="">Alle</option>
                            <option value="open">Klasse offen</option>
                            {classOptions.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {`${c.house} – ${c.name}`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Stand">
                        <NativeSelect
                            value={state}
                            onChange={(e) => setState(e.target.value)}
                        >
                            {STATES.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Primarschule">
                        <NativeSelect
                            value={school}
                            onChange={(e) => setSchool(e.target.value)}
                        >
                            <option value="">Alle</option>
                            {schools.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {show_wishes ? (
                        <div className="flex items-end">
                            <Checkbox
                                label="Nur mit offenen Wünschen"
                                checked={openWishes}
                                onChange={(e) =>
                                    setOpenWishes(e.target.checked)
                                }
                            />
                        </div>
                    ) : null}
                </div>
            </fieldset>
            <p className="text-sm" role="status" aria-live="polite">
                {`${kinder(shown.length)} angezeigt, ${selected.size} ausgewählt.`}
            </p>

            {selected.size > 0 ? (
                <section
                    aria-label="Sammelauswahl"
                    className="sticky top-12 z-10 flex flex-wrap items-end gap-3 rounded-md border bg-background p-3 shadow-sm"
                >
                    <p className="font-semibold">{`${kinder(selected.size)} ausgewählt`}</p>
                    <Field label="Zuteilen zu …" error={bulkError ?? undefined}>
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={bulkTarget}
                            onChange={(e) => {
                                setBulkTarget(e.target.value);
                                setBulkError(null);
                            }}
                        >
                            <TargetOptions houses={houses} />
                        </NativeSelect>
                    </Field>
                    <Button
                        loading={processing}
                        onClick={() => {
                            if (bulkTarget === '') {
                                setBulkError(
                                    'Bitte Schulhaus oder Klasse wählen.',
                                );

                                return;
                            }
                            submit(
                                students.filter((s) => selected.has(s.id)),
                                bulkTarget,
                                () => {
                                    setSelected(new Set());
                                    setRowTargets({});
                                },
                            );
                        }}
                    >
                        Zuteilen
                    </Button>
                    <Button
                        variant="outline"
                        disabled={processing}
                        onClick={() =>
                            submit(
                                students.filter((s) => selected.has(s.id)),
                                '',
                                () => {
                                    setSelected(new Set());
                                    setRowTargets({});
                                },
                            )
                        }
                    >
                        Einteilung entfernen
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={() => setSelected(new Set())}
                    >
                        Auswahl aufheben
                    </Button>
                </section>
            ) : null}

            <Table scrollLabel="Kinder der Einschulung">
                <TableCaption>
                    Eintretende Kinder mit massgebender Zuteilung und ihre
                    Einteilung
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">
                            <Checkbox
                                label={
                                    <span className="sr-only">
                                        Alle angezeigten Kinder auswählen
                                    </span>
                                }
                                checked={allShownSelected}
                                indeterminate={
                                    shownSelected.length > 0 &&
                                    !allShownSelected
                                }
                                onChange={(e) =>
                                    setSelected((prev) => {
                                        const next = new Set(prev);
                                        shown.forEach((s) =>
                                            e.target.checked
                                                ? next.add(s.id)
                                                : next.delete(s.id),
                                        );

                                        return next;
                                    })
                                }
                            />
                        </TableHead>
                        <TableHead scope="col">Name</TableHead>
                        <TableHead scope="col">Vorname</TableHead>
                        <TableHead scope="col">Primarschule</TableHead>
                        <TableHead scope="col">Klasse Primar</TableHead>
                        <TableHead scope="col">Abteilung</TableHead>
                        {show_wishes ? (
                            <TableHead scope="col">Wünsche</TableHead>
                        ) : null}
                        <TableHead scope="col">Einteilung Sek</TableHead>
                        <TableHead scope="col">Hinweise</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {shown.length === 0 ? (
                        <TableEmpty colSpan={columns}>
                            Keine Kinder für diese Auswahl.
                        </TableEmpty>
                    ) : (
                        shown.map((s) => {
                            const name = `${s.given_name} ${s.family_name}`;
                            const current = targetOf(s);
                            const target = rowTargets[s.id] ?? current;
                            const notes = [
                                !s.eligible
                                    ? 'keine massgebende Zuteilung'
                                    : null,
                                s.division_changed
                                    ? 'Abteilung geändert seit Einteilung'
                                    : null,
                                s.division_mismatch
                                    ? 'Abteilung passt nicht zur Klasse'
                                    : null,
                                s.changed_after_completion
                                    ? 'nach Abschluss geändert'
                                    : null,
                            ].filter((n): n is string => n !== null);

                            return (
                                <TableRow key={s.id}>
                                    <TableCell>
                                        <Checkbox
                                            label={
                                                <span className="sr-only">{`${name} auswählen`}</span>
                                            }
                                            checked={selected.has(s.id)}
                                            onChange={(e) =>
                                                toggle(s.id, e.target.checked)
                                            }
                                        />
                                    </TableCell>
                                    <TableHead scope="row">
                                        <Link
                                            href={`/verwaltung/kinder/${s.id}`}
                                            className="underline underline-offset-4"
                                        >
                                            {s.family_name}
                                        </Link>
                                    </TableHead>
                                    <TableCell>{s.given_name}</TableCell>
                                    <TableCell>{s.primary_school}</TableCell>
                                    <TableCell>{s.primary_class}</TableCell>
                                    <TableCell>
                                        {s.division
                                            ? `Abteilung ${s.division}`
                                            : '–'}
                                    </TableCell>
                                    {show_wishes ? (
                                        <TableCell>
                                            {s.wishes && s.wishes.length > 0
                                                ? s.wishes
                                                      .map(
                                                          (w) =>
                                                              `${w.kind_label}: ${w.outcome_label}`,
                                                      )
                                                      .join('; ')
                                                : '–'}
                                        </TableCell>
                                    ) : null}
                                    <TableCell>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <NativeSelect
                                                aria-label={`Einteilung für ${name}`}
                                                value={target}
                                                disabled={
                                                    !s.eligible &&
                                                    current === ''
                                                }
                                                onChange={(e) =>
                                                    setRowTargets((prev) => ({
                                                        ...prev,
                                                        [s.id]: e.target.value,
                                                    }))
                                                }
                                            >
                                                <option value="">
                                                    nicht eingeteilt
                                                </option>
                                                {s.eligible ? (
                                                    <TargetOptions
                                                        houses={houses}
                                                    />
                                                ) : null}
                                            </NativeSelect>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    target === current ||
                                                    processing
                                                }
                                                aria-label={`Einteilung für ${name} speichern`}
                                                onClick={() =>
                                                    submit([s], target, () =>
                                                        setRowTargets(
                                                            (prev) => {
                                                                const next = {
                                                                    ...prev,
                                                                };
                                                                delete next[
                                                                    s.id
                                                                ];

                                                                return next;
                                                            },
                                                        ),
                                                    )
                                                }
                                            >
                                                Speichern
                                            </Button>
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {notes.length > 0
                                            ? notes.join('; ')
                                            : '–'}
                                    </TableCell>
                                </TableRow>
                            );
                        })
                    )}
                </TableBody>
            </Table>

            <AlertDialog
                open={completing}
                onOpenChange={(open) => (open ? null : setCompleting(false))}
                title="Einteilung abschliessen?"
                description="Der Vermerk «abgeschlossen am … durch …» wird gesetzt. Umteilungen bleiben danach möglich und werden markiert. Ein Zugang für die Klassenlehrpersonen der Sek entsteht dadurch noch nicht."
                confirmLabel="Abschliessen"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/klasseneinteilung/abschliessen`,
                        { lock_version: round.lock_version },
                        { preserveScroll: true },
                    );
                    setCompleting(false);
                }}
            />
        </AdminLayout>
    );
}
