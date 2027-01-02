import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Card,
    Checkbox,
    EmptyState,
    Field,
    IconButton,
    NativeSelect,
    PrintHeader,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    ToggleGroup,
    cn,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import {
    CalendarCheck2,
    CalendarDays,
    CalendarPlus,
    Circle,
    CircleSlash,
    Eye,
    List,
    Lock,
    Mail,
    MailCheck,
    Pencil,
    Printer,
    Send,
    TriangleAlert,
    Users,
    X,
} from '@eduksx/ui/lucide';
import { useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { MailPreview, letterVariants } from '@/components/mail-preview';
import { AppointmentForm } from '@/components/appointment-form';
import { AppointmentWeek, firstWeek } from '@/components/appointment-week';
import { EmptyResult } from '@/components/empty-result';
import { InputWindow } from '@/components/input-window';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { SplitPane } from '@/components/split-pane';
import { StateBadge } from '@/components/state-badge';
import { useBackGuard } from '@/hooks/use-back-guard';
import { useElementWidth } from '@/hooks/use-element-width';
import { TextLink } from '@/components/text-link';
import TransitionLayout from '@/layouts/transition-layout';
import {
    FILTER_TESTS,
    NO_CARRY,
    firstCarry,
    isChanged,
    isOpen,
    mailState,
    nameOf,
    nextOpen,
    storedDraft,
} from '@/lib/appointment-planning';
import type {
    Carry,
    Draft,
    PlanningCalendar,
    PlanningFilter,
    PlanningStudent,
} from '@/lib/appointment-planning';
import { mondayOf } from '@/lib/day-time';
import { FOCUS_RING } from '@/lib/focus';
import { kinder, kindern } from '@/lib/kinder';
import { readPresentation, timeRange } from '@/lib/teacher-calendar';
import { formatDate } from '@/types/shared';

type Props = PlanningCalendar & {
    class: { name: string; school: string };
    /** Elternzugang eingeschaltet: Terminfenster, Bestätigung mit ICS (#292) */
    parents: boolean;
    without_letter: boolean;
};

type View = 'liste' | 'woche';

const FILTERS: Record<PlanningFilter, string> = {
    alle: 'Alle',
    offen: 'Offen',
    geplant: 'Geplant',
};

/** Termin als Text, z. B. «20.01.2027, 16:30 Uhr». */
const when = (s: PlanningStudent): string =>
    s.date ? `${formatDate(s.date)}, ${s.time ?? ''} Uhr` : '–';

const cardId = (student: PlanningStudent): string => `gespraech-${student.id}`;

const rowId = (id: string): string => `zeile-${id}`;

/** Fokus setzen, wenn die Seite den neuen Stand zeigt und Fenster ihren Fokus zurückgegeben haben. */
const focusSoon = (find: () => HTMLElement | null | undefined) => {
    window.setTimeout(() => find()?.focus(), 50);
};

/**
 * Gespräche planen (#198, neu gestaltet #684): Termine der Zuteilungsgespräche (ZE1) der eigenen Klasse. Links die Klasse
 * als Liste oder Woche, rechts der Bearbeitungsbereich für ein Kind, auf schmalen Bildschirmen als eigenes Fenster. Im
 * Stil «Klassisch» steht je Kind ein Formular untereinander, mit denselben Funktionen. Gedruckt wird die Terminliste.
 */
export default function Appointments(props: Props) {
    const {
        class: klass,
        parents,
        students,
        without_letter: withoutLetter,
    } = props;
    const classic = useStil() === 'klassisch';
    const [view, setView] = useState<View>('liste');
    const [filter, setFilter] = useState<PlanningFilter>('alle');
    const [monday, setMonday] = useState(() => firstWeek(props));
    const [carry, setCarry] = useState<Carry>(() => firstCarry(props));
    const [keepPlace, setKeepPlace] = useState(true);
    const [autoNext, setAutoNext] = useState(true);
    const [selectedId, setSelectedId] = useState<string | null>(
        () => nextOpen(students, null)?.id ?? null,
    );
    /** Kind ausdrücklich gewählt: Nur dann verschiebt ein Klick in die Woche einen geplanten Termin */
    const [picked, setPicked] = useState(false);
    /** Eingaben je Kind, bis sie gespeichert oder verworfen sind */
    const [drafts, setDrafts] = useState<Record<string, Draft | null>>({});
    /** Kind der letzten Anfrage, für Fehler und Wartezeit */
    const [request, setRequest] = useState<{
        id: string;
        busy: boolean;
    } | null>(null);
    /** Hinweis, wenn ein Klick in die Woche kein Kind findet */
    const [noChild, setNoChild] = useState(false);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [presentation] = useState(readPresentation);
    /** Wechsel, der noch auf «Änderungen verwerfen?» wartet */
    const [pending, setPending] = useState<(() => void) | null>(null);
    const editorRef = useRef<HTMLDivElement>(null);
    const listRef = useRef<HTMLHeadingElement>(null);
    const [contentRef, width] = useElementWidth<HTMLDivElement>();
    // die Woche braucht mehr Platz neben dem Bearbeitungsbereich
    const beside = !classic && width >= (view === 'woche' ? 1200 : 960);

    const busy = request?.busy ?? false;

    const selected = students.find((s) => s.id === selectedId) ?? null;
    const draft = selected ? (drafts[selected.id] ?? null) : null;
    const setDraft = (id: string, next: Draft | null) =>
        setDrafts((all) => ({ ...all, [id]: next }));
    const dirty =
        selected !== null &&
        draft !== null &&
        isChanged(selected, draft, carry);
    useBackGuard(dirty, (go) => setPending(() => go));

    const guard = (action: () => void) => {
        if (busy) {
            return;
        }
        if (dirty) {
            setPending(() => action);
        } else {
            action();
        }
    };
    const discard = () => (selected ? setDraft(selected.id, null) : undefined);
    const toEditor = () =>
        focusSoon(() => editorRef.current?.querySelector('select'));
    const toRow = (id: string) =>
        focusSoon(
            () =>
                document.getElementById(rowId(id)) ??
                contentRef.current?.querySelector<HTMLElement>(
                    '[data-focus-home]',
                ) ??
                listRef.current,
        );
    const open = (student: PlanningStudent) => {
        const show = () => {
            setPicked(true);
            setSheetOpen(!beside);
            toEditor();
        };
        if (student.id === selectedId) {
            show();

            return;
        }
        guard(() => {
            discard();
            setSelectedId(student.id);
            show();
        });
    };
    /** Bearbeitungsbereich bzw. Fenster schliessen; der Fokus geht zurück zum Kind. */
    const leave = () => {
        setSheetOpen(false);
        setSelectedId(null);
        if (selectedId) {
            toRow(selectedId);
        }
    };
    const close = () =>
        guard(() => {
            discard();
            leave();
        });
    const changeView = (next: View) => {
        setView(next);
        setSheetOpen(false);
        setNoChild(false);
    };
    /** Ausgeschaltet beginnt jedes weitere Gespräch leer. */
    const changeKeepPlace = (on: boolean) => {
        setKeepPlace(on);
        if (!on) {
            setCarry(NO_CARRY);
        }
    };
    /** Was jedes Formular von der Seite braucht */
    const shared = (student: PlanningStudent) => ({
        student,
        draft: drafts[student.id] ?? null,
        carry,
        calendar: props,
        parents,
        sent: request?.id === student.id,
        busy,
        onSend: () => setRequest({ id: student.id, busy: true }),
        onFinish: () => setRequest({ id: student.id, busy: false }),
        onRefresh: () => {
            setRequest(null);
            if (classic && view === 'liste') {
                focusSoon(() => document.getElementById(cardId(student)));
            } else {
                toEditor();
            }
        },
    });
    /** Eingaben übernehmen; die Woche folgt dem Datum. */
    const edit = (next: Draft | null) => {
        if (selected) {
            setDraft(selected.id, next);
        }
        if (next && next.date !== draft?.date && /^2\d{3}-/.test(next.date)) {
            setMonday(mondayOf(next.date));
        }
    };
    /** Zeit aus der Woche für das gewählte Kind, sonst für das nächste offene */
    const fill = (values: Partial<Draft>) => {
        if (busy) {
            return;
        }
        // ein geplantes Kind nur verschieben, wenn sein Formular daneben sichtbar ist
        const student =
            selected &&
            !selected.locked &&
            ((beside && picked) || dirty || isOpen(selected))
                ? selected
                : nextOpen(students, selectedId);
        setNoChild(student === undefined);
        if (student === undefined) {
            return;
        }
        const base = drafts[student.id] ?? storedDraft(student, carry);
        setSelectedId(student.id);
        setDraft(student.id, { ...base, ...values });
        setSheetOpen(!beside);
        toEditor();
    };
    const remember = (saved: Draft) => {
        if (keepPlace) {
            setCarry({ place: saved.place.trim(), duration: saved.duration });
        }
    };
    /** Weiter zum nächsten offenen Kind, wenn ein Gespräch neu geplant wurde */
    const following = (student: PlanningStudent, fresh: PlanningStudent[]) =>
        autoNext && student.date === null
            ? nextOpen(fresh, student.id)
            : undefined;

    const form = selected ? (
        <div ref={editorRef} className="flex flex-col gap-5">
            <Field label="Kind">
                <NativeSelect
                    disabled={busy}
                    value={selected.id}
                    onChange={(e) => {
                        const next = students.find(
                            (s) => s.id === e.target.value,
                        );
                        if (next) {
                            open(next);
                        }
                    }}
                >
                    {students.map((s) => (
                        <option key={s.id} value={s.id}>
                            {nameOf(s)}
                            {s.date ? ` (${when(s)})` : ''}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <AppointmentForm
                key={selected.id}
                {...shared(selected)}
                onDraft={edit}
                onSaved={(saved, fresh) => {
                    remember(saved);
                    setPicked(false);
                    const next = following(selected, fresh);
                    if (next) {
                        setSelectedId(next.id);
                        toEditor();
                    } else if (!beside) {
                        leave();
                    }
                }}
                onDeleted={beside ? toEditor : leave}
                onCancel={close}
            />
            <Options
                keepPlace={keepPlace}
                onKeepPlace={changeKeepPlace}
                autoNext={autoNext}
                onAutoNext={setAutoNext}
            />
        </div>
    ) : null;

    const week = (
        <>
            <div role="status" className="empty:hidden">
                {noChild ? (
                    <Alert variant="info">
                        Kein offenes Gespräch zum Planen. Klicken Sie auf ein
                        Gespräch, um es anzusehen oder zu ändern.
                    </Alert>
                ) : null}
            </div>
            <AppointmentWeek
                monday={monday}
                onMonday={setMonday}
                calendar={props}
                selected={selected}
                draft={dirty ? draft : null}
                onStudent={open}
                onSlot={(slot) =>
                    fill({
                        date: slot.date,
                        time: slot.time,
                        duration: String(slot.duration),
                        ...(slot.place ? { place: slot.place } : {}),
                    })
                }
                onTime={(date, time) => fill({ date, time })}
            />
        </>
    );
    const shown = students.filter(FILTER_TESTS[filter]);
    const viewToggle = (
        <ToggleGroup<View>
            label="Ansicht der Gespräche"
            value={view}
            onChange={changeView}
            className="w-fit"
            options={[
                { value: 'liste', label: 'Liste', icon: <List /> },
                { value: 'woche', label: 'Woche', icon: <CalendarDays /> },
            ]}
        />
    );
    const filters = (
        <Filters students={students} filter={filter} onFilter={setFilter} />
    );
    const noMatch = (
        <EmptyResult
            text="Kein Kind mit diesem Stand."
            onReset={() => setFilter('alle')}
        />
    );

    return (
        <TransitionLayout>
            <Head title="Gespräche planen – Übertritt" />
            <PrintHeader
                title={`Terminliste Zuteilungsgespräche – Klasse ${klass.name}, ${klass.school}`}
            />
            <div
                ref={contentRef}
                data-print="hide"
                className="flex flex-col gap-6"
            >
                <PictureHero
                    eyebrow={klass.school}
                    title="Gespräche planen"
                    page="teacher_talks"
                    badges={
                        <Badge variant="outline" className="gap-1.5">
                            <Lock className="size-3.5" aria-hidden />
                            Nur Klasse {klass.name}
                        </Badge>
                    }
                />
                {presentation ? (
                    <Alert variant="warning">
                        Der Präsentationsmodus gilt nur im Terminplan. Auf
                        dieser Seite stehen die Namen der Kinder.
                    </Alert>
                ) : null}
                {students.length === 0 ? (
                    <EmptyState
                        icon={<Users />}
                        title={`Noch keine Kinder in der Klasse ${klass.name}`}
                        description="Bitte wenden Sie sich an die Schulverwaltung."
                    />
                ) : (
                    <>
                        <Progress
                            students={students}
                            parents={parents}
                            withoutLetter={withoutLetter}
                        />
                        {classic ? (
                            <PageSection
                                title="Termine"
                                description={<Intro parents={parents} />}
                                panel={false}
                            >
                                <div className="flex flex-col gap-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        {view === 'liste' ? filters : null}
                                        <div className="ml-auto">
                                            {viewToggle}
                                        </div>
                                    </div>
                                    {view === 'woche' ? (
                                        week
                                    ) : (
                                        <>
                                            <Options
                                                keepPlace={keepPlace}
                                                onKeepPlace={changeKeepPlace}
                                                autoNext={autoNext}
                                                onAutoNext={setAutoNext}
                                            />
                                            {shown.length === 0
                                                ? noMatch
                                                : null}
                                            <ul className="flex flex-col gap-4">
                                                {shown.map((s) => (
                                                    <ClassicEntry
                                                        key={s.id}
                                                        {...shared(s)}
                                                        onDraft={(next) =>
                                                            setDraft(s.id, next)
                                                        }
                                                        onDeleted={() =>
                                                            focusSoon(() =>
                                                                document.getElementById(
                                                                    cardId(s),
                                                                ),
                                                            )
                                                        }
                                                        onSaved={(
                                                            saved,
                                                            fresh,
                                                        ) => {
                                                            remember(saved);
                                                            const next =
                                                                following(
                                                                    s,
                                                                    fresh,
                                                                );
                                                            if (next) {
                                                                focusSoon(() =>
                                                                    document.getElementById(
                                                                        cardId(
                                                                            next,
                                                                        ),
                                                                    ),
                                                                );
                                                            }
                                                        }}
                                                    />
                                                ))}
                                            </ul>
                                        </>
                                    )}
                                </div>
                            </PageSection>
                        ) : (
                            <SplitPane
                                name="gespraeche"
                                defaultSize={33.3}
                                // die Woche braucht mehr Platz als die Liste
                                minStart={view === 'woche' ? 760 : 520}
                                start={
                                    <Card className="flex min-w-0 flex-col gap-4 p-4 sm:p-5">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <h2
                                                ref={listRef}
                                                tabIndex={-1}
                                                className={cn(
                                                    'rounded-sm font-title text-xl font-bold',
                                                    FOCUS_RING,
                                                )}
                                            >
                                                Meine Klasse
                                            </h2>
                                            {viewToggle}
                                        </div>
                                        {view === 'liste' ? filters : null}
                                        {view === 'woche' ? (
                                            week
                                        ) : shown.length === 0 ? (
                                            noMatch
                                        ) : (
                                            <StudentList
                                                students={shown}
                                                selectedId={
                                                    beside ? selectedId : null
                                                }
                                                onSelect={open}
                                            />
                                        )}
                                        <div className="text-sm text-muted-foreground">
                                            <Intro parents={parents} />
                                        </div>
                                    </Card>
                                }
                                end={
                                    beside && form ? (
                                        <Card className="sticky top-20 flex max-h-[calc(100dvh-6rem)] scrollbar-quiet flex-col gap-4 overflow-y-auto p-5">
                                            <div className="flex items-center justify-between gap-2">
                                                <h2 className="font-title text-xl font-bold">
                                                    Gespräch planen
                                                </h2>
                                                <IconButton
                                                    variant="ghost"
                                                    label="Bearbeitungsbereich schliessen"
                                                    onClick={close}
                                                    icon={<X />}
                                                />
                                            </div>
                                            {form}
                                        </Card>
                                    ) : null
                                }
                            />
                        )}
                    </>
                )}
                {!beside && !(classic && view === 'liste') ? (
                    <InputWindow
                        open={sheetOpen && selected !== null}
                        onOpenChange={(next) => (next ? undefined : close())}
                        title="Gespräch planen"
                        size="lg"
                    >
                        {form}
                    </InputWindow>
                ) : null}
                <AlertDialog
                    open={pending !== null}
                    onOpenChange={(next) => (next ? null : setPending(null))}
                    title="Änderungen verwerfen?"
                    description="Die Eingaben sind noch nicht gespeichert."
                    confirmLabel="Verwerfen"
                    cancelLabel="Weiter bearbeiten"
                    tone="destructive"
                    onConfirm={() => {
                        pending?.();
                        setPending(null);
                    }}
                />
            </div>
            <PrintList class={klass} students={students} />
        </TransitionLayout>
    );
}

/** Wie viele Gespräche stehen, dazu Bestätigung an alle und Druck */
function Progress({
    students,
    parents,
    withoutLetter,
}: {
    students: PlanningStudent[];
    parents: boolean;
    withoutLetter: boolean;
}) {
    const [confirming, setConfirming] = useState(false);
    const [asking, setAsking] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const planned = students.filter((s) => s.date !== null).length;
    const openCount = students.filter(isOpen).length;
    const waived = students.length - planned - openCount;
    // offene bzw. geänderte Bestätigungen an Personen mit bestätigter Adresse
    const toConfirm = students.filter(
        (s) =>
            s.mailable > 0 &&
            (s.confirmation === 'open' || s.confirmation === 'changed'),
    ).length;

    return (
        <Card className="p-4">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                <p className="font-semibold sm:text-lg">
                    {planned} von {students.length} Gesprächen geplant
                </p>
                {/* Schmuck, die Zahlen stehen als Text daneben */}
                <div aria-hidden className="flex h-2.5 min-w-40 flex-1 gap-1">
                    {students.map((s, i) => (
                        <span
                            key={s.id}
                            className={cn(
                                'flex-1 rounded-full',
                                i < planned ? 'bg-primary-mark' : 'bg-muted',
                            )}
                        />
                    ))}
                </div>
                <p className="text-sm">
                    {openCount} offen
                    {waived > 0 ? `, ${waived} mit Verzicht` : ''}
                </p>
                <ButtonRow className="max-sm:flex-col sm:ml-auto sm:w-fit">
                    {parents ? (
                        <Button
                            disabled={toConfirm === 0}
                            loading={confirming}
                            icon={<Send aria-hidden className="size-4" />}
                            onClick={() => setAsking(true)}
                        >
                            {toConfirm === 0
                                ? 'Keine Bestätigung offen'
                                : `Bestätigung senden (${kinder(toConfirm)})`}
                        </Button>
                    ) : null}
                    <Button
                        variant="outline"
                        icon={<Printer aria-hidden className="size-4" />}
                        onClick={() => window.print()}
                    >
                        Terminliste drucken
                    </Button>
                </ButtonRow>
                {errors.confirm ? (
                    <Alert variant="destructive" announce className="w-full">
                        {errors.confirm}
                    </Alert>
                ) : null}
            </div>
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title="Bestätigungen senden?"
                description={`Die Eltern von ${kindern(toConfirm)} erhalten eine E-Mail mit dem Termin. Wer den aktuellen Termin schon bestätigt erhalten hat, erhält keine weitere.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    setAsking(false);
                    router.post(
                        '/uebertritt/gespraeche-bestaetigen',
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setConfirming(true),
                            onFinish: () => setConfirming(false),
                        },
                    );
                }}
            >
                <MailPreview
                    mails={letterVariants('eltern-termin', true, withoutLetter)}
                />
            </AlertDialog>
        </Card>
    );
}

function Intro({ parents }: { parents: boolean }) {
    return (
        <p>
            {parents
                ? 'Freie Terminfenster legen Sie unter «Terminfenster» an, Einladungen und Briefe an die Eltern unter «Elterninfo». «Bestätigung senden» schickt jeder Person mit bestätigter Adresse den Termin mit Ort und Kalenderdatei, erneut nur bei geändertem Termin.'
                : 'Die Eltern laden Sie selbst ein; die Registry sendet ihnen keine Nachricht.'}
        </p>
    );
}

function Options({
    keepPlace,
    onKeepPlace,
    autoNext,
    onAutoNext,
}: {
    keepPlace: boolean;
    onKeepPlace: (on: boolean) => void;
    autoNext: boolean;
    onAutoNext: (on: boolean) => void;
}) {
    return (
        <div className="flex flex-col gap-2 text-sm">
            <Checkbox
                label="Ort und Dauer für weitere Gespräche übernehmen"
                checked={keepPlace}
                onChange={(e) => onKeepPlace(e.target.checked)}
            />
            <Checkbox
                label="Nach dem Speichern zum nächsten offenen Kind"
                checked={autoNext}
                onChange={(e) => onAutoNext(e.target.checked)}
            />
        </div>
    );
}

function Filters({
    students,
    filter,
    onFilter,
}: {
    students: PlanningStudent[];
    filter: PlanningFilter;
    onFilter: (filter: PlanningFilter) => void;
}) {
    return (
        <div
            role="group"
            aria-label="Gespräche filtern"
            className="flex flex-wrap gap-2"
        >
            {(Object.keys(FILTERS) as PlanningFilter[]).map((key) => (
                <Button
                    key={key}
                    variant={key === filter ? 'default' : 'outline'}
                    aria-pressed={key === filter}
                    onClick={() => onFilter(key)}
                >
                    {FILTERS[key]}{' '}
                    <span className="tabular-nums">
                        {students.filter(FILTER_TESTS[key]).length}
                    </span>
                </Button>
            ))}
        </div>
    );
}

/** Stand des Termins und des Versands, immer mit Symbol und Text */
function States({ student }: { student: PlanningStudent }) {
    const mail = mailState(student);
    const letters = student.date === null ? 0 : student.letters;

    return (
        <span className="flex flex-wrap gap-1.5">
            {student.date ? (
                <StateBadge tone="green" icon={<CalendarCheck2 />}>
                    {student.booked_online ? 'Von Eltern gebucht' : 'Geplant'}
                </StateBadge>
            ) : student.waived ? (
                <StateBadge tone="yellow" icon={<CircleSlash />}>
                    Eltern verzichten
                </StateBadge>
            ) : (
                <StateBadge tone="gray" icon={<Circle />}>
                    Offen
                </StateBadge>
            )}
            {student.waiver_open.length > 0 ? (
                <StateBadge tone="yellow" icon={<CircleSlash />}>
                    Verzicht klären
                </StateBadge>
            ) : student.waiver_lifted ? (
                <StateBadge tone="yellow" icon={<CircleSlash />}>
                    Verzicht aufgehoben
                </StateBadge>
            ) : null}
            {student.conflicts.length > 0 ? (
                <StateBadge tone="red" icon={<TriangleAlert />}>
                    <span title={student.conflicts.join('. ')}>
                        Überschneidung
                        <span className="sr-only">
                            : {student.conflicts.join('. ')}
                        </span>
                    </span>
                </StateBadge>
            ) : null}
            {mail ? (
                <StateBadge
                    tone={mail.tone}
                    icon={mail.tone === 'green' ? <MailCheck /> : <Send />}
                >
                    {mail.label}
                </StateBadge>
            ) : null}
            {letters > 0 ? (
                <StateBadge tone="yellow" icon={<Mail />}>
                    {letters === 1 ? 'Brief nötig' : `${letters} Briefe nötig`}
                </StateBadge>
            ) : null}
        </span>
    );
}

function StudentList({
    students,
    selectedId,
    onSelect,
}: {
    students: PlanningStudent[];
    selectedId: string | null;
    onSelect: (student: PlanningStudent) => void;
}) {
    return (
        <ul className="@container flex flex-col divide-y divide-border border-y border-border">
            {students.map((s) => (
                <li
                    key={s.id}
                    aria-current={s.id === selectedId ? 'true' : undefined}
                    className={cn(
                        'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 px-2 py-2 @xl:grid-cols-[minmax(0,1fr)_12rem_9.5rem_8rem] @4xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.2fr)_minmax(0,1.6fr)_8rem]',
                        s.id === selectedId && 'bg-primary/10',
                    )}
                >
                    <span className="flex min-w-0 items-center gap-3 font-medium">
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-secondary-foreground @xl:hidden @3xl:flex',
                                s.id === selectedId
                                    ? 'bg-card'
                                    : 'bg-secondary',
                            )}
                        >
                            {s.given_name.charAt(0)}
                            {s.family_name.charAt(0)}
                        </span>
                        <span className="wrap-anywhere">{nameOf(s)}</span>
                    </span>
                    <span className="order-3 col-span-full text-sm @xl:order-none @xl:col-span-1">
                        {s.date && s.time ? (
                            <>
                                <span className="block tabular-nums">
                                    {formatDate(s.date)} ·{' '}
                                    <span className="whitespace-nowrap">
                                        {timeRange({
                                            date: s.date,
                                            time: s.time,
                                            duration: s.duration,
                                        })}
                                    </span>
                                </span>
                                <span className="block wrap-anywhere text-muted-foreground">
                                    {s.place ?? 'Ort fehlt'}
                                </span>
                            </>
                        ) : (
                            <span className="hidden text-muted-foreground @xl:inline">
                                Kein Termin
                            </span>
                        )}
                    </span>
                    <span className="order-4 col-span-full @xl:order-none @xl:col-span-1">
                        <States student={s} />
                    </span>
                    <Button
                        variant="ghost"
                        className="w-full justify-start"
                        id={rowId(s.id)}
                        aria-label={`${actionOf(s)}: ${nameOf(s)}`}
                        icon={<ActionIcon student={s} />}
                        onClick={() => onSelect(s)}
                    >
                        {actionOf(s)}
                    </Button>
                </li>
            ))}
        </ul>
    );
}

const actionOf = (s: PlanningStudent): string =>
    s.locked ? 'Ansehen' : s.date ? 'Bearbeiten' : 'Planen';

function ActionIcon({ student }: { student: PlanningStudent }) {
    const Icon = student.locked ? Eye : student.date ? Pencil : CalendarPlus;

    return <Icon aria-hidden className="size-4" />;
}

/** «Klassisch»: Eintrag je Kind mit eigenem Formular, wie in der Ursprungsfassung */
function ClassicEntry({
    student,
    ...form
}: Omit<ComponentProps<typeof AppointmentForm>, 'inline'>): ReactNode {
    return (
        <li
            aria-labelledby={cardId(student)}
            className="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h3
                    id={cardId(student)}
                    tabIndex={-1}
                    className={cn(
                        'scroll-mt-24 rounded-sm text-lg font-semibold',
                        FOCUS_RING,
                    )}
                >
                    {nameOf(student)}
                </h3>
                <States student={student} />
                {form.parents && student.letters > 0 ? (
                    <TextLink href="/uebertritt/eltern" className="text-sm">
                        Zur Elterninfo
                    </TextLink>
                ) : null}
            </div>
            <AppointmentForm inline student={student} {...form} />
        </li>
    );
}

/** Druck: nur Name, Termin, Dauer und Ort (Auflage 1878) */
function PrintList({
    class: klass,
    students,
}: Pick<Props, 'class' | 'students'>) {
    return (
        <div data-print="only">
            <Table scrollLabel="Terminliste">
                <TableCaption>{`Zuteilungsgespräche der Klasse ${klass.name}`}</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">Name</TableHead>
                        <TableHead scope="col">Vorname</TableHead>
                        <TableHead scope="col">Termin</TableHead>
                        <TableHead scope="col">Dauer</TableHead>
                        <TableHead scope="col">Ort</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {students.length === 0 ? (
                        <TableEmpty colSpan={5}>Keine Kinder.</TableEmpty>
                    ) : (
                        students.map((s) => (
                            <TableRow key={s.id}>
                                <TableCell>{s.family_name}</TableCell>
                                <TableCell>{s.given_name}</TableCell>
                                <TableCell>{when(s)}</TableCell>
                                <TableCell>
                                    {s.date ? `${s.duration} Min.` : '–'}
                                </TableCell>
                                <TableCell>{s.place ?? '–'}</TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </div>
    );
}
