import { Link, usePage } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Button,
    Card,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    Pagination,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import {
    ChevronDown,
    Gavel,
    Lightbulb,
    MousePointerClick,
    SlidersHorizontal,
    UserRound,
    Users,
} from '@eduksx/ui/lucide';
import { useRef, useState } from 'react';
import { CHECK_TONES, CheckList } from '@/components/check-list';
import { EmptyResult } from '@/components/empty-result';
import { HouseDot, HouseLabel } from '@/components/house-label';
import { SaveButton } from '@/components/save-button';
import { StateBadge } from '@/components/state-badge';
import { WishFulfilment, WishRelations } from '@/components/wish-parts';
import {
    ASSIGNMENT_FLAGS,
    ASSIGNMENT_STATES,
} from '@/hooks/use-assignment-list';
import type { AssignmentList } from '@/hooks/use-assignment-list';
import { FOCUS_RING } from '@/lib/focus';
import { learners, ofLearners } from '@/lib/learners';
import {
    fullName,
    placeFromKey,
    placeKey,
    wishTitle,
    wishWhereabouts,
} from '@/lib/placement-check';
import type { AssignmentIndex, CheckTone } from '@/lib/placement-check';
import { counts as countsWish, wishState } from '@/lib/wish-check';
import type { PlaceOf } from '@/lib/wish-check';
import type { AssignmentBoard, Learner } from '@/types/class-assignment';
import type { SharedProps } from '@/types/shared';
import { softHyphens } from '@/lib/soft-hyphens';

const PAGE_SIZE = 10;
const LIST_HEADING = 'einteilen-liste';
const PANEL_HEADING = 'einteilen-person';

