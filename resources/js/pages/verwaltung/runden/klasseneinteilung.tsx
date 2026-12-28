import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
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
import { Gavel, Scale, TriangleAlert } from '@eduksx/ui/lucide';
import { useMemo, useRef, useState } from 'react';
import { PageBand, TablePanel } from '@/components/page-layout';
import { HouseDot, HouseLabel } from '@/components/house-label';
import { StateBadge } from '@/components/state-badge';
import { AssignmentEffects, WishChip } from '@/components/wish-effects';
import type { AssignmentWish } from '@/components/wish-effects';
import { WishFulfilment, WishRelations } from '@/components/wish-parts';
import AdminLayout from '@/layouts/admin-layout';
import { kinder, kindern } from '@/lib/kinder';
import { counts as countsWish, wishEffects, wishState } from '@/lib/wish-check';
import type { Place } from '@/lib/wish-check';
import type { WishRelation } from '@/types/wishes';
import { formatDate } from '@/types/shared';
import type { SharedProps } from '@/types/shared';

/**
 * Zuteilungswunsch als Hinweis (#204, ohne Automatik): Art, Auswahl (Schulhaus, Kind, Lehrperson) und Ergebnis;
 * bisheriger Freitext nie (detail null), «nicht mit Kind» nur mit «Zuteilung lesen».
 */
type WishMark = Omit<AssignmentWish, 'student' | 'student_id'> & {
    relations: WishRelation[];
};

type Row = {
    id: string;
    family_name: string;
    given_name: string;
    primary_school: string;
    primary_class: string;
    division: string | null;
    house_id: string | null;
    class_id: string | null;
    /** Vorschlag aus der Regel Primarschulhaus → Sek-Schulhaus (#223), nur ohne Einteilung; nie gespeichert */
    suggested_house_id: string | null;
    lock_version: number | null;
    division_changed: boolean;
    division_mismatch: boolean;
    changed_after_completion: boolean;
    eligible: boolean;
    /** Schulpflege und Rekurs, getrennt von den Wünschen (#705); null = nichts offen bzw. Einigung */
    proceeding: { open: string | null; decision: string | null };
    wishes: WishMark[] | null;
};

type HouseOption = {
    id: string;
    name: string;
    archived: boolean;
    classes: {
        id: string;
        name: string;
        division: string | null;
        /** Plätze: eigene Kapazität, sonst geplante Klassengrösse; null = nicht festgelegt */
        seats: number | null;
    }[];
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
    /** offene Verfahren von Kindern, die hier noch nicht erscheinen */
    waiting_proceedings: number;
    /** Eintritt an eine andere Schule (#324): nur Namen, nie das Resultat */
    not_placed?: {
        id: string;
        family_name: string;
        given_name: string;
        primary_class: string;
    }[];
    houses: HouseOption[];
    divisions: string[];
    show_wishes: boolean;
    filters: Filters;
};

/** Ziel einer Zuteilung: «h:<Schulhaus>» (Klasse noch offen), «c:<Klasse>» oder leer (nicht eingeteilt). */
function targetOf(row: Row): string {
    if (row.class_id) {
        return `c:${row.class_id}`;
    }

    return row.house_id ? `h:${row.house_id}` : '';
}

/** «23 von 22» bzw. «23 Kinder» ohne festgelegte Plätze */
const occupancy = (count: number, seats: number | null) =>
    seats === null
        ? count === 1
            ? '1 Kind'
            : `${count} Kinder`
        : `${count} von ${seats} belegt`;

function TargetOptions({
    houses,
    counts,
}: {
    houses: HouseOption[];
    /** Kinder je Klasse */
    counts: Record<string, number>;
}) {
    return (
        <>
            {houses.map((h) => (
                <optgroup key={h.id} label={h.name}>
                    {h.archived ? null : (
                        <option value={`h:${h.id}`}>
                            {`${h.name} – Klasse noch offen`}
                        </option>
                    )}
                    {h.classes.map((c) => (
                        <option key={c.id} value={`c:${c.id}`}>
                            {/* Klasse zuerst: Das Auswahlfeld ist schmal */}
                            {`${c.name} – ${h.name}${c.division ? `, Abteilung ${c.division}` : ''} (${occupancy(counts[c.id] ?? 0, c.seats)})`}
                        </option>
                    ))}
                </optgroup>
            ))}
        </>
    );
}

