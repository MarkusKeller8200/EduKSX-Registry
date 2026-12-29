import { Head } from '@inertiajs/react';
import {
    Alert,
    Button,
    Card,
    Collapsible,
    EmptyState,
    NativeSelect,
    Progress,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    CloudAlert,
    CloudCheck,
    CloudUpload,
    ListChecks,
    Lock,
    Undo2,
} from '@eduksx/ui/lucide';
import { useId, useRef, useState } from 'react';
import { ClassHeader } from '@/components/class-header';
import { EmptyResult } from '@/components/empty-result';
import { GuideHelp } from '@/components/guide-help';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PLACEMENT_STATES } from '@/components/placement-parts';
import { PlacementTable } from '@/components/placement-table';
import { usePlacements } from '@/hooks/use-placements';
import type { Placements } from '@/hooks/use-placements';
import TransitionLayout from '@/layouts/transition-layout';
import { kinder } from '@/lib/kinder';
import type {
    PlacementModel,
    PlacementPage,
    PlacementState,
    PlacementStudent,
} from '@/types/placement';

const ALL = 'alle';
const NONE = 'ohne';
const TITLE = 'Provisorische Zuteilung';

type Filter = { division: string; state: PlacementState | typeof ALL };

const NO_FILTER: Filter = { division: ALL, state: ALL };

const matches = (student: PlacementStudent, filter: Filter): boolean =>
    (filter.division === ALL ||
        (filter.division === NONE
            ? student.division === ''
            : student.division === filter.division)) &&
    (filter.state === ALL || student.state === filter.state);

/**
 * Zuteilung der eigenen Klasse (#288, #678): provisorische Abteilung und Stufen je Kind vor dem Gespräch, direkt in der
 * Tabelle. Keine Rechtswirkung; im Schritt ZE1 nur zur Übernahme angeboten (Auflage 1104).
 */
export default function ProvisionalPlacements({
    class: klass,
    contact,
    school_model: model,
    students,
}: PlacementPage) {
    const classic = useStil() === 'klassisch';
    const placements = usePlacements(students);
    const { rows } = placements;
    const readOnly = rows.some(
        (s) => !s.editable && (s.state === 'open' || s.state === 'provisional'),
    );
    const table = (
        <PlacementEditor
            placements={placements}
            model={model}
            classic={classic}
        />
    );
    const content =
        rows.length === 0 ? (
            <EmptyState
                icon={<ListChecks />}
                title={`Noch keine Kinder in der Klasse ${klass.name}`}
                description={`Bitte wenden Sie sich an die Schulverwaltung: ${contact}`}
            />
        ) : null;

    return (
        <TransitionLayout>
            <Head title="Zuteilung – Übertritt" />
            <ClassHeader
                class={klass}
                page="teacher_allocation"
                title="Zuteilung"
            />
            <Alert variant="info">
                Die provisorische Zuteilung bereitet das Gespräch vor.
                Massgebend ist der Zuteilungsentscheid danach (ZE1, bei
                Uneinigkeit ZE2).
            </Alert>
            {readOnly ? (
                <Alert variant="warning" title="Frist abgelaufen">
                    Offene Zuteilungen sind nur noch lesbar. Für Änderungen oder
                    eine Fristverlängerung wenden Sie sich bitte an: {contact}.
                </Alert>
            ) : null}
            {classic ? (
                <>
                    {content ? null : (
                        <PageSection
                            number={1}
                            title="Verteilung"
                            panel={false}
                        >
                            <Distribution rows={rows} model={model} />
                        </PageSection>
                    )}
                    <PageSection
                        number={content ? 1 : 2}
                        title={TITLE}
                        panel={false}
                    >
                        <TablePanel>{content ?? table}</TablePanel>
                    </PageSection>
                </>
            ) : (
                <>
                    {content ? null : (
                        <Distribution rows={rows} model={model} />
                    )}
                    <Card className="block p-0">{content ?? table}</Card>
                </>
            )}
        </TransitionLayout>
    );
}

