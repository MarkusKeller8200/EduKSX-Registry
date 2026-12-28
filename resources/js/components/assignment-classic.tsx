import { Link, usePage } from '@inertiajs/react';
import {
    AlertDialog,
    Button,
    Checkbox,
    Field,
    Input,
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
import { Gavel, Scale } from '@eduksx/ui/lucide';
import { useRef, useState } from 'react';
import { CheckList } from '@/components/check-list';
import { HouseDot, HouseLabel } from '@/components/house-label';
import { TablePanel } from '@/components/page-layout';
import { StateBadge } from '@/components/state-badge';
import { WishChip } from '@/components/wish-effects';
import { WishFulfilment, WishRelations } from '@/components/wish-parts';
import {
    ASSIGNMENT_FLAGS,
    ASSIGNMENT_STATES,
} from '@/hooks/use-assignment-list';
import type { AssignmentList } from '@/hooks/use-assignment-list';
import { learners, ofLearners } from '@/lib/learners';
import { placeKey } from '@/lib/placement-check';
import { counts as countsWish, wishState } from '@/lib/wish-check';
import type { AssignmentBoard, HouseOption } from '@/types/class-assignment';
import type { SharedProps } from '@/types/shared';

/** «23 von 22 belegt» bzw. «23 Lernende» ohne festgelegte Plätze */
const occupancy = (count: number, seats: number | null) =>
    seats === null ? learners(count) : `${count} von ${seats} belegt`;

function TargetOptions({
    houses,
    counts,
}: {
    houses: HouseOption[];
    /** Lernende je Ziel (`placeCounts`) */
    counts: Record<string, number>;
}) {
    return (
        <>
            {houses.map((h) => (
                <optgroup key={h.id} label={h.name}>
                    {h.archived ? null : (
                        <option value={`h:${h.id}`}>
                            {h.elsewhere === null
                                ? `${h.name} – Klasse noch offen`
                                : `${h.name} (${learners(h.elsewhere)})`}
                        </option>
                    )}
                    {h.classes.map((c) => (
                        <option key={c.id} value={`c:${c.id}`}>
                            {/* Klasse zuerst: Das Auswahlfeld ist schmal */}
                            {`${c.name} – ${h.name}${c.division ? `, Abteilung ${c.division}` : ''} (${occupancy(counts[`c:${c.id}`] ?? 0, c.seats)})`}
                        </option>
                    ))}
                </optgroup>
            ))}
        </>
    );
}

const selectId = (id: string) => `einteilung-${id}`;

/**
 * «Lernende einteilen» im Stil «Klassisch» (#31, #705, #754): Tabelle mit Auswahl je Zeile und Sammelleiste, dieselben
 * Filter und Prüfungen wie die Liste im Stil «Campus».
 */
export function AssignmentClassic({
    board: { students, houses, divisions, show_wishes, can_remove },
    list,
}: {
    board: AssignmentBoard;
    list: AssignmentList;
}) {
    const {
        index,
        placeOf,
        counts,
        schools,
        filters,
        shown,
        selected,
        selectedRows,
        processing,
        setFilter,
        setSelected,
        save,
    } = list;
    const [bulkTarget, setBulkTarget] = useState('');
    const [bulkError, setBulkError] = useState<string | null>(null);
    const [rowTargets, setRowTargets] = useState<Record<string, string>>({});
    const [removing, setRemoving] = useState(false);
    const [savingRow, setSavingRow] = useState<string | null>(null);
    const statusRef = useRef<HTMLParagraphElement>(null);
    const { secondaryHouses } = usePage<SharedProps>().props;

    const houseName = (id: string) => index.houses.get(id)?.name ?? '';
    /** Farbe zum gewählten Ziel «h:Schulhaus» bzw. «c:Klasse» (#709) */
    const houseColor = (target: string) => {
        const [kind, id] = target.split(':');
        const house = kind === 'c' ? index.classes.get(id)?.house.id : id;

        return secondaryHouses?.find((h) => h.id === house)?.color;
    };
    // Vorschläge der angezeigten Lernenden je Sek-Schulhaus (#223)
    const suggestions = Object.entries(
        shown.reduce<Record<string, string[]>>((acc, s) => {
            if (s.suggested_house_id) {
                (acc[s.suggested_house_id] ??= []).push(s.id);
            }

            return acc;
        }, {}),
    );
    const allShownSelected =
        shown.length > 0 && selectedRows.length === shown.length;
    const focusStatus = () => statusRef.current?.focus();

    const afterBulk = () => {
        setSelected(new Set());
        setRowTargets({});
        setBulkTarget('');
        // Fokus auf die Statuszeile: Ergebnis wird angesagt, Fokus geht nicht verloren
        window.setTimeout(focusStatus, 0);
    };

    const afterRow = (id: string) => {
        setSavingRow(null);
        setRowTargets((prev) => {
            const next = { ...prev };
            delete next[id];

            return next;
        });
        // Fokus zurück auf das Auswahlfeld der Zeile; ist sie ausgefiltert, auf die Statuszeile
        window.setTimeout(() => {
            const select = document.getElementById(selectId(id));
            if (select) {
                select.focus();
            } else {
                focusStatus();
            }
        }, 0);
    };

    const toggle = (id: string, on: boolean) => {
        const next = new Set(selected);
        if (on) {
            next.add(id);
        } else {
            next.delete(id);
        }
        setSelected(next);
    };

    const classOptions = houses
        .filter(
            (h) =>
                !filters.house ||
                filters.house === 'none' ||
                h.id === filters.house,
        )
        .flatMap((h) => h.classes.map((c) => ({ ...c, house: h.name })));
    const columns = 7 + (show_wishes ? 1 : 0);

    return (
        <>
            <fieldset className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4">
                <legend className="px-1 font-semibold">Filter</legend>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="Name">
                        <Input
                            type="search"
                            placeholder="Name suchen"
                            value={list.search}
                            onChange={(e) => list.setSearch(e.target.value)}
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
                                <option key={d} value={d}>
                                    {`Abteilung ${d}`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Schulhaus Sek">
                        <NativeSelect
                            value={filters.house}
                            onChange={(e) =>
                                setFilter({
                                    house: e.target.value,
                                    class: '',
                                })
                            }
                        >
                            <option value="">Alle</option>
                            <option value="none">Ohne Schulhaus</option>
                            {houses
                                .filter((h) => h.elsewhere === null)
                                .map((h) => (
                                    <option key={h.id} value={h.id}>
                                        {h.name}
                                    </option>
                                ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Klasse Sek">
                        <NativeSelect
                            value={filters.class}
                            onChange={(e) =>
                                setFilter({ class: e.target.value })
                            }
                        >
                            <option value="">Alle</option>
                            <option value="open">Klasse noch offen</option>
                            {classOptions.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {`${c.house} – ${c.name}`}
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
                </div>
                <div className="flex flex-wrap gap-x-6 gap-y-2">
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
            </fieldset>
            {show_wishes ? (
                <WishFulfilment
                    wishes={index.wishes}
                    placeOf={placeOf}
                    className="rounded-lg border border-border bg-card p-4"
                />
            ) : null}
            <p
                ref={statusRef}
                tabIndex={-1}
                className="text-sm"
                role="status"
                aria-live="polite"
            >
                {`${learners(shown.length)} angezeigt, ${selectedRows.length} ausgewählt.`}
            </p>

            {selectedRows.length > 0 ? (
                <section
                    aria-label="Sammelauswahl"
                    className="z-(--layer-raised) flex flex-wrap items-end gap-3 rounded-md border bg-background p-3 shadow-sm sm:sticky sm:top-[3.25rem]"
                >
                    <p className="font-semibold">{`${learners(selectedRows.length)} ausgewählt`}</p>
                    <Field label="Zuteilen zu …" error={bulkError ?? undefined}>
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={bulkTarget}
                            onChange={(e) => {
                                setBulkTarget(e.target.value);
                                setBulkError(null);
                            }}
                        >
                            <TargetOptions houses={houses} counts={counts} />
                        </NativeSelect>
                    </Field>
                    <Button
                        loading={processing && savingRow === null}
                        disabled={processing}
                        onClick={() => {
                            if (bulkTarget === '') {
                                setBulkError(
                                    'Bitte Schulhaus oder Klasse wählen.',
                                );

                                return;
                            }
                            setSavingRow(null);
                            save(selectedRows, bulkTarget, afterBulk);
                        }}
                    >
                        Zuteilen
                    </Button>
                    {can_remove ? (
                        <Button
                            variant="outline"
                            disabled={processing}
                            onClick={() => setRemoving(true)}
                        >
                            Einteilung entfernen
                        </Button>
                    ) : null}
                    <Button
                        variant="ghost"
                        onClick={() => {
                            setSelected(new Set());
                            focusStatus();
                        }}
                    >
                        Auswahl aufheben
                    </Button>
                    <div role="status" className="w-full empty:hidden">
                        {bulkTarget === '' ? null : (
                            <CheckList
                                checks={list.checks(selectedRows, bulkTarget)}
                            />
                        )}
                    </div>
                </section>
            ) : null}

            {suggestions.length > 0 ? (
                <section
                    aria-labelledby="vorschlaege-heading"
                    className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4"
                >
                    <h2 id="vorschlaege-heading" className="font-semibold">
                        Vorgeschlagenes Sek-Schulhaus
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Nur ein Vorschlag: «Auswählen» markiert die Lernenden
                        und setzt das Schulhaus in der Sammelzuteilung.
                        Gespeichert wird erst mit «Zuteilen».
                    </p>
                    <ul className="flex flex-col gap-2">
                        {suggestions.map(([houseId, ids]) => (
                            <li
                                key={houseId}
                                className="flex flex-wrap items-center gap-3"
                            >
                                <span>
                                    <HouseLabel name={houseName(houseId)} />
                                    {`: ${learners(ids.length)}`}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label={`${learners(ids.length)} für ${houseName(houseId)} auswählen`}
                                    onClick={() => {
                                        setSelected(new Set(ids));
                                        setBulkTarget(`h:${houseId}`);
                                        setBulkError(null);
                                    }}
                                >
                                    Auswählen
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}

            <TablePanel>
                <Table scrollLabel="Lernende der Einschulung">
                    <TableCaption>
                        Eintretende Lernende mit massgebender Zuteilung und ihre
                        Einteilung
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">
                                <Checkbox
                                    label={
                                        <span className="sr-only">
                                            Alle angezeigten Lernenden auswählen
                                        </span>
                                    }
                                    checked={allShownSelected}
                                    disabled={shown.length === 0}
                                    indeterminate={
                                        selectedRows.length > 0 &&
                                        !allShownSelected
                                    }
                                    onChange={(e) =>
                                        setSelected(
                                            e.target.checked
                                                ? new Set(
                                                      shown.map((s) => s.id),
                                                  )
                                                : new Set(),
                                        )
                                    }
                                />
                            </TableHead>
                            <TableHead scope="col">Name</TableHead>
                            <TableHead scope="col">Vorname</TableHead>
                            <TableHead scope="col">Primarschule</TableHead>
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
                                {students.length === 0
                                    ? 'Noch keine Lernenden mit massgebender Zuteilung.'
                                    : 'Keine Lernenden für diese Auswahl.'}
                            </TableEmpty>
                        ) : (
                            shown.map((s) => {
                                const name = `${s.given_name} ${s.family_name}`;
                                const current = placeKey(s);
                                const target = rowTargets[s.id] ?? current;
                                const rowWishes = index.wishes.filter(
                                    (w) => w.student_id === s.id,
                                );
                                const { open, decision } = s.proceeding;
                                // Schulhauswunsch und Regel zeigen auf verschiedene Schulhäuser
                                const againstWish = rowWishes.some(
                                    (w) =>
                                        w.kind === 'school_house' &&
                                        countsWish(w) &&
                                        w.secondary_school_house_id !== null &&
                                        w.secondary_school_house_id !==
                                            s.suggested_house_id,
                                );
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
                                                    toggle(
                                                        s.id,
                                                        e.target.checked,
                                                    )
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
                                        <TableCell>
                                            {s.primary_school}
                                            <span className="block text-sm text-muted-foreground">
                                                {`Klasse ${s.primary_class}`}
                                            </span>
                                        </TableCell>
                                        <TableCell className="max-w-48">
                                            <span className="whitespace-nowrap">
                                                {s.division
                                                    ? `Abteilung ${s.division}`
                                                    : '–'}
                                            </span>
                                            {open !== null ||
                                            decision !== null ? (
                                                <span className="mt-1 flex flex-col items-start gap-1">
                                                    {open !== null ? (
                                                        <>
                                                            <StateBadge
                                                                tone="orange"
                                                                icon={<Gavel />}
                                                            >
                                                                Verfahren offen
                                                            </StateBadge>
                                                            <span>{open}</span>
                                                        </>
                                                    ) : null}
                                                    {decision !== null ? (
                                                        <>
                                                            <StateBadge
                                                                tone="blue"
                                                                icon={<Scale />}
                                                            >
                                                                Massgebender
                                                                Entscheid
                                                            </StateBadge>
                                                            <span>
                                                                {decision}
                                                            </span>
                                                        </>
                                                    ) : null}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        {show_wishes ? (
                                            <TableCell>
                                                {rowWishes.length > 0 ? (
                                                    <ul className="flex min-w-52 flex-col gap-1.5">
                                                        {rowWishes.map((w) => (
                                                            <li key={w.id}>
                                                                {/* gespeicherter Stand wie in den anderen Zeilen; die Folgen der Wahl stehen beim Feld */}
                                                                <WishChip
                                                                    wish={w}
                                                                    state={wishState(
                                                                        w,
                                                                        placeOf,
                                                                    )}
                                                                />
                                                                <WishRelations
                                                                    relations={
                                                                        s.wishes?.find(
                                                                            (
                                                                                own,
                                                                            ) =>
                                                                                own.id ===
                                                                                w.id,
                                                                        )
                                                                            ?.relations ??
                                                                        []
                                                                    }
                                                                />
                                                            </li>
                                                        ))}
                                                    </ul>
                                                ) : (
                                                    '–'
                                                )}
                                            </TableCell>
                                        ) : null}
                                        <TableCell>
                                            <div className="flex items-center gap-2">
                                                <HouseDot
                                                    color={houseColor(target)}
                                                />
                                                <NativeSelect
                                                    className="min-w-56"
                                                    id={selectId(s.id)}
                                                    aria-label={`Einteilung für ${name}`}
                                                    value={target}
                                                    disabled={
                                                        !s.eligible &&
                                                        (current === '' ||
                                                            !can_remove)
                                                    }
                                                    onChange={(e) =>
                                                        setRowTargets(
                                                            (prev) => ({
                                                                ...prev,
                                                                [s.id]: e.target
                                                                    .value,
                                                            }),
                                                        )
                                                    }
                                                >
                                                    <option
                                                        value=""
                                                        disabled={
                                                            !can_remove &&
                                                            current !== ''
                                                        }
                                                    >
                                                        nicht eingeteilt
                                                    </option>
                                                    {s.eligible ? (
                                                        <TargetOptions
                                                            houses={houses}
                                                            counts={counts}
                                                        />
                                                    ) : null}
                                                </NativeSelect>
                                                <Button
                                                    variant="outline"
                                                    loading={
                                                        processing &&
                                                        savingRow === s.id
                                                    }
                                                    disabled={
                                                        target === current ||
                                                        (processing &&
                                                            savingRow !== s.id)
                                                    }
                                                    aria-label={`Einteilung für ${name} speichern`}
                                                    onClick={() => {
                                                        setSavingRow(s.id);
                                                        save([s], target, () =>
                                                            afterRow(s.id),
                                                        );
                                                    }}
                                                >
                                                    Speichern
                                                </Button>
                                            </div>
                                            <div
                                                role="status"
                                                className="mt-2 max-w-md empty:hidden"
                                            >
                                                {target === current ? null : (
                                                    <CheckList
                                                        checks={list.checks(
                                                            [s],
                                                            target,
                                                        )}
                                                    />
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {notes.length > 0
                                                ? notes.join('; ')
                                                : s.suggested_house_id &&
                                                    current === ''
                                                  ? null
                                                  : '–'}
                                            {s.suggested_house_id &&
                                            current === '' ? (
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <span>
                                                        Vorschlag:{' '}
                                                        <HouseLabel
                                                            name={houseName(
                                                                s.suggested_house_id,
                                                            )}
                                                        />
                                                        {againstWish
                                                            ? ', weicht vom Schulhauswunsch ab'
                                                            : ''}
                                                    </span>
                                                    {target === '' ? (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            aria-label={`Vorschlag ${houseName(s.suggested_house_id)} für ${name} eintragen`}
                                                            onClick={() =>
                                                                setRowTargets(
                                                                    (prev) => ({
                                                                        ...prev,
                                                                        [s.id]: `h:${s.suggested_house_id}`,
                                                                    }),
                                                                )
                                                            }
                                                        >
                                                            Eintragen
                                                        </Button>
                                                    ) : null}
                                                </span>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </TablePanel>

            <AlertDialog
                open={removing}
                onOpenChange={(open) => (open ? null : setRemoving(false))}
                title={`Einteilung von ${ofLearners(selectedRows.length)} entfernen?`}
                description="Schulhaus und Klasse der ausgewählten Lernenden werden entfernt; sie erscheinen danach als «noch nicht eingeteilt». Bei Lernenden, die schon in die Schullaufbahn übernommen sind, entfällt dort die Klassenzuteilung."
                confirmLabel="Einteilung entfernen"
                tone="destructive"
                onConfirm={() => {
                    setRemoving(false);
                    save(selectedRows, '', afterBulk);
                }}
            />
        </>
    );
}