/** Hinweise zum gewählten Ziel; gespeichert werden darf trotzdem */
function TargetWarnings({ warnings }: { warnings: string[] }) {
    return (
        <div role="status" className="w-full empty:hidden">
            {warnings.map((text) => (
                <p
                    key={text}
                    className="flex items-start gap-2 text-sm font-semibold"
                >
                    <TriangleAlert
                        className="mt-0.5 size-4 shrink-0 text-value-amber-foreground"
                        aria-hidden
                    />
                    {text}
                </p>
            ))}
        </div>
    );
}

const STATES = [
    { value: '', label: 'Alle' },
    { value: 'unassigned', label: 'Noch nicht eingeteilt' },
    { value: 'house_only', label: 'Nur Schulhaus, Klasse noch offen' },
    { value: 'with_class', label: 'Mit Klasse' },
    { value: 'changed', label: 'Abteilung geändert seit Einteilung' },
];

/** Filter der Seite; stehen auch in der Adresse (Neuladen, Zurück, nach dem Speichern). */
type Filters = {
    division: string;
    house: string;
    class: string;
    state: string;
    school: string;
    open_wishes: boolean;
    missed_wishes: boolean;
    proceedings: boolean;
};

/** Filter zum Ankreuzen; stehen als «1» in der Adresse */
const FLAGS = [
    { key: 'open_wishes', label: 'Nur mit offenen Wünschen' },
    { key: 'missed_wishes', label: 'Nur mit nicht erfüllten Wünschen' },
    { key: 'proceedings', label: 'Nur mit offenem Verfahren' },
] as const;

/** `missed`: Kinder mit einem Wunsch, den die gespeicherte Einteilung nicht erfüllt */
function matches(s: Row, f: Filters, missed: ReadonlySet<string>): boolean {
    if (f.division && s.division !== f.division) {
        return false;
    }
    if (
        f.house === 'none'
            ? s.house_id !== null
            : f.house && s.house_id !== f.house
    ) {
        return false;
    }
    if (
        f.class === 'open'
            ? s.class_id !== null || s.house_id === null
            : f.class && s.class_id !== f.class
    ) {
        return false;
    }
    if (f.state === 'unassigned' && s.house_id !== null) {
        return false;
    }
    if (
        f.state === 'house_only' &&
        (s.house_id === null || s.class_id !== null)
    ) {
        return false;
    }
    if (f.state === 'with_class' && s.class_id === null) {
        return false;
    }
    if (f.state === 'changed' && !s.division_changed) {
        return false;
    }
    if (f.school && s.primary_school !== f.school) {
        return false;
    }

    if (f.missed_wishes && !missed.has(s.id)) {
        return false;
    }
    if (f.proceedings && s.proceeding.open === null) {
        return false;
    }

    return !(
        f.open_wishes && !(s.wishes ?? []).some((w) => w.outcome === 'open')
    );
}

/** Adresse mit Filtern (leere Werte weggelassen). */
function filterUrl(path: string, f: Filters): string {
    const params = new URLSearchParams();
    (['division', 'house', 'class', 'state', 'school'] as const).forEach(
        (key) => {
            if (f[key]) {
                params.set(key, f[key]);
            }
        },
    );
    for (const { key } of FLAGS) {
        if (f[key]) {
            params.set(key, '1');
        }
    }
    const query = params.toString();

    return query ? `${path}?${query}` : path;
}

const selectId = (id: string) => `einteilung-${id}`;