/** Kinder je Abteilung, einklappbar; zählt die Angaben der Tabelle, provisorisch und erfasst zusammen. */
function Distribution({
    rows,
    model,
}: {
    rows: PlacementStudent[];
    model: PlacementModel;
}) {
    const count = (division: string): number =>
        rows.filter((s) => s.division === division).length;

    return (
        <Collapsible title="Verteilung der Klasse" defaultOpen>
            <dl className="grid auto-cols-fr grid-flow-col gap-2 sm:gap-3">
                {[
                    ...model.divisions.map((d) => ({
                        prefix: 'Abteilung ',
                        label: d.label,
                        value: count(d.value),
                    })),
                    { prefix: '', label: 'Offen', value: count('') },
                ].map(({ prefix, label, value }) => (
                    <div
                        key={label}
                        className="flex flex-col-reverse justify-end rounded-lg bg-muted px-3 py-2 sm:flex-row-reverse sm:items-baseline sm:gap-2"
                    >
                        <dt className="text-sm">
                            {/* auf dem Handy reicht der Buchstabe */}
                            <span className="sr-only sm:not-sr-only">
                                {prefix}
                            </span>
                            {label}
                        </dt>
                        <dd className="font-title text-2xl font-bold tabular-nums">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>
        </Collapsible>
    );
}

/** Fortschritt, Speicherstand, Filter und Rückgängig über der Tabelle */
function PlacementEditor({
    placements,
    model,
    classic,
}: {
    placements: Placements;
    model: PlacementModel;
    classic: boolean;
}) {
    const { rows, errors, change, undo, undoName } = placements;
    const divisionId = useId();
    const stateId = useId();
    const [filter, setFilter] = useState(NO_FILTER);
    // beim Setzen des Filters getroffene Kinder bleiben sichtbar, auch wenn eine Eingabe ihren Stand ändert
    const [kept, setKept] = useState<ReadonlySet<string>>(new Set());
    const applyFilter = (part: Partial<Filter>): void => {
        const next = { ...filter, ...part };
        setFilter(next);
        setKept(new Set(rows.filter((s) => matches(s, next)).map((s) => s.id)));
    };
    const shown = rows.filter((s) => kept.has(s.id) || matches(s, filter));
    const recorded = rows.filter((s) => s.state !== 'open').length;
    // «Klassisch» hat den Titel im Abschnitt darüber, dort steht das Symbol rechts in der Kopfzeile der Tabelle
    const help = (
        <GuideHelp
            chapter="gesamtbeurteilung"
            label="Beurteilungskriterien anzeigen"
        />
    );
    const letters = model.divisions.map((d) => d.label).join(', ');

    return (
        <>
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    {classic ? null : (
                        <div className="flex items-center gap-1">
                            <h2 className="font-title text-2xl font-bold">
                                {TITLE}
                            </h2>
                            {help}
                        </div>
                    )}
                    <SaveState placements={placements} />
                    {classic ? help : null}
                </div>
                <Progress
                    label={`${recorded} von ${rows.length} erfasst`}
                    value={recorded}
                    max={rows.length}
                    showValue={false}
                />
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="flex flex-col gap-1">
                            <label
                                htmlFor={divisionId}
                                className="text-sm font-semibold"
                            >
                                Abteilung
                            </label>
                            <NativeSelect
                                id={divisionId}
                                value={filter.division}
                                onChange={(e) =>
                                    applyFilter({ division: e.target.value })
                                }
                            >
                                <option value={ALL}>Alle Abteilungen</option>
                                {model.divisions.map((d) => (
                                    <option key={d.value} value={d.value}>
                                        Abteilung {d.label}
                                    </option>
                                ))}
                                <option value={NONE}>Ohne Abteilung</option>
                            </NativeSelect>
                        </div>
                        <div className="flex flex-col gap-1">
                            <label
                                htmlFor={stateId}
                                className="text-sm font-semibold"
                            >
                                Stand
                            </label>
                            <NativeSelect
                                id={stateId}
                                value={filter.state}
                                onChange={(e) =>
                                    applyFilter({
                                        state: e.target
                                            .value as Filter['state'],
                                    })
                                }
                            >
                                <option value={ALL}>Alle Kinder</option>
                                {Object.entries(PLACEMENT_STATES).map(
                                    ([state, { label }]) => (
                                        <option key={state} value={state}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        </div>
                        <span
                            role="status"
                            className="py-2 text-sm text-muted-foreground"
                        >
                            {filter.division === ALL && filter.state === ALL
                                ? kinder(rows.length)
                                : `${shown.length} von ${kinder(rows.length)}`}
                        </span>
                    </div>
                    <Button
                        variant="outline"
                        // nicht «disabled», sonst geht der Tastaturfokus verloren
                        aria-disabled={undoName === null}
                        className="aria-disabled:cursor-default aria-disabled:opacity-50"
                        title={
                            undoName === null
                                ? undefined
                                : `Letzte Änderung: ${undoName}`
                        }
                        onClick={undo}
                    >
                        <Undo2 className="size-4" aria-hidden />
                        Rückgängig
                        {undoName === null ? null : (
                            <span className="sr-only">
                                , letzte Änderung bei {undoName}
                            </span>
                        )}
                    </Button>
                </div>
            </div>
            <PlacementTable
                students={shown}
                model={model}
                errors={errors}
                change={change}
                classic={classic}
                empty={
                    <EmptyResult
                        text="Kein Kind mit dieser Auswahl."
                        onReset={() => applyFilter(NO_FILTER)}
                    />
                }
            />
            <div className="flex flex-col gap-2 border-t border-border p-4 text-sm text-muted-foreground">
                <p className="flex items-start gap-2">
                    <Lock className="mt-0.5 size-4 shrink-0" aria-hidden />
                    Erfasste Zuteilungsentscheide ändern Sie nur im
                    Gesprächsformular.
                </p>
                <p className="hidden md:block">
                    Tastatur: In der Auswahl {letters} drücken, mit den
                    Pfeiltasten zum nächsten Kind, Entf leert die Abteilung.
                </p>
            </div>
        </>
    );
}

/** Stand des automatischen Speicherns, für Bildschirmleser mit dem Kind der letzten Änderung */
function SaveState({ placements }: { placements: Placements }) {
    const { errors, saving, saved, reload } = placements;
    const state = useRef<HTMLSpanElement>(null);
    const failed = Object.keys(errors).length > 0;
    const [Icon, text] = saving
        ? [CloudUpload, 'Wird gespeichert …']
        : failed
          ? [CloudAlert, 'Nicht alles gespeichert']
          : saved === null
            ? [CloudCheck, 'Speichert automatisch']
            : [CloudCheck, 'Automatisch gespeichert'];

    return (
        <div className="flex flex-wrap items-center gap-3 text-sm">
            <span
                ref={state}
                tabIndex={-1}
                className="flex items-center gap-2 font-semibold outline-none"
            >
                <Icon
                    className={
                        failed && !saving
                            ? 'size-5 text-destructive'
                            : 'size-5 text-primary-mark'
                    }
                    aria-hidden
                />
                {text}
            </span>
            <span role="status" className="sr-only">
                {saving ? '' : saved}
            </span>
            {failed && !saving ? (
                <Button
                    variant="outline"
                    onClick={() => {
                        state.current?.focus();
                        reload();
                    }}
                >
                    Neu laden
                </Button>
            ) : null}
        </div>
    );
}