/** «Lernende einteilen» im Stil «Campus» (#754): Filterzeile, Liste mit Mehrfachauswahl, rechts der Bearbeitungsbereich */
export function AssignmentCampus({
    board,
    list,
}: {
    board: AssignmentBoard;
    list: AssignmentList;
}) {
    const { shown, selected, setSelected, filters, selectedRows } = list;
    const [page, setPage] = useState(1);
    const pageCount = Math.max(1, Math.ceil(shown.length / PAGE_SIZE));
    const current = Math.min(page, pageCount);
    const first = (current - 1) * PAGE_SIZE;
    const rows = shown.slice(first, first + PAGE_SIZE);
    const listHeading = useRef<HTMLHeadingElement>(null);
    const onPage = rows.filter((s) => selected.has(s.id));

    const toggle = (ids: string[], on: boolean) => {
        const next = new Set(selected);
        ids.forEach((id) => (on ? next.add(id) : next.delete(id)));
        setSelected(next);
    };
    /** Name in der Liste: nur diese Person öffnen und dorthin springen */
    const open = (s: Learner) => {
        setSelected(new Set([s.id]));
        window.setTimeout(
            () => document.getElementById(PANEL_HEADING)?.focus(),
            0,
        );
    };

    return (
        <>
            <FilterRow board={board} list={list} onChange={() => setPage(1)} />
            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(20rem,2fr)]">
                <Card className="flex min-w-0 flex-col gap-3 p-4 sm:p-5">
                    <div className="flex items-center gap-3">
                        <Users
                            className="size-6 shrink-0 text-link"
                            aria-hidden
                        />
                        <h2
                            id={LIST_HEADING}
                            ref={listHeading}
                            tabIndex={-1}
                            className="mr-auto font-title text-xl font-bold outline-none"
                        >
                            {filters.state === 'all'
                                ? 'Alle Lernenden'
                                : ASSIGNMENT_STATES.find(
                                      (s) => s.value === filters.state,
                                  )?.label}
                        </h2>
                        <Badge variant="secondary" className="text-base">
                            {shown.length}
                        </Badge>
                    </div>
                    {shown.length === 0 ? (
                        <div className="py-8 text-center">
                            {board.students.length === 0 ? (
                                'Noch keine Lernenden mit massgebender Zuteilung.'
                            ) : (
                                <EmptyResult
                                    text="Keine Lernenden für diese Auswahl."
                                    onReset={list.reset}
                                />
                            )}
                        </div>
                    ) : (
                        <Table scrollLabel="Lernende">
                            <TableCaption className="sr-only">
                                Lernende mit massgebender Zuteilung und ihre
                                Einteilung
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col" className="w-10">
                                        <Checkbox
                                            label={
                                                <span className="sr-only">
                                                    Alle auf dieser Seite
                                                    auswählen
                                                </span>
                                            }
                                            checked={
                                                onPage.length === rows.length
                                            }
                                            indeterminate={
                                                onPage.length > 0 &&
                                                onPage.length < rows.length
                                            }
                                            onChange={(e) =>
                                                toggle(
                                                    rows.map((s) => s.id),
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                    </TableHead>
                                    <TableHead scope="col">Name</TableHead>
                                    <TableHead scope="col">
                                        Primarschule
                                    </TableHead>
                                    <TableHead scope="col">Abteilung</TableHead>
                                    <TableHead scope="col">
                                        Schulhaus Sek
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((s) => (
                                    <ListRow
                                        key={s.id}
                                        learner={s}
                                        list={list}
                                        checked={selected.has(s.id)}
                                        onCheck={(on) => toggle([s.id], on)}
                                        onOpen={() => open(s)}
                                    />
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    {shown.length > 0 ? (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm" role="status">
                                {`${first + 1}–${first + rows.length} von ${shown.length}`}
                                {selectedRows.length > 0
                                    ? `, ${selectedRows.length} ausgewählt`
                                    : ''}
                            </p>
                            <div className="flex flex-wrap items-center gap-3">
                                {selectedRows.length < shown.length &&
                                onPage.length === rows.length &&
                                pageCount > 1 ? (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            setSelected(
                                                new Set(shown.map((s) => s.id)),
                                            )
                                        }
                                    >
                                        {`Alle ${shown.length} auswählen`}
                                    </Button>
                                ) : null}
                                <Pagination
                                    page={current}
                                    pageCount={pageCount}
                                    onPageChange={setPage}
                                    siblings={0}
                                    label="Seiten der Liste"
                                />
                            </div>
                        </div>
                    ) : null}
                </Card>
                <EditPanel
                    // neue Auswahl = neue Eingabe
                    key={selectedRows.map((s) => s.id).join()}
                    rows={selectedRows}
                    list={list}
                    divisions={board.divisions}
                    canRemove={board.can_remove}
                    onDone={() => {
                        setSelected(new Set());
                        window.setTimeout(
                            () => listHeading.current?.focus(),
                            0,
                        );
                    }}
                />
            </div>
            {board.show_wishes ? (
                <WishFulfilment
                    wishes={list.index.wishes}
                    placeOf={list.placeOf}
                    className="rounded-xl border border-border bg-card p-4 shadow-card sm:p-5"
                />
            ) : null}
        </>
    );
}

function FilterRow({
    board: { houses, divisions, show_wishes },
    list,
    onChange,
}: {
    board: AssignmentBoard;
    list: AssignmentList;
    onChange: () => void;
}) {
    const { filters, schools } = list;
    const setFilter: AssignmentList['setFilter'] = (patch) => {
        list.setFilter(patch);
        onChange();
    };
    const more =
        (filters.school ? 1 : 0) +
        (filters.state === 'changed' ? 1 : 0) +
        ASSIGNMENT_FLAGS.filter(({ key }) => filters[key]).length;
    const classes = houses
        .filter(
            (h) =>
                !filters.house ||
                filters.house === 'none' ||
                h.id === filters.house,
        )
        .flatMap((h) => h.classes.map((c) => ({ ...c, house: h.name })));

    return (
        <search className="rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card">
            <div className="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr]">
                <Field label="Name suchen">
                    <Input
                        type="search"
                        value={list.search}
                        onChange={(e) => {
                            list.setSearch(e.target.value);
                            onChange();
                        }}
                    />
                </Field>
                <Field label="Abteilung">
                    <NativeSelect
                        value={filters.division}
                        onChange={(e) =>
                            setFilter({ division: e.target.value })
                        }
                    >
                        <option value="">Alle</option>
                        {divisions.map((d) => (
                            <option
                                key={d}
                                value={d}
                            >{`Abteilung ${d}`}</option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label="Schulhaus Sek">
                    <NativeSelect
                        value={filters.house}
                        onChange={(e) =>
                            setFilter({ house: e.target.value, class: '' })
                        }
                    >
                        <option value="">Alle</option>
                        <option value="none">Ohne Schulhaus</option>
                        {houses
                            .filter((h) => h.elsewhere === null)
                            .map((h) => (
                                <option key={h.id} value={h.id}>
                                    {softHyphens(h.name)}
                                </option>
                            ))}
                    </NativeSelect>
                </Field>
                <Field label="Klasse Sek">
                    <NativeSelect
                        value={filters.class}
                        onChange={(e) =>
                            // die Vorgabe «Ohne Klasse» schlösse jede Klasse aus
                            setFilter({
                                class: e.target.value,
                                ...(e.target.value !== ''
                                    ? { state: 'all' }
                                    : {}),
                            })
                        }
                    >
                        <option value="">Alle</option>
                        <option value="open">Klasse noch offen</option>
                        {classes.map((c) => (
                            <option key={c.id} value={c.id}>
                                {`${c.name} – ${c.house}`}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <details className="group mt-3" open={more > 0 || undefined}>
                <summary
                    className={cn(
                        'flex w-fit cursor-pointer list-none items-center gap-2 font-medium [&::-webkit-details-marker]:hidden',
                        FOCUS_RING,
                    )}
                >
                    <SlidersHorizontal
                        className="size-4 text-link"
                        aria-hidden
                    />
                    {more > 0 ? `Weitere Filter (${more})` : 'Weitere Filter'}
                    <ChevronDown
                        className="size-4 text-link group-open:rotate-180"
                        aria-hidden
                    />
                </summary>
                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                    <Field label="Primarschule">
                        <NativeSelect
                            value={filters.school}
                            onChange={(e) =>
                                setFilter({ school: e.target.value })
                            }
                        >
                            <option value="">Alle</option>
                            {schools.map((s) => (
                                <option key={s} value={s}>
                                    {s}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Stand">
                        <NativeSelect
                            value={filters.state}
                            onChange={(e) =>
                                setFilter({ state: e.target.value })
                            }
                        >
                            {ASSIGNMENT_STATES.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <div className="flex flex-wrap gap-x-6 gap-y-2 sm:col-span-2">
                        {ASSIGNMENT_FLAGS.filter(
                            ({ key }) => show_wishes || key === 'proceedings',
                        ).map(({ key, label }) => (
                            <Checkbox
                                key={key}
                                label={label}
                                checked={filters[key]}
                                onChange={(e) =>
                                    setFilter({ [key]: e.target.checked })
                                }
                            />
                        ))}
                    </div>
                </div>
            </details>
        </search>
    );
}

const notesOf = (s: Learner): string[] =>
    [
        s.eligible ? null : 'keine massgebende Zuteilung',
        s.division_changed ? 'Abteilung geändert seit Einteilung' : null,
        s.division_mismatch ? 'Abteilung passt nicht zur Klasse' : null,
        s.changed_after_completion ? 'nach Abschluss geändert' : null,
    ].filter((n): n is string => n !== null);

function ListRow({
    learner: s,
    list: { index, placeOf },
    checked,
    onCheck,
    onOpen,
}: {
    learner: Learner;
    list: AssignmentList;
    checked: boolean;
    onCheck: (on: boolean) => void;
    onOpen: () => void;
}) {
    const name = fullName(s);
    const house =
        s.house_id !== null ? index.houses.get(s.house_id)?.name : undefined;
    const sekClass =
        s.class_id !== null ? index.classes.get(s.class_id)?.name : undefined;
    const missed = index.wishes.filter(
        (w) =>
            w.student_id === s.id &&
            countsWish(w) &&
            wishState(w, placeOf) === 'missed',
    ).length;
    const notes = [
        ...notesOf(s),
        ...(missed > 0
            ? [missed === 1 ? 'Wunsch nicht erfüllt' : 'Wünsche nicht erfüllt']
            : []),
    ];

    return (
        <TableRow className={cn('[&>*]:py-3', checked && 'bg-muted')}>
            <TableCell>
                <Checkbox
                    label={
                        <span className="sr-only">{`${name} auswählen`}</span>
                    }
                    checked={checked}
                    onChange={(e) => onCheck(e.target.checked)}
                />
            </TableCell>
            <TableHead scope="row">
                <button
                    type="button"
                    className={cn(
                        'text-left font-semibold wrap-anywhere hover:underline',
                        FOCUS_RING,
                    )}
                    onClick={onOpen}
                >
                    {name}
                </button>
                {s.proceeding.open !== null ? (
                    <span className="mt-1 block">
                        <StateBadge tone="orange" icon={<Gavel />}>
                            Verfahren offen
                        </StateBadge>
                    </span>
                ) : null}
                {notes.map((note) => (
                    <span
                        key={note}
                        className="block text-sm font-normal text-value-orange-foreground"
                    >
                        {note}
                    </span>
                ))}
            </TableHead>
            <TableCell>
                {s.primary_school}
                <span className="block text-sm text-muted-foreground">
                    {`Klasse ${s.primary_class}`}
                </span>
            </TableCell>
            <TableCell>{s.division ?? '–'}</TableCell>
            <TableCell>
                {house ? <HouseLabel name={house} /> : '–'}
                {sekClass ? (
                    <span className="block text-sm text-muted-foreground">
                        {`Klasse ${sekClass}`}
                    </span>
                ) : null}
            </TableCell>
        </TableRow>
    );
}

/** gemeinsames Ziel der Auswahl; verschieden = leer */
const commonKey = (rows: Learner[]): string => {
    const keys = new Set(rows.map(placeKey));

    return keys.size === 1 ? [...keys][0] : '';
};

/** Rechts: Schulhaus und Klasse der gewählten Person bzw. aller ausgewählten */
function EditPanel({
    rows,
    list,
    divisions,
    canRemove,
    onDone,
}: {
    rows: Learner[];
    list: AssignmentList;
    divisions: string[];
    canRemove: boolean;
    onDone: () => void;
}) {
    const { index, counts, placeOf, processing } = list;
    const { secondaryHouses } = usePage<SharedProps>().props;
    const single = rows.length === 1 ? rows[0] : null;
    const saved = commonKey(rows);
    const suggestion =
        rows.length > 0 &&
        rows.every(
            (s) =>
                s.suggested_house_id !== null &&
                s.suggested_house_id === rows[0].suggested_house_id,
        )
            ? rows[0].suggested_house_id
            : null;
    // Vorschlag aus Wunsch oder Regel vorbelegt, gespeichert wird er erst mit dem Knopf
    const [target, setTarget] = useState(
        saved === '' && suggestion !== null ? `h:${suggestion}` : saved,
    );
    const [removing, setRemoving] = useState(false);
    const place = placeFromKey(target, index);
    const changed = target !== '' && rows.some((s) => placeKey(s) !== target);
    const blocked = rows.some((s) => !s.eligible);
    const house =
        place.house_id !== null ? index.houses.get(place.house_id) : undefined;
    const placedRows = rows.filter((s) => s.house_id !== null);

    if (rows.length === 0) {
        return (
            <Card className="flex flex-col items-center gap-3 p-8 text-center text-muted-foreground">
                <MousePointerClick className="size-8" aria-hidden />
                <p>
                    Links eine Person öffnen oder mehrere ankreuzen, um
                    Schulhaus und Klasse zu wählen.
                </p>
            </Card>
        );
    }

    return (
        <Card
            role="group"
            aria-labelledby={PANEL_HEADING}
            className="flex min-w-0 flex-col gap-4 p-4 sm:p-5 lg:sticky lg:top-16"
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                {single ? (
                    <UserRound className="size-6 shrink-0" aria-hidden />
                ) : (
                    <Users className="size-6 shrink-0" aria-hidden />
                )}
                <h2
                    id={PANEL_HEADING}
                    tabIndex={-1}
                    className="mr-auto min-w-0 font-title text-xl font-bold wrap-anywhere outline-none"
                >
                    {single ? fullName(single) : learners(rows.length)}
                </h2>
                {single?.division ? (
                    <Badge variant="secondary">{`Abteilung ${single.division}`}</Badge>
                ) : (
                    divisions
                        .map((d) => ({
                            d,
                            n: rows.filter((s) => s.division === d).length,
                        }))
                        .filter(({ n }) => n > 0)
                        .map(({ d, n }) => (
                            <Badge
                                key={d}
                                variant="secondary"
                            >{`${n} × ${d}`}</Badge>
                        ))
                )}
            </div>
            <Field label="Schulhaus Sek">
                <div className="flex items-center gap-2">
                    <HouseDot
                        color={
                            secondaryHouses?.find(
                                (h) => h.id === place.house_id,
                            )?.color
                        }
                    />
                    <NativeSelect
                        className="flex-1"
                        aria-label="Schulhaus Sek"
                        placeholder="Bitte wählen"
                        disabled={blocked}
                        value={place.house_id ?? ''}
                        onChange={(e) => setTarget(`h:${e.target.value}`)}
                    >
                        {[...index.houses.values()]
                            .filter(
                                (h) => !h.archived || h.id === place.house_id,
                            )
                            .map((h) => (
                                <option key={h.id} value={h.id}>
                                    {h.elsewhere === null
                                        ? h.name
                                        : `${h.name} (${learners(h.elsewhere)})`}
                                </option>
                            ))}
                    </NativeSelect>
                </div>
            </Field>
            {suggestion !== null && saved === '' ? (
                <p className="-mt-2 flex items-start gap-2 text-sm">
                    <Lightbulb
                        className="mt-0.5 size-4 shrink-0 text-link"
                        aria-hidden
                    />
                    <span>
                        {rows.some((s) => s.rule_house_id !== suggestion)
                            ? 'Vorschlag nach berücksichtigtem Wunsch:'
                            : 'Vorschlag nach Schulhausregel:'}{' '}
                        <HouseLabel
                            name={index.houses.get(suggestion)?.name ?? ''}
                        />
                    </span>
                </p>
            ) : null}
            <Field
                label="Klasse Sek"
                hint={
                    house && house.elsewhere !== null
                        ? 'Die Klasse wählt die Schulleitung dieses Schulhauses.'
                        : undefined
                }
            >
                <NativeSelect
                    disabled={!house || house.elsewhere !== null || blocked}
                    value={place.class_id ?? ''}
                    onChange={(e) =>
                        setTarget(
                            e.target.value === ''
                                ? `h:${place.house_id}`
                                : `c:${e.target.value}`,
                        )
                    }
                >
                    <option value="">Klasse noch offen</option>
                    {house?.classes.map((c) => (
                        <option key={c.id} value={c.id}>
                            {`${c.name} · ${c.division ? `Abteilung ${c.division}` : 'gemischt'} · ${
                                c.seats === null
                                    ? learners(counts[`c:${c.id}`] ?? 0)
                                    : `${counts[`c:${c.id}`] ?? 0} von ${c.seats}`
                            }`}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            {blocked ? (
                <p className="text-sm">
                    {`${single ? 'Diese Person hat' : 'Mindestens eine Person hat'} keine massgebende Zuteilung. ${canRemove ? 'Möglich ist nur, die Einteilung zu entfernen.' : 'Ändern lässt sich die Einteilung erst danach.'}`}
                </p>
            ) : null}
            {single ? (
                <WishBoxes
                    learner={single}
                    place={place}
                    index={index}
                    placeOf={placeOf}
                />
            ) : null}
            <div role="status" className="empty:hidden">
                {target !== '' && !blocked ? (
                    <CheckList
                        checks={list
                            .checks(rows, target)
                            // eigene Wünsche stehen im Kasten darüber
                            .filter(
                                (c) =>
                                    !single ||
                                    !single.wishes?.some(
                                        (w) => c.key === `wish-${w.id}`,
                                    ),
                            )}
                    />
                ) : null}
            </div>
            <SaveButton
                className="w-full"
                changed={changed}
                loading={processing}
                disabled={blocked}
                onClick={() => list.save(rows, target, onDone)}
            >
                Einteilung speichern
            </SaveButton>
            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                {single ? (
                    <Link
                        href={`/verwaltung/kinder/${single.id}`}
                        className={cn(
                            'text-link underline underline-offset-4',
                            FOCUS_RING,
                        )}
                    >
                        Angaben ansehen
                    </Link>
                ) : (
                    <span />
                )}
                {canRemove && placedRows.length > 0 ? (
                    <Button
                        variant="ghost"
                        size="sm"
                        disabled={processing}
                        onClick={() => setRemoving(true)}
                    >
                        Einteilung entfernen
                    </Button>
                ) : null}
            </div>
            <AlertDialog
                open={removing}
                onOpenChange={setRemoving}
                title={
                    single
                        ? `Einteilung von ${fullName(single)} entfernen?`
                        : `Einteilung von ${ofLearners(placedRows.length)} entfernen?`
                }
                description="Schulhaus und Klasse werden entfernt. Wer schon in die Schullaufbahn übernommen ist, verliert dort die Klassenzuteilung."
                confirmLabel="Einteilung entfernen"
                tone="destructive"
                onConfirm={() => {
                    setRemoving(false);
                    list.save(placedRows, '', onDone);
                }}
            />
        </Card>
    );
}

const WISH_TONES: Partial<Record<string, CheckTone>> = {
    met: 'ok',
    missed: 'hint',
};

/** Wünsche dieser Person mit dem Stand bei der gewählten Einteilung */
function WishBoxes({
    learner,
    place,
    index,
    placeOf,
}: {
    learner: Learner;
    place: ReturnType<typeof placeFromKey>;
    index: AssignmentIndex;
    placeOf: PlaceOf;
}) {
    const own = index.wishes.filter((w) => w.student_id === learner.id);
    const after: PlaceOf = (id) => (id === learner.id ? place : placeOf(id));

    return own.length === 0 ? null : (
        <ul className="flex flex-col gap-2">
            {own.map((w) => {
                const state = wishState(w, after);
                const tone =
                    !countsWish(w) || !WISH_TONES[state]
                        ? null
                        : state === 'missed' && w.kind === 'not_with_student'
                          ? 'conflict'
                          : WISH_TONES[state];
                const look = tone ? CHECK_TONES[tone] : null;
                const Icon = look?.icon ?? Users;

                return (
                    <li
                        key={w.id}
                        className={cn(
                            'flex items-start gap-3 rounded-lg border px-3 py-2.5',
                            look?.box ?? 'border-border bg-muted',
                        )}
                    >
                        <Icon className="mt-0.5 size-5 shrink-0" aria-hidden />
                        <div className="min-w-0 wrap-anywhere">
                            <p className="font-semibold">
                                {wishTitle(w, index)}
                            </p>
                            <p className="text-sm text-foreground">
                                {[
                                    wishWhereabouts(
                                        w,
                                        learner.id,
                                        placeOf,
                                        index,
                                    ),
                                    !countsWish(w)
                                        ? `${w.outcome_label}.`
                                        : state === 'met'
                                          ? 'Erfüllt.'
                                          : state === 'missed'
                                            ? 'Nicht erfüllt.'
                                            : state === 'unknown'
                                              ? 'Nicht prüfbar.'
                                              : null,
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                            </p>
                            <div className="text-foreground">
                                <WishRelations
                                    relations={
                                        learner.wishes?.find(
                                            (x) => x.id === w.id,
                                        )?.relations ?? []
                                    }
                                />
                            </div>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