/**
 * Klasseneinteilung einer Einschulung (#31, K2, K3, K7): nur mit «Einteilen» und «Zuteilung lesen» (Auflage 522).
 * Einzeln je Zeile wählen und speichern oder mehrere Kinder markieren und über die Sammelleiste zuteilen; kein
 * automatisches Speichern. Merkmale immer als Text. Wünsche als Hinweis ohne bisherigen Freitext (Auflage 523); vor dem
 * Speichern zeigt die Seite, welche Wünsche die Wahl erfüllt oder verletzt und ob ein Verfahren offen ist (#705). Kinder ohne massgebende Zuteilung erscheinen nur als Zahl. Filter stehen in der Adresse und bleiben
 * nach dem Speichern erhalten; die Auswahl umfasst nur angezeigte Kinder.
 */
export default function ClassAssignment({
    round,
    students,
    counts,
    waiting_proceedings,
    not_placed = [],
    houses,
    divisions,
    show_wishes,
    filters: initialFilters,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const path = `/verwaltung/einschulungen/${round.id}/klasseneinteilung`;
    const classHouse = useMemo(() => {
        const map: Record<string, string> = {};
        houses.forEach((h) => h.classes.forEach((c) => (map[c.id] = h.id)));

        return map;
    }, [houses]);
    const classCounts = useMemo(() => {
        const map: Record<string, number> = {};
        students.forEach((s) => {
            if (s.class_id) {
                map[s.class_id] = (map[s.class_id] ?? 0) + 1;
            }
        });

        return map;
    }, [students]);
    const schools = useMemo(
        () =>
            Array.from(new Set(students.map((s) => s.primary_school))).sort(
                (a, b) => a.localeCompare(b, 'de-CH'),
            ),
        [students],
    );

    const places = useMemo(
        () => new Map<string, Place>(students.map((s) => [s.id, s])),
        [students],
    );
    const wishes = useMemo(
        () =>
            students.flatMap((s) =>
                (s.wishes ?? []).map((w): AssignmentWish => ({
                    ...w,
                    student_id: s.id,
                    student: `${s.given_name} ${s.family_name}`,
                })),
            ),
        [students],
    );
    const missed = useMemo(
        () =>
            new Set(
                wishes
                    .filter(
                        (w) =>
                            countsWish(w) &&
                            wishState(w, (id) => places.get(id)) === 'missed',
                    )
                    .map((w) => w.student_id),
            ),
        [wishes, places],
    );
    const placeOfTarget = (target: string): Place => {
        const [kind, id] = target.split(':');

        return {
            house_id: (kind === 'c' ? classHouse[id] : id) ?? null,
            class_id: kind === 'c' ? id : null,
        };
    };
    /** Folgen, wenn diese Kinder an das Ziel kommen */
    const effectsOf = (ids: string[], target: string) =>
        wishEffects(
            wishes,
            (id) => places.get(id),
            new Map(ids.map((id) => [id, placeOfTarget(target)])),
        );

    /** Hinweise vor dem Speichern: Klasse zu voll, Abteilung passt nicht */
    const warningsOf = (rows: Row[], target: string): string[] => {
        const [kind, id] = target.split(':');
        const chosen =
            kind === 'c'
                ? houses.flatMap((h) => h.classes).find((c) => c.id === id)
                : undefined;
        const added = rows.filter((s) => s.class_id !== id);
        if (!chosen || added.length === 0) {
            return [];
        }
        const total = (classCounts[chosen.id] ?? 0) + added.length;
        const other = added.filter(
            (s) =>
                chosen.division !== null &&
                s.division !== null &&
                s.division !== chosen.division,
        ).length;

        return [
            ...(chosen.seats !== null && total > chosen.seats
                ? [
                      `Klasse ${chosen.name} wird zu voll: ${total} Kinder auf ${chosen.seats} Plätze.`,
                  ]
                : []),
            ...(other > 0
                ? [
                      `Klasse ${chosen.name} ist eine Klasse der Abteilung ${chosen.division}: ${kinder(other)} ${other === 1 ? 'gehört' : 'gehören'} zu einer anderen Abteilung.`,
                  ]
                : []),
        ];
    };

    const [filters, setFilters] = useState<Filters>(initialFilters);
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [bulkTarget, setBulkTarget] = useState('');
    const [bulkError, setBulkError] = useState<string | null>(null);
    const [rowTargets, setRowTargets] = useState<Record<string, string>>({});
    const [completing, setCompleting] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [savingRow, setSavingRow] = useState<string | null>(null);
    const statusRef = useRef<HTMLParagraphElement>(null);

    const shown = students.filter((s) => matches(s, filters, missed));
    const houseName = (id: string) =>
        houses.find((h) => h.id === id)?.name ?? '';
    const { secondaryHouses } = usePage<SharedProps>().props;
    /** Farbe zum gewählten Ziel «h:Schulhaus» bzw. «c:Klasse» (#709) */
    const houseColor = (target: string) => {
        const [kind, id] = target.split(':');
        const house = kind === 'c' ? classHouse[id] : id;

        return secondaryHouses?.find((h) => h.id === house)?.color;
    };
    // Vorschläge der angezeigten Kinder je Sek-Schulhaus (#223)
    const suggestions = Object.entries(
        shown.reduce<Record<string, string[]>>((acc, s) => {
            if (s.suggested_house_id && targetOf(s) === '') {
                (acc[s.suggested_house_id] ??= []).push(s.id);
            }

            return acc;
        }, {}),
    );
    // nur angezeigte Kinder bleiben ausgewählt (beim Filterwechsel und nach dem Speichern)
    const selectedRows = shown.filter((s) => selected.has(s.id));
    const allShownSelected =
        shown.length > 0 && selectedRows.length === shown.length;

    const setFilter = (patch: Partial<Filters>) => {
        const next = { ...filters, ...patch };
        setFilters(next);
        setSelected(
            (prev) =>
                new Set(
                    students
                        .filter(
                            (s) => prev.has(s.id) && matches(s, next, missed),
                        )
                        .map((s) => s.id),
                ),
        );
        router.replace({
            url: filterUrl(path, next),
            preserveState: true,
            preserveScroll: true,
        });
    };

    const versions = (rows: Row[]) =>
        Object.fromEntries(rows.map((r) => [r.id, r.lock_version]));

    const focusStatus = () => statusRef.current?.focus();

    const submit = (rows: Row[], target: string, onDone: () => void) => {
        const done = {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                setProcessing(false);
                setSavingRow(null);
            },
            onSuccess: onDone,
        };
        if (target === '') {
            router.post(
                `${path}/entfernen`,
                { versions: versions(rows) },
                done,
            );

            return;
        }
        const [kind, id] = target.split(':');
        router.post(
            path,
            {
                versions: versions(rows),
                house_id: kind === 'c' ? classHouse[id] : id,
                class_id: kind === 'c' ? id : null,
            },
            done,
        );
    };

    const afterBulk = () => {
        setSelected(new Set());
        setRowTargets({});
        setBulkTarget('');
        // Fokus auf die Statuszeile: Ergebnis wird angesagt, Fokus geht nicht verloren
        window.setTimeout(focusStatus, 0);
    };

    const afterRow = (id: string) => {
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
        .filter(
            (h) =>
                !filters.house ||
                filters.house === 'none' ||
                h.id === filters.house,
        )
        .flatMap((h) => h.classes.map((c) => ({ ...c, house: h.name })));
    const columns = 7 + (show_wishes ? 1 : 0);
    const pageError =
        errors.versions ??
        errors.student_ids ??
        errors.house_id ??
        errors.class_id;

    return (
        <AdminLayout>
            <Head title={`Klasseneinteilung – ${round.name}`} />
            <PageBand
                title="Schulhaus- und Klasseneinteilung"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            {`${counts.with_class} mit Klasse`}
                        </Badge>
                        <Badge variant="outline">
                            {`${counts.house_only} nur Schulhaus`}
                        </Badge>
                        <Badge variant="outline">
                            {`${counts.unassigned} nicht eingeteilt`}
                        </Badge>
                    </>
                }
                actions={
                    <>
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/sek-klassen`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Schulhäuser und Sek-Klassen
                        </Link>
                        <Link
                            href={`${path}/uebersicht`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Übersicht je Klasse
                        </Link>
                    </>
                }
            >
                <p>
                    {`${counts.with_class} von ${kindern(counts.eligible)} mit Klasse eingeteilt, ${counts.house_only} nur mit Schulhaus (Klasse noch offen), ${counts.unassigned} noch nicht eingeteilt.`}
                    {counts.placement_open > 0
                        ? ` Zuteilung noch offen: ${kinder(counts.placement_open)} (erscheinen hier, sobald die Zuteilung massgebend ist).`
                        : ''}
                    {waiting_proceedings > 0
                        ? ` Davon ${waiting_proceedings} mit offenem Verfahren bei der Schulpflege oder im Rekurs.`
                        : ''}
                </p>
                {not_placed.length > 0 ? (
                    <details className="mt-2 text-sm">
                        <summary className="cursor-pointer">
                            {`Nicht einzuteilen (Eintritt an eine andere Schule): ${kinder(not_placed.length)}`}
                        </summary>
                        <ul className="mt-1 list-disc pl-5">
                            {not_placed.map((s) => (
                                <li key={s.id}>
                                    <Link
                                        href={`/verwaltung/kinder/${s.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        {`${s.family_name} ${s.given_name}`}
                                    </Link>
                                    {` (${s.primary_class})`}
                                </li>
                            ))}
                        </ul>
                    </details>
                ) : null}
            </PageBand>

            {houses.length === 0 ? (
                <Alert
                    variant="warning"
                    title="Noch kein Schulhaus der Sek erfasst"
                >
                    Zuerst die Schulhäuser und Klassen erfassen:{' '}
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/sek-klassen`}
                        className="underline underline-offset-4"
                    >
                        Schulhäuser und Sek-Klassen
                    </Link>
                    .
                </Alert>
            ) : null}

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

            <fieldset className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4">
                <legend className="px-1 font-semibold">Filter</legend>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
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
                            {houses.map((h) => (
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
                            {STATES.map((s) => (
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
                    {FLAGS.filter(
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
                    wishes={wishes}
                    placeOf={(id) => places.get(id)}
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
                {`${kinder(shown.length)} angezeigt, ${selectedRows.length} ausgewählt.`}
            </p>

            {selectedRows.length > 0 ? (
                <section
                    aria-label="Sammelauswahl"
                    className="z-(--layer-raised) flex flex-wrap items-end gap-3 rounded-md border bg-background p-3 shadow-sm sm:sticky sm:top-[3.25rem]"
                >
                    <p className="font-semibold">{`${kinder(selectedRows.length)} ausgewählt`}</p>
                    <Field label="Zuteilen zu …" error={bulkError ?? undefined}>
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={bulkTarget}
                            onChange={(e) => {
                                setBulkTarget(e.target.value);
                                setBulkError(null);
                            }}
                        >
                            <TargetOptions
                                houses={houses}
                                counts={classCounts}
                            />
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
                            submit(selectedRows, bulkTarget, afterBulk);
                        }}
                    >
                        Zuteilen
                    </Button>
                    <Button
                        variant="outline"
                        disabled={processing}
                        onClick={() => setRemoving(true)}
                    >
                        Einteilung entfernen
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={() => {
                            setSelected(new Set());
                            focusStatus();
                        }}
                    >
                        Auswahl aufheben
                    </Button>
                    <TargetWarnings
                        warnings={warningsOf(selectedRows, bulkTarget)}
                    />
                    <AssignmentEffects
                        className="w-full"
                        effects={
                            bulkTarget === ''
                                ? []
                                : effectsOf(
                                      selectedRows.map((s) => s.id),
                                      bulkTarget,
                                  )
                        }
                        proceedings={
                            bulkTarget === ''
                                ? []
                                : selectedRows.flatMap((s) =>
                                      s.proceeding.open !== null
                                          ? [
                                                {
                                                    id: s.id,
                                                    text: `${s.given_name} ${s.family_name}, ${s.proceeding.open}`,
                                                },
                                            ]
                                          : [],
                                  )
                        }
                    />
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
                        Nur ein Vorschlag: «Auswählen» markiert die Kinder und
                        setzt das Schulhaus in der Sammelzuteilung. Gespeichert
                        wird erst mit «Zuteilen».
                    </p>
                    <ul className="flex flex-col gap-2">
                        {suggestions.map(([houseId, ids]) => (
                            <li
                                key={houseId}
                                className="flex flex-wrap items-center gap-3"
                            >
                                <span>
                                    <HouseLabel name={houseName(houseId)} />
                                    {`: ${kinder(ids.length)}`}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label={`${kinder(ids.length)} für ${houseName(houseId)} auswählen`}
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
                                    ? 'Noch keine Kinder mit massgebender Zuteilung.'
                                    : 'Keine Kinder für diese Auswahl.'}
                            </TableEmpty>
                        ) : (
                            shown.map((s) => {
                                const name = `${s.given_name} ${s.family_name}`;
                                const current = targetOf(s);
                                const target = rowTargets[s.id] ?? current;
                                const rowWishes = wishes.filter(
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
                                                                {/* gespeicherter Stand wie in den Zeilen der anderen Kinder; die Folgen der Wahl stehen beim Feld */}
                                                                <WishChip
                                                                    wish={w}
                                                                    state={wishState(
                                                                        w,
                                                                        (id) =>
                                                                            places.get(
                                                                                id,
                                                                            ),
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
                                                        current === ''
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
                                                    <option value="">
                                                        nicht eingeteilt
                                                    </option>
                                                    {s.eligible ? (
                                                        <TargetOptions
                                                            houses={houses}
                                                            counts={classCounts}
                                                        />
                                                    ) : null}
                                                </NativeSelect>
                                                <Button
                                                    variant="outline"
                                                    loading={savingRow === s.id}
                                                    disabled={
                                                        target === current ||
                                                        (processing &&
                                                            savingRow !== s.id)
                                                    }
                                                    aria-label={`Einteilung für ${name} speichern`}
                                                    onClick={() => {
                                                        setSavingRow(s.id);
                                                        submit(
                                                            [s],
                                                            target,
                                                            () =>
                                                                afterRow(s.id),
                                                        );
                                                    }}
                                                >
                                                    Speichern
                                                </Button>
                                            </div>
                                            <TargetWarnings
                                                warnings={
                                                    target === current
                                                        ? []
                                                        : warningsOf(
                                                              [s],
                                                              target,
                                                          )
                                                }
                                            />
                                            <AssignmentEffects
                                                className="mt-2 max-w-md"
                                                ownerId={s.id}
                                                effects={
                                                    target === current
                                                        ? []
                                                        : effectsOf(
                                                              [s.id],
                                                              target,
                                                          )
                                                }
                                                proceedings={
                                                    target !== current &&
                                                    open !== null
                                                        ? [
                                                              {
                                                                  id: s.id,
                                                                  text: open,
                                                              },
                                                          ]
                                                        : []
                                                }
                                            />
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
                title={`Einteilung von ${kindern(selectedRows.length)} entfernen?`}
                description="Schulhaus und Klasse der ausgewählten Kinder werden entfernt; sie erscheinen danach als «noch nicht eingeteilt». Bei Kindern, die schon in die Schullaufbahn übernommen sind, entfällt dort die Klassenzuteilung."
                confirmLabel="Einteilung entfernen"
                tone="destructive"
                onConfirm={() => {
                    setRemoving(false);
                    submit(selectedRows, '', afterBulk);
                }}
            />
            <AlertDialog
                open={completing}
                onOpenChange={(open) => (open ? null : setCompleting(false))}
                title="Einteilung abschliessen?"
                description="Der Vermerk «abgeschlossen am … durch …» wird gesetzt. Umteilungen bleiben danach möglich und werden markiert. Ein Zugang für die Klassenlehrpersonen der Sek entsteht dadurch noch nicht."
                confirmLabel="Abschliessen"
                onConfirm={() => {
                    router.post(
                        `${path}/abschliessen`,
                        { lock_version: round.lock_version },
                        { preserveState: true, preserveScroll: true },
                    );
                    setCompleting(false);
                }}
            />
        </AdminLayout>
    );
}
