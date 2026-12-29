import {
    Badge,
    Button,
    IconButton,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import { Plus, UserRound, X } from '@eduksx/ui/lucide';
import { Link } from '@inertiajs/react';
import { useEffect, useId, useRef } from 'react';
import { ButtonRow } from '@/components/button-row';
import {
    type HeadCandidate,
    HeadsFields,
    SeatsBar,
    SourceBadge,
    headName,
    useHeadsForm,
} from '@/components/house-class-parts';
import {
    type HouseActions,
    HouseCounts,
    HouseMenu,
} from '@/components/house-overview';
import { DesksPicture } from '@/components/house-picture';
import { SaveButton } from '@/components/save-button';
import { ActionMenu, menuItem } from '@/components/school-card';
import {
    type House,
    type SekClass,
    divisionLabel,
    houseSeats,
    classFill,
    withoutClass,
} from '@/lib/house-seats';
import { FOCUS_RING } from '@/lib/focus';
import { kinder } from '@/lib/kinder';
import { softHyphens } from '@/lib/soft-hyphens';

/** Bezeichnung, mit eingeschalteter Klasseneinteilung als Link auf die Klassenliste */
export function ClassName({
    sekClass,
    listed,
}: {
    sekClass: SekClass;
    listed: boolean;
}) {
    return listed ? (
        <Link
            href={`/verwaltung/sek-klassen/${sekClass.id}/liste`}
            className={cn(
                'rounded-sm font-semibold underline decoration-1 underline-offset-4',
                FOCUS_RING,
            )}
        >
            {sekClass.name}
            <span className="sr-only">, Klassenliste öffnen</span>
        </Link>
    ) : (
        <>{sekClass.name}</>
    );
}

/** Grund, warum eine Klasse nicht löschbar ist */
export const classDeleteBlocked = (c: SekClass): string | null =>
    c.assigned !== null && c.assigned > 0
        ? `${kinder(c.assigned)} zugeteilt. Bitte zuerst umteilen.`
        : null;

/** Bearbeitungsbereich neben den Klassen: Schulleitung mit Mehrfachauswahl */
function HeadsPanel({
    house,
    candidates,
    focus,
    onDirty,
    onClose,
}: {
    house: House;
    candidates: HeadCandidate[];
    /** beim Öffnen auf Wunsch zum Titel springen */
    focus: boolean;
    onDirty: (dirty: boolean) => void;
    onClose: () => void;
}) {
    const id = useId();
    const title = useRef<HTMLHeadingElement>(null);
    const form = useHeadsForm(house, undefined, onDirty);
    useEffect(() => {
        if (focus) {
            // Nach dem Wechsel vom Standort aus: der ganze Bereich in Sicht, nicht nur der Titel über der Fusszeile (#855)
            const frame = requestAnimationFrame(() => {
                title.current?.focus({ preventScroll: true });
                title.current
                    ?.closest('aside')
                    ?.scrollIntoView({ block: 'start' });
            });

            return () => cancelAnimationFrame(frame);
        }
    }, [focus]);

    return (
        <aside
            aria-labelledby={id}
            className="flex scroll-mt-20 flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                    <h3
                        ref={title}
                        id={id}
                        tabIndex={-1}
                        className="font-title text-xl font-bold outline-none"
                    >
                        Schulleitung zuweisen
                    </h3>
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {softHyphens(house.name)}
                    </p>
                </div>
                <IconButton
                    label="Bereich «Schulleitung zuweisen» schliessen"
                    icon={<X />}
                    onClick={onClose}
                />
            </div>
            <HeadsFields house={house} candidates={candidates} form={form} />
            <ButtonRow className="ml-auto max-sm:w-full">
                <Button variant="outline" onClick={onClose}>
                    Abbrechen
                </Button>
                <SaveButton
                    changed={form.changed}
                    loading={form.processing}
                    onClick={form.save}
                />
            </ButtonRow>
        </aside>
    );
}

function ClassesTable({
    house,
    listed,
    actions,
}: {
    house: House;
    listed: boolean;
    actions: HouseActions;
}) {
    return (
        <Table
            scrollLabel={`Klassen, ${house.name}`}
            className="[&_td]:align-middle [&_th]:align-middle"
        >
            <TableCaption className="sr-only">
                {`Klassen, ${house.name}`}
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Klasse</TableHead>
                    <TableHead className="max-md:hidden">Abteilung</TableHead>
                    <TableHead className="max-md:hidden">
                        Klassenlehrperson
                    </TableHead>
                    <TableHead numeric className="max-md:hidden">
                        Belegung
                    </TableHead>
                    <TableHead numeric className="max-md:hidden">
                        Kapazität
                    </TableHead>
                    <TableHead className="w-28 md:w-40">Auslastung</TableHead>
                    <TableHead className="w-12">
                        <span className="sr-only">Aktionen</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {house.classes.map((c) => (
                    <TableRow key={c.id}>
                        <TableHead
                            scope="row"
                            className="max-md:whitespace-normal"
                        >
                            <span className="text-base font-semibold wrap-anywhere text-foreground">
                                <ClassName sekClass={c} listed={listed} />
                            </span>
                            {/* schmal: Abteilung und Lehrperson unter dem Namen statt in eigenen Spalten */}
                            <span className="block text-sm font-normal text-muted-foreground md:hidden">
                                {[divisionLabel(c.division), c.teacher_name]
                                    .filter(Boolean)
                                    .join(', ')}
                            </span>
                            {c.source === 'connect' ? (
                                <SourceBadge source={c.source} />
                            ) : null}
                        </TableHead>
                        <TableCell className="max-md:hidden">
                            {divisionLabel(c.division)}
                        </TableCell>
                        <TableCell className="wrap-anywhere max-md:hidden">
                            {c.teacher_name ?? '–'}
                        </TableCell>
                        <TableCell numeric className="max-md:hidden">
                            {c.assigned ?? '–'}
                        </TableCell>
                        <TableCell numeric className="max-md:hidden">
                            {c.seats ?? '–'}
                        </TableCell>
                        <TableCell>
                            {/* schmal: Belegung und Kapazität über dem Balken statt in eigenen Spalten */}
                            <span className="mb-1 block text-sm tabular-nums md:hidden">
                                {classFill(c)}
                            </span>
                            <SeatsBar
                                assigned={c.assigned}
                                seats={c.seats}
                                color={house.color}
                            />
                        </TableCell>
                        <TableCell>
                            {house.can_edit_classes ? (
                                <ActionMenu
                                    label={`Aktionen für Klasse ${c.name}`}
                                    items={[
                                        menuItem(
                                            'edit',
                                            'Bearbeiten …',
                                            null,
                                            () => actions.editClass(house, c),
                                        ),
                                        menuItem(
                                            'delete',
                                            'Löschen …',
                                            classDeleteBlocked(c),
                                            () => actions.deleteClass(c),
                                            true,
                                        ),
                                    ]}
                                />
                            ) : null}
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

/** Detailansicht eines Standorts (#710): Klassen, daneben der Bearbeitungsbereich für die Schulleitung */
export function HouseDetail({
    house,
    year,
    candidates,
    listed,
    panel,
    discards,
    actions,
    onPanel,
    onDirty,
}: {
    house: House;
    year: string;
    candidates: HeadCandidate[];
    /** Klassenlisten sind eingeschaltet */
    listed: boolean;
    panel: 'open' | 'focus' | 'closed';
    /** zählt verworfene Eingaben: setzt die Auswahl zurück */
    discards: number;
    actions: HouseActions;
    onPanel: (open: boolean) => void;
    onDirty: (dirty: boolean) => void;
}) {
    const id = useId();
    const headsButton = useRef<HTMLDivElement>(null);
    const wasOpen = useRef(false);
    const open = actions.manage && panel !== 'closed' && !house.archived;
    const seats = houseSeats(house);
    const unplaced = withoutClass(house);
    // Nach dem Schliessen zurück zum Knopf, der den Bereich wieder öffnet
    useEffect(() => {
        if (wasOpen.current && !open) {
            headsButton.current?.querySelector('button')?.focus();
        }
        wasOpen.current = open;
    }, [open]);

    return (
        <div
            className={cn(
                'grid items-start gap-6',
                open && 'xl:grid-cols-[minmax(0,1fr)_24rem]',
            )}
        >
            <section
                aria-labelledby={id}
                className="flex min-w-0 flex-col rounded-xl border border-border bg-card text-card-foreground shadow-card"
            >
                <div className="flex items-start gap-3 p-4 sm:px-6 sm:pt-6">
                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h2
                                id={id}
                                className="font-title text-2xl font-bold wrap-anywhere"
                            >
                                {softHyphens(house.name)}
                            </h2>
                            <SourceBadge source={house.source} />
                            {house.archived ? (
                                <Badge variant="outline">Archiviert</Badge>
                            ) : null}
                        </div>
                        <HouseCounts house={house} />
                    </div>
                    <HouseMenu house={house} actions={actions} />
                </div>
                <div className="flex min-h-14 flex-wrap items-center gap-x-3 gap-y-2 border-y border-border px-4 py-2 sm:px-6">
                    <UserRound
                        className="size-5 text-muted-foreground"
                        aria-hidden
                    />
                    <p className="min-w-0 flex-1 wrap-anywhere">
                        <span className="text-muted-foreground">
                            Schulleitung:{' '}
                        </span>
                        {house.heads.length === 0 ? (
                            <span className="font-medium text-value-amber-foreground">
                                Noch nicht festgelegt
                            </span>
                        ) : (
                            <span className="font-medium">
                                {house.heads.map(headName).join(', ')}
                            </span>
                        )}
                    </p>
                    {open || house.archived || !actions.manage ? null : (
                        <div ref={headsButton}>
                            <Button
                                variant="outline"
                                onClick={() => onPanel(true)}
                            >
                                Schulleitung zuweisen
                            </Button>
                        </div>
                    )}
                </div>
                {house.classes.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 px-4 py-8 text-center text-muted-foreground">
                        <DesksPicture color={house.color} />
                        <p>{`Noch keine Klasse für ${year} erfasst`}</p>
                    </div>
                ) : (
                    <div className="px-2 sm:px-4">
                        <ClassesTable
                            house={house}
                            listed={listed}
                            actions={actions}
                        />
                    </div>
                )}
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3 p-4 sm:px-6">
                    {house.classes.length > 0 ? (
                        <p className="text-sm">
                            {seats === null
                                ? 'Total: Kapazität noch nicht bei jeder Klasse bekannt'
                                : `Total: ${house.assigned} von ${seats} Plätzen belegt`}
                            {unplaced > 0
                                ? `, ${kinder(unplaced)} noch ohne Klasse`
                                : ''}
                        </p>
                    ) : null}
                    {(
                        house.archived
                            ? !actions.manage
                            : !house.can_edit_classes
                    ) ? null : house.archived ? (
                        <Button
                            variant="outline"
                            className="ml-auto"
                            onClick={() => actions.restore(house)}
                        >
                            Wieder aktivieren
                        </Button>
                    ) : (
                        <Button
                            className={
                                house.classes.length === 0
                                    ? 'mx-auto'
                                    : 'ml-auto'
                            }
                            onClick={() => actions.addClass(house)}
                        >
                            <Plus aria-hidden />
                            Klasse hinzufügen
                        </Button>
                    )}
                </div>
            </section>
            {open ? (
                <HeadsPanel
                    key={`${house.id}-${discards}`}
                    house={house}
                    candidates={candidates}
                    focus={panel === 'focus'}
                    onDirty={onDirty}
                    onClose={() => onPanel(false)}
                />
            ) : null}
        </div>
    );
}
