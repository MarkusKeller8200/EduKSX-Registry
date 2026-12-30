import { router } from '@inertiajs/react';
import {
    Button,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    normalizeSearch,
} from '@eduksx/ui';
import { Undo2 } from '@eduksx/ui/lucide';
import { useMemo, useState } from 'react';
import {
    AssignmentFigures,
    assignmentPath,
} from '@/components/assignment-parts';
import { ButtonRow } from '@/components/button-row';
import { CheckList } from '@/components/check-list';
import { HouseLabel } from '@/components/house-label';
import { LearnerCard, PlannerColumn } from '@/components/planner-parts';
import { SaveButton } from '@/components/save-button';
import { WishFulfilment } from '@/components/wish-parts';
import { useFooterHeight } from '@/hooks/use-footer-height';
import { useLeaveGuard } from '@/hooks/use-leave-guard';
import { learners } from '@/lib/learners';
import {
    NO_PLACE,
    fullName,
    indexAssignment,
    placeCounts,
    placeFromKey,
    placeKey,
    placeName,
    placementChecks,
    samePlace,
} from '@/lib/placement-check';
import type { Check } from '@/lib/placement-check';
import { counts as countsWish } from '@/lib/wish-check';
import type { Place, PlaceOf } from '@/lib/wish-check';
import type {
    AssignmentBoard,
    Learner,
    Variant,
} from '@/types/class-assignment';
import { softHyphens } from '@/lib/soft-hyphens';

/** Ziel mit dem Stand, der beim ersten Verschieben galt: Eine fremde Änderung danach wird so nie still überschrieben */
type Drafts = ReadonlyMap<string, Place & { version: number | null }>;

const NO_DRAFTS: Drafts = new Map();

const columnHeading = (key: string) => `planer-spalte-${key || 'offen'}`;

const BAR = 'planer-leiste';

/** Fokus setzen, sobald die Seite neu gezeichnet ist */
const focusSoon = (id: string) =>
    requestAnimationFrame(() => document.getElementById(id)?.focus());

/**
 * Klassenplaner (#756): Lernende als Karten, Klassen als Spalten je Schulhaus. Verschieben durch Ziehen oder über Auswahl und
 * «Hierher»; jede Verschiebung wird sofort geprüft, gesperrt wird nichts. Gespeichert wird erst mit dem Knopf, alles
 * zusammen; mit `variant` in den Entwurf statt in die gültige Einteilung.
 */
export function ClassPlanner({
    board: { round, students, houses, divisions, show_wishes, can_remove },
    variant,
}: {
    board: AssignmentBoard;
    variant: Variant | null;
}) {
    const index = useMemo(
        () => indexAssignment(students, houses),
        [students, houses],
    );
    const footer = useFooterHeight();
    const [drafts, setDrafts] = useState<Drafts>(NO_DRAFTS);
    const [history, setHistory] = useState<Drafts[]>([]);
    const [checked, setChecked] = useState<ReadonlySet<string>>(new Set());
    const [dragging, setDragging] = useState<string[] | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const [last, setLast] = useState<{ title: string; checks: Check[] } | null>(
        null,
    );
    const [saving, setSaving] = useState(false);
    const [search, setSearch] = useState('');
    const [division, setDivision] = useState('');
    const [house, setHouse] = useState('');
    const [issuesOnly, setIssuesOnly] = useState(false);

    const placeOf: PlaceOf = (id) => drafts.get(id) ?? index.students.get(id);
    const counts = placeCounts(students, placeOf);
    // Urteil je Karte am Ort, wo sie liegt; die Belegung steht an der Spalte
    const issues = useMemo(() => {
        const at: PlaceOf = (id) => drafts.get(id) ?? index.students.get(id);

        return new Map(
            students.map((s) => [
                s.id,
                placementChecks([s.id], at(s.id) ?? NO_PLACE, at, index).filter(
                    (c) => c.tone !== 'ok',
                ),
            ]),
        );
    }, [students, index, drafts]);

    const guard = useLeaveGuard(
        drafts.size > 0,
        drafts.size === 1
            ? 'Eine Verschiebung ist noch nicht gespeichert.'
            : `${drafts.size} Verschiebungen sind noch nicht gespeichert.`,
    );

    const visible = (s: Learner) => {
        const at = placeOf(s.id)?.house_id ?? null;

        return (
            (!division || s.division === division) &&
            (!house || at === null || at === house) &&
            (!issuesOnly || (issues.get(s.id) ?? []).length > 0) &&
            normalizeSearch(
                `${s.family_name} ${s.given_name} ${s.family_name}`,
            ).includes(normalizeSearch(search))
        );
    };
    // ausgeblendete Karten gehören nie zur Auswahl
    const selected = new Set(
        students
            .filter((s) => checked.has(s.id) && visible(s))
            .map((s) => s.id),
    );

    const active = dragging ?? [...selected];
    const verdictFor = (place: Place): Check[] | null =>
        active.length === 0
            ? null
            : placementChecks(active, place, placeOf, index, counts);

    const move = (ids: string[], place: Place) => {
        setDragging(null);
        setOver(null);
        const moving = ids.filter(
            (id) => !samePlace(placeOf(id) ?? NO_PLACE, place),
        );
        if (moving.length === 0) {
            return;
        }
        const checks = placementChecks(moving, place, placeOf, index, counts);
        const next = new Map(drafts);
        for (const id of moving) {
            const saved = index.students.get(id);
            if (saved && samePlace(saved, place)) {
                next.delete(id);
            } else {
                next.set(id, {
                    ...place,
                    version: (
                        drafts.get(id) ?? {
                            version: (variant ?? saved)?.lock_version ?? null,
                        }
                    ).version,
                });
            }
        }
        setHistory([...history, drafts]);
        setDrafts(next);
        setChecked(new Set());
        const only = moving.length === 1 ? index.students.get(moving[0]) : null;
        setLast({
            title: `${only ? fullName(only) : learners(moving.length)} → ${placeName(place, index)}`,
            checks,
        });
    };
    const undo = () => {
        setDrafts(history.at(-1) ?? NO_DRAFTS);
        setHistory(history.slice(0, -1));
        setLast(null);
    };
    const clear = () => {
        setDrafts(NO_DRAFTS);
        setHistory([]);
        setLast(null);
    };
    const save = () => {
        const moves = Object.fromEntries(
            [...drafts].map(([id, place]) => [
                id,
                {
                    version: variant ? null : place.version,
                    house_id: place.house_id,
                    class_id: place.class_id,
                },
            ]),
        );
        router.post(
            variant
                ? `/verwaltung/klassenvarianten/${variant.id}/verschieben`
                : `${assignmentPath(round.id)}/verschieben`,
            variant
                ? {
                      lock_version: Math.min(
                          ...[...drafts.values()].map((d) => d.version ?? 0),
                      ),
                      moves,
                  }
                : { moves },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: clear,
            },
        );
    };

    const byPlace = new Map<string, Learner[]>();
    for (const s of students.filter(visible)) {
        const key = placeKey(placeOf(s.id) ?? NO_PLACE);
        byPlace.set(key, [...(byPlace.get(key) ?? []), s]);
    }

    const cards = (key: string) =>
        (byPlace.get(key) ?? []).map((s) => (
            <LearnerCard
                key={s.id}
                learner={s}
                issues={issues.get(s.id) ?? []}
                wishes={
                    (s.wishes ?? []).filter(
                        (w) => w.outcome !== 'not_considered',
                    ).length
                }
                ruleHouse={
                    key === '' && index.rulesApply && s.rule_house_id
                        ? (index.houses.get(s.rule_house_id)?.name ?? null)
                        : null
                }
                selected={selected.has(s.id)}
                dragged={dragging?.includes(s.id) ?? false}
                unsaved={drafts.has(s.id)}
                onSelect={(on) => {
                    const next = new Set(selected);
                    if (on) {
                        next.add(s.id);
                    } else {
                        next.delete(s.id);
                    }
                    setChecked(next);
                    setLast(null);
                }}
                onDragStart={() => {
                    setLast(null);
                    setDragging(selected.has(s.id) ? [...selected] : [s.id]);
                }}
                onDragEnd={() => {
                    setDragging(null);
                    setOver(null);
                }}
            />
        ));

    const column = (
        place: Place,
        title: string,
        hint: string,
        extra: {
            seats?: number | null;
            archived?: boolean;
            /** Lernende eines anderen Schulhauses, nur als Zahl (#439) */
            elsewhere?: number | null;
            className?: string;
        } = {},
    ) => {
        const key = placeKey(place);
        // Einteilung entfernen kann nur die Verwaltung: zurück nur, wer gespeichert noch nicht eingeteilt ist. In der Variante eines
        // Schulhauses bleibt für alle, wer dort eingeteilt ist (#801)
        const open =
            !extra.archived &&
            (place.house_id !== null ||
                active.every((id) => {
                    const saved = index.students.get(id);

                    return (
                        !saved?.in_house &&
                        (can_remove || saved?.house_id === null)
                    );
                }));

        return (
            <PlannerColumn
                key={key}
                headingId={columnHeading(key)}
                title={title}
                hint={hint}
                houseId={place.house_id}
                count={(counts[key] ?? 0) + (extra.elsewhere ?? 0)}
                elsewhere={extra.elsewhere}
                shown={byPlace.get(key)?.length ?? 0}
                seats={extra.seats}
                verdict={open ? verdictFor(place) : null}
                target={placeName(place, index)}
                canDrop={open && dragging !== null}
                over={over === key && dragging !== null}
                onOver={(on) =>
                    setOver((prev) => (on ? key : prev === key ? null : prev))
                }
                onDrop={() => move(dragging ?? [], place)}
                onMoveHere={
                    open && dragging === null && selected.size > 0
                        ? () => {
                              move([...selected], place);
                              // Der Knopf verschwindet mit der Auswahl: Fokus an die Spalte, in der die Karten jetzt liegen
                              focusSoon(columnHeading(key));
                          }
                        : undefined
                }
                className={extra.className}
            >
                {cards(key)}
            </PlannerColumn>
        );
    };

    const all = [...issues.values()];
    const conflicts = all.filter((c) =>
        c.some((x) => x.tone === 'conflict'),
    ).length;
    const hints = all.filter(
        (c) => c.length > 0 && !c.some((x) => x.tone === 'conflict'),
    ).length;
    const withClass = Object.entries(counts).reduce(
        (sum, [key, n]) => sum + (key.startsWith('c:') ? n : 0),
        0,
    );
    const unassigned = counts[''] ?? 0;
    const preview =
        over !== null && dragging !== null
            ? {
                  title: placeName(placeFromKey(over, index), index),
                  checks: verdictFor(placeFromKey(over, index)) ?? [],
              }
            : last;

    return (
        <>
            <AssignmentFigures
                counts={{
                    with_class: withClass,
                    house_only: students.length - withClass - unassigned,
                    unassigned,
                }}
            />
            <section
                aria-label="Filter und Prüfung"
                className="grid gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card lg:grid-cols-2"
            >
                <search className="grid content-start gap-3 sm:grid-cols-3">
                    <Field label="Name suchen">
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </Field>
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
                            onChange={(e) => setHouse(e.target.value)}
                        >
                            <option value="">Alle</option>
                            {houses.map((h) => (
                                <option key={h.id} value={h.id}>
                                    {softHyphens(h.name)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <div className="sm:col-span-3">
                        <Checkbox
                            label={`Nur mit Konflikt oder Hinweis (${conflicts} mit Konflikt, ${hints} mit Hinweis)`}
                            checked={issuesOnly}
                            onChange={(e) => setIssuesOnly(e.target.checked)}
                        />
                    </div>
                </search>
                {show_wishes ? (
                    <WishFulfilment
                        wishes={index.wishes.filter(countsWish)}
                        placeOf={placeOf}
                    />
                ) : null}
            </section>
            <p className="text-sm text-muted-foreground">
                Karten in eine Klasse ziehen, oder Karten ankreuzen und bei der
                Klasse «Hierher» wählen. Mehrere ausgewählte Karten wandern
                zusammen.
            </p>
            <div className="grid items-start gap-4 md:grid-cols-[15rem_minmax(0,1fr)]">
                {column(NO_PLACE, 'Nicht eingeteilt', '', {
                    className: 'md:sticky md:top-16',
                })}
                <div className="flex min-w-0 flex-col gap-6">
                    {houses
                        .filter((h) => !house || h.id === house)
                        .map((h) => (
                            <section
                                key={h.id}
                                aria-labelledby={`planer-${h.id}`}
                                className="flex flex-col gap-3"
                            >
                                <h2
                                    id={`planer-${h.id}`}
                                    className="font-title text-xl font-bold"
                                >
                                    <HouseLabel name={h.name} />
                                    {h.archived ? ' (archiviert)' : ''}
                                </h2>
                                <div className="grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] items-start gap-3">
                                    {h.classes.map((c) =>
                                        column(
                                            { house_id: h.id, class_id: c.id },
                                            c.name,
                                            c.division
                                                ? `Abteilung ${c.division}`
                                                : 'gemischt',
                                            {
                                                seats: c.seats,
                                                archived: h.archived,
                                            },
                                        ),
                                    )}
                                    {column(
                                        { house_id: h.id, class_id: null },
                                        h.elsewhere === null
                                            ? 'Klasse offen'
                                            : 'Anderes Schulhaus',
                                        '',
                                        {
                                            archived: h.archived,
                                            elsewhere: h.elsewhere,
                                        },
                                    )}
                                </div>
                            </section>
                        ))}
                </div>
            </div>
            <section
                id={BAR}
                tabIndex={-1}
                aria-label="Verschiebungen"
                style={{ bottom: footer + 8 }}
                className="sticky z-(--layer-raised) flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-xl border border-border bg-card px-4 py-3 text-card-foreground shadow-lg outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <div
                    role="status"
                    className="max-h-40 min-w-0 flex-1 basis-60 overflow-y-auto"
                >
                    {preview ? (
                        <>
                            <p className="font-semibold">{preview.title}</p>
                            <CheckList checks={preview.checks} />
                        </>
                    ) : selected.size > 0 ? (
                        <p className="font-semibold">
                            {`${learners(selected.size)} ausgewählt`}
                        </p>
                    ) : (
                        <p>
                            {drafts.size === 0
                                ? 'Alles gespeichert'
                                : drafts.size === 1
                                  ? '1 Verschiebung nicht gespeichert'
                                  : `${drafts.size} Verschiebungen nicht gespeichert`}
                        </p>
                    )}
                </div>
                {selected.size > 0 ? (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => {
                            setChecked(new Set());
                            focusSoon(BAR);
                        }}
                    >
                        Auswahl aufheben
                    </Button>
                ) : null}
                <ButtonRow className="auto-cols-fr grid-flow-col">
                    <Button
                        variant="outline"
                        disabled={history.length === 0 || saving}
                        onClick={undo}
                    >
                        <Undo2 className="size-4" aria-hidden />
                        Rückgängig
                    </Button>
                    <SaveButton
                        changed={drafts.size > 0}
                        loading={saving}
                        onClick={save}
                    >
                        {drafts.size > 0
                            ? `Speichern (${drafts.size})`
                            : 'Speichern'}
                    </SaveButton>
                </ButtonRow>
            </section>
            {guard}
        </>
    );
}
