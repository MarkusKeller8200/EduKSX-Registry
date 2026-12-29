import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Card,
    IconButton,
    NativeSelect,
    TableCell,
    TableRow,
    ToggleGroup,
    VALUE_COLOR_CLASSES,
    buttonClasses,
    cn,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    CalendarDays,
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    LayoutGrid,
    List,
    LockKeyhole,
    MapPin,
    MessageCircle,
    Presentation,
    ShieldCheck,
    TriangleAlert,
    User,
} from '@eduksx/ui/lucide';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ButtonRow } from '@/components/button-row';
import {
    CategoryBadge,
    CategoryIcon,
    CategoryLegend,
} from '@/components/category-badge';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { ConversationSheet } from '@/components/conversation-sheet';
import { MonthGrid, MonthNav, monthTitle } from '@/components/month-calendar';
import type { Holiday } from '@/components/month-calendar';
import { OverviewLayout } from '@/components/overview-layout';
import type { OverviewRound } from '@/components/overview-layout';
import { PictureHero } from '@/components/picture-hero';
import { ScheduleDetailSheet } from '@/components/schedule-detail-sheet';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import { ScheduleSubscription } from '@/components/schedule-subscription';
import type { Subscription } from '@/components/schedule-subscription';
import { TeacherSchedulePrint } from '@/components/teacher-schedule-print';
import { TextButton } from '@/components/text-button';
import { WeekGrid } from '@/components/week-grid';
import { YearOverview } from '@/components/year-overview';
import { useShownMonth } from '@/hooks/use-season';
import { isoWeek, minutesOf, mondayOf, today as todayOf } from '@/lib/day-time';
import { FOCUS_RING } from '@/lib/focus';
import { addDays } from '@/lib/ics-busy';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';
import {
    CATEGORIES,
    endDate,
    inCategory,
    inMonth,
    scheduleItems,
    startMonth,
    weekday,
} from '@/lib/schedule-items';
import type { ScheduleCategory, ScheduleItem } from '@/lib/schedule-items';
import {
    STATUS,
    dayItems,
    isConversation,
    readPresentation,
    slotLabel,
    timeRange,
    writePresentation,
} from '@/lib/teacher-calendar';
import type { Conversation, FreeSlot } from '@/lib/teacher-calendar';
import { formatDate } from '@/types/shared';

type View = 'month' | 'week' | 'list' | 'year';

/** Ein Eintrag der Liste: Termin des Terminplans, Gespräch oder freies Fenster. */
type Row = ScheduleItem | Conversation | FreeSlot;

const isTimed = (row: Row): row is Conversation | FreeSlot => 'time' in row;

const lastDay = (row: Row): string => (isTimed(row) ? row.date : endDate(row));

/** So viele Tage im Voraus gilt die Woche als Standardansicht, sobald darin Gespräche oder Fenster liegen. */
const SOON_DAYS = 14;

type Props = {
    round: OverviewRound;
    class: { name: string; school: string };
    /** Elternzugang eingeschaltet: freie Fenster und Stand der Bestätigung */
    parents: boolean;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    sheet: ScheduleSheetHead;
    conversations: Conversation[];
    slots: FreeSlot[];
    /** Kalenderabo (#677) */
    subscription: Subscription;
};

/**
 * Terminplan der Klassenlehrperson (#676): Übertrittskalender mit den Terminen der Einschulung, den Gesprächen der eigenen
 * Klasse und den freien Fenstern, als Monat, Woche, Liste und Jahr. Alles kommt aus denselben Daten wie «Terminfenster»
 * und «Gespräche planen». Monat und Jahr nennen nie Namen. Im Stil «Klassisch» steht die Liste als Tabelle darunter.
 */
export default function TeacherSchedule({
    round,
    class: klass,
    parents,
    entries,
    holidays,
    sheet,
    conversations,
    slots,
    subscription,
}: Props) {
    const classic = useStil() === 'klassisch';
    const today = todayOf();
    const [start] = useState(() => {
        const next = [...conversations, ...slots]
            .map((e) => e.date)
            .filter((d) => d >= today && d <= addDays(today, SOON_DAYS))
            .sort()[0];
        const month = startMonth(entries, today);

        return {
            view: (next ? 'week' : 'month') as View,
            day: next ?? (today.startsWith(month) ? today : `${month}-01`),
        };
    });
    // ein Tag bestimmt Monat, Woche und Jahr, darum bleibt die Stelle beim Wechsel der Ansicht
    const [day, setDay] = useState(start.day);
    const [chosenView, setView] = useState<View>(start.view);
    const view = classic && chosenView === 'list' ? 'month' : chosenView;
    const [all, setAll] = useState(false);
    const [category, setCategory] = useState<ScheduleCategory | ''>('');
    const [presentation, setPresentation] = useState(readPresentation);
    // die geschlossene Detailansicht bleibt im DOM, damit der Fokus zurückgeht; `n` baut sie je Öffnen neu auf
    const [detail, setDetail] = useState({ key: '', open: false, n: 0 });
    const heading = useRef<HTMLDivElement>(null);
    const month = day.slice(0, 7);
    const monday = mondayOf(day);
    useShownMonth(month);

    const wanted = (kind: ScheduleCategory, conflicts: string[]) =>
        category === '' ||
        category === kind ||
        (category === 'kollision' && conflicts.length > 0);
    const talks = conversations.filter((c) => wanted('gespraech', c.conflicts));
    const free = slots.filter((s) => wanted('fenster', s.conflicts));
    const planned = scheduleItems(entries, holidays)
        .map((i) =>
            i.category === 'ferien'
                ? { ...i, category: 'schulferien' as const }
                : i,
        )
        .filter((i) => category === '' || inCategory(i, category));
    const items = [...planned, ...dayItems(talks, free)].sort((a, b) =>
        a.date.localeCompare(b.date),
    );
    const rows: Row[] = [...planned, ...talks, ...free].sort(
        (a, b) =>
            a.date.localeCompare(b.date) ||
            (isTimed(a) ? a.time : '').localeCompare(isTimed(b) ? b.time : ''),
    );
    const categories = (
        [
            'termin',
            'frist',
            'zeitraum',
            'gespraech',
            'fenster',
            'schulferien',
            'kollision',
        ] as ScheduleCategory[]
    ).filter((c) => c !== 'fenster' || parents);
    const conflicts = conversations.filter((c) => c.conflicts.length > 0);
    const selected =
        [...conversations, ...slots].find((e) => e.key === detail.key) ??
        planned.find((i) => i.key === detail.key);

    const show = (key: string) =>
        setDetail((d) => ({ key, open: true, n: d.n + 1 }));
    const close = () => setDetail((d) => ({ ...d, open: false }));
    const openWeek = (date: string) => {
        setDay(date);
        setView('week');
    };
    /** Sammeleintrag eines Tages: genau ein Gespräch oder Fenster direkt öffnen, sonst die Woche */
    const select = (item: ScheduleItem) => {
        if (!item.key.startsWith('tag-')) {
            show(item.key);

            return;
        }
        const found = (
            item.category === 'fenster' ? free : (talks as Row[])
        ).filter((e) => e.date === item.date);
        if (found.length === 1) {
            show(found[0].key);
        } else {
            openWeek(item.date);
        }
    };
    const present = (on: boolean) => {
        writePresentation(on);
        setPresentation(on);
    };

    const inWeek = rows.filter(
        (r) => r.date <= addDays(monday, 6) && lastDay(r) >= monday,
    );
    const list = (found: Row[], empty: string) => (
        <DayList
            rows={found}
            empty={empty}
            presentation={presentation}
            onSelect={(row) => show(row.key)}
        />
    );

    return (
        <OverviewLayout area="teacher">
            <Head title="Terminplan" />
            <PictureHero
                eyebrow={round.name}
                title={`Terminplan · Klasse ${klass.name}`}
                page="teacher_schedule"
                badges={
                    <Badge variant="outline" className="gap-1.5">
                        <LockKeyhole aria-hidden className="size-3.5" />
                        Nur Klasse {klass.name}
                    </Badge>
                }
                action={
                    <Button
                        variant="outline"
                        aria-pressed={presentation}
                        title="Blendet Namen, Orte und Bestätigungen aus"
                        icon={<Presentation aria-hidden className="size-4" />}
                        onClick={() => present(!presentation)}
                    >
                        Präsentation
                    </Button>
                }
            />
            {presentation ? (
                <Alert variant="info" title="Präsentationsmodus">
                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                        <p>
                            Namen, Orte und Bestätigungen sind ausgeblendet. Nur
                            Anzeige, kein Zugriffsschutz: Vor dem Teilen des
                            Bildschirms einschalten. Gilt nur auf dieser Seite.
                        </p>
                        <TextButton onClick={() => present(false)}>
                            Beenden
                        </TextButton>
                    </div>
                </Alert>
            ) : null}

            <div
                className={cn(
                    'flex flex-wrap items-center gap-3',
                    !classic &&
                        'rounded-xl border border-border bg-card p-3 text-card-foreground',
                )}
            >
                <ToggleGroup<View>
                    label="Ansicht des Terminplans"
                    value={view}
                    onChange={setView}
                    className="w-fit"
                    options={[
                        {
                            value: 'month' as const,
                            label: 'Monat',
                            icon: <CalendarDays />,
                        },
                        {
                            value: 'week' as const,
                            label: 'Woche',
                            icon: <CalendarRange />,
                        },
                        {
                            value: 'list' as const,
                            label: 'Liste',
                            icon: <List />,
                        },
                        {
                            value: 'year' as const,
                            label: 'Jahr',
                            icon: <LayoutGrid />,
                        },
                    ].filter((o) => !classic || o.value !== 'list')}
                />
                <div className="w-full sm:w-56">
                    <NativeSelect
                        aria-label="Kategorie"
                        value={category}
                        onChange={(e) =>
                            setCategory(e.target.value as typeof category)
                        }
                    >
                        <option value="">Alle Kategorien</option>
                        {categories.map((c) => (
                            <option key={c} value={c}>
                                {CATEGORIES[c].filter}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                <ButtonRow className="sm:ml-auto">
                    <ScheduleSubscription
                        subscription={subscription}
                        url="/uebertritt/terminplan/abo"
                        owner="Sie gehört zu Ihrem Zugang: Wer sie kennt, sieht den Terminplan und wann Gespräche stattfinden."
                    >
                        Gespräche stehen dort nur als «Übertrittsgespräch» mit
                        der Uhrzeit, ohne Namen und Ort. Vergangene Gespräche
                        und freie Fenster sind nicht dabei. Teilen Sie den
                        Kalender nicht mit anderen.
                    </ScheduleSubscription>
                    <TeacherSchedulePrint
                        head={sheet}
                        className={klass.name}
                        entries={entries}
                        holidays={holidays}
                        conversations={conversations}
                        presentation={presentation}
                    />
                    <Link
                        href="/uebertritt/gespraeche"
                        className={buttonClasses({})}
                    >
                        <MessageCircle aria-hidden className="size-4" />
                        Gespräche planen
                    </Link>
                </ButtonRow>
            </div>

            <Card
                className={cn(
                    'flex flex-col gap-4 p-4',
                    classic ? 'rounded-lg shadow-none' : 'sm:p-5',
                )}
            >
                <div
                    ref={heading}
                    tabIndex={-1}
                    className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 outline-none"
                >
                    {view === 'week' ? (
                        <WeekNav
                            monday={monday}
                            onChange={setDay}
                            today={today}
                        />
                    ) : view === 'list' && all ? (
                        <h2 className="font-title text-xl font-bold sm:text-2xl">
                            Alle Einträge
                        </h2>
                    ) : (
                        <MonthNav
                            month={month}
                            today={today}
                            onChange={(m) =>
                                setDay(today.startsWith(m) ? today : `${m}-01`)
                            }
                            year={view === 'year'}
                        />
                    )}
                    {view === 'list' ? (
                        <Button variant="outline" onClick={() => setAll(!all)}>
                            {all ? 'Nach Monat zeigen' : 'Alle Monate zeigen'}
                        </Button>
                    ) : (
                        <CategoryLegend categories={categories} />
                    )}
                </div>
                {conflicts.length > 0 ? (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-value-rose-border bg-value-rose-soft px-4 py-2 text-value-rose-foreground">
                        <TriangleAlert aria-hidden className="size-5" />
                        <p className="min-w-0 flex-1 basis-60">
                            {`Bitte prüfen: ${conflicts.length === 1 ? '1 Gespräch' : `${conflicts.length} Gespräche`} mit Überschneidung oder an einem freien Tag.`}
                        </p>
                        <TextButton
                            onClick={() => {
                                setCategory('');
                                openWeek(conflicts[0].date);
                            }}
                        >
                            {conflicts.length === 1
                                ? 'Anzeigen'
                                : 'Erstes anzeigen'}
                        </TextButton>
                    </div>
                ) : null}

                {view === 'year' ? (
                    <YearOverview
                        year={month.slice(0, 4)}
                        today={today}
                        items={items}
                        onOpen={(m) => {
                            setDay(today.startsWith(m) ? today : `${m}-01`);
                            setView('month');
                        }}
                    />
                ) : view === 'list' ? (
                    list(
                        all ? rows : rows.filter((r) => rowInMonth(r, month)),
                        all
                            ? 'Keine Einträge in dieser Auswahl.'
                            : `Keine Einträge im ${monthTitle(month)}.`,
                    )
                ) : (
                    <>
                        <div className="hidden md:block">
                            {view === 'week' ? (
                                <Week
                                    monday={monday}
                                    today={today}
                                    rows={inWeek}
                                    presentation={presentation}
                                    onSelect={(row) => show(row.key)}
                                />
                            ) : (
                                <MonthGrid
                                    month={month}
                                    today={today}
                                    items={items}
                                    onSelect={select}
                                />
                            )}
                        </div>
                        {/* schmal: Die Raster haben keinen Platz, die Liste zeigt dasselbe */}
                        <div className="md:hidden">
                            {view === 'week'
                                ? list(
                                      inWeek,
                                      'Keine Einträge in dieser Woche.',
                                  )
                                : list(
                                      rows.filter((r) => rowInMonth(r, month)),
                                      `Keine Einträge im ${monthTitle(month)}.`,
                                  )}
                        </div>
                    </>
                )}

                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 rounded-lg bg-muted/60 px-4 py-2">
                    <p className="flex items-center gap-2">
                        <ShieldCheck aria-hidden className="size-5" />
                        Nur Gespräche der Klasse {klass.name}.
                    </p>
                    {parents ? (
                        <Link
                            href="/uebertritt/terminfenster"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Terminfenster verwalten
                            <ArrowRight aria-hidden className="size-4" />
                        </Link>
                    ) : null}
                </div>
            </Card>

            {classic ? (
                <RowTable
                    rows={rows}
                    presentation={presentation}
                    onSelect={(row) => show(row.key)}
                />
            ) : null}

            {selected === undefined ? null : isTimed(selected) ? (
                <ConversationSheet
                    key={`gespraech-${detail.n}`}
                    entry={selected}
                    presentation={presentation}
                    parents={parents}
                    open={detail.open}
                    onClose={close}
                    onMoved={setDay}
                    onCancelled={() => {
                        close();
                        // den Eintrag gibt es nicht mehr, der Fokus geht an den Kalender
                        setTimeout(() => heading.current?.focus());
                    }}
                />
            ) : (
                <ScheduleDetailSheet
                    key={`termin-${detail.n}`}
                    item={selected}
                    open={detail.open}
                    onClose={close}
                />
            )}
        </OverviewLayout>
    );
}

const rowInMonth = (row: Row, month: string): boolean =>
    isTimed(row) ? row.date.startsWith(month) : inMonth(row, month);

function WeekNav({
    monday,
    today,
    onChange,
}: {
    monday: string;
    today: string;
    onChange: (day: string) => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <IconButton
                label="Vorige Woche"
                variant="outline"
                size="icon"
                icon={<ChevronLeft />}
                // der Donnerstag bestimmt Monat und Kalenderwoche
                onClick={() => onChange(addDays(monday, -4))}
            />
            <h2
                aria-live="polite"
                className="min-w-44 text-center font-title text-xl font-bold sm:min-w-60 sm:text-2xl"
            >
                {formatDate(monday).slice(0, 6)}–
                {formatDate(addDays(monday, 6))}
                <span className="ml-2 text-base font-normal whitespace-nowrap text-muted-foreground">
                    KW {isoWeek(monday)}
                </span>
            </h2>
            <IconButton
                label="Nächste Woche"
                variant="outline"
                size="icon"
                icon={<ChevronRight />}
                onClick={() => onChange(addDays(monday, 10))}
            />
            <Button
                variant="outline"
                aria-label="Heute, aktuelle Woche zeigen"
                onClick={() => onChange(today)}
            >
                Heute
            </Button>
        </div>
    );
}

/** Bezeichnung eines Eintrags; im Präsentationsmodus heisst jedes Gespräch gleich (Auflage 1817). */
function rowLabel(row: Row, presentation: boolean): string {
    if (!isTimed(row)) {
        return row.label;
    }

    return !isConversation(row)
        ? slotLabel(row)
        : presentation
          ? 'Gespräch'
          : row.name;
}

const rowCategory = (row: Row): ScheduleCategory =>
    !isTimed(row)
        ? row.category
        : row.conflicts.length > 0
          ? 'kollision'
          : isConversation(row)
            ? 'gespraech'
            : 'fenster';

function Week({
    monday,
    today,
    rows,
    presentation,
    onSelect,
}: {
    monday: string;
    today: string;
    rows: Row[];
    presentation: boolean;
    onSelect: (row: Row) => void;
}) {
    const look = (row: Row) =>
        VALUE_COLOR_CLASSES[CATEGORIES[rowCategory(row)].color].badge;

    return (
        <WeekGrid
            monday={monday}
            today={today}
            label={`Kalender der Woche vom ${formatDate(monday)}`}
            allDay={rows
                .filter((r): r is ScheduleItem => !isTimed(r))
                .map((item) => ({
                    key: item.key,
                    date: item.date,
                    until: item.until,
                    label: `${item.label}, ${formatRange(item.date, item.until)}, ${CATEGORIES[item.category].label}`,
                    className: look(item),
                    content: (
                        <>
                            <CategoryIcon
                                category={item.category}
                                className="mt-0.5"
                            />
                            <span className="min-w-0 wrap-anywhere">
                                {item.label}
                            </span>
                        </>
                    ),
                    onSelect: () => onSelect(item),
                }))}
            entries={rows.filter(isTimed).map((row) => {
                const label = rowLabel(row, presentation);
                const place = presentation ? null : row.place;

                return {
                    key: row.key,
                    date: row.date,
                    start: minutesOf(row.time),
                    duration: row.duration,
                    label: [
                        `${weekday(row.date)}, ${formatDate(row.date)}`,
                        `${timeRange(row)} ${label}`,
                        place,
                        ...row.conflicts,
                    ]
                        .filter(Boolean)
                        .join(', '),
                    className: cn(
                        look(row),
                        !isConversation(row) &&
                            !row.released &&
                            'border-dashed',
                    ),
                    content: (
                        <>
                            <span className="flex max-w-full items-center gap-1 font-semibold">
                                <CategoryIcon
                                    category={rowCategory(row)}
                                    className="size-3"
                                />
                                <span className="truncate">
                                    {row.duration < 30
                                        ? `${row.time} ${label}`
                                        : row.conflicts.length > 0
                                          ? // nebeneinander ist nur Platz für den Beginn
                                            row.time
                                          : timeRange(row)}
                                </span>
                            </span>
                            {row.duration < 30 ? null : (
                                <span className="max-w-full truncate">
                                    {label}
                                </span>
                            )}
                            {row.duration >= 45 && place ? (
                                <span className="max-w-full truncate">
                                    {place}
                                </span>
                            ) : null}
                        </>
                    ),
                    onSelect: () => onSelect(row),
                };
            })}
        />
    );
}

/** Liste nach Tagen; ein Zeitraum steht an seinem ersten Tag. */
function DayList({
    rows,
    empty,
    presentation,
    onSelect,
}: {
    rows: Row[];
    empty: string;
    presentation: boolean;
    onSelect: (row: Row) => void;
}) {
    if (rows.length === 0) {
        return <p className="py-2">{empty}</p>;
    }

    return [...new Set(rows.map((r) => r.date))].map((date) => (
        <section key={date} aria-labelledby={`tag-${date}`}>
            <h3
                id={`tag-${date}`}
                className="flex items-center gap-2 rounded-lg bg-primary/10 px-3 py-2 font-title font-bold"
            >
                <CalendarDays aria-hidden className="size-5" />
                {weekday(date)}, {formatDate(date)}
            </h3>
            <ul className="divide-y divide-border">
                {rows
                    .filter((r) => r.date === date)
                    .map((row) => (
                        <li
                            key={row.key}
                            className="relative grid grid-cols-[1fr_1.25rem] items-center gap-x-6 gap-y-1 px-3 py-3 hover:bg-muted/60 lg:grid-cols-[9rem_minmax(0,1fr)_minmax(0,14rem)_14rem_1.25rem]"
                        >
                            <span className="font-semibold tabular-nums max-lg:col-start-1">
                                {isTimed(row)
                                    ? timeRange(row)
                                    : row.until === null
                                      ? 'Ganzer Tag'
                                      : `bis ${formatDate(row.until)}`}
                            </span>
                            <span className="flex min-w-0 items-center gap-2 max-lg:col-start-1">
                                {isTimed(row) && isConversation(row) ? (
                                    <User
                                        aria-hidden
                                        className="size-4 shrink-0"
                                    />
                                ) : null}
                                {/* der Knopf füllt die ganze Zeile */}
                                <button
                                    type="button"
                                    onClick={() => onSelect(row)}
                                    className={cn(
                                        'min-w-0 cursor-pointer text-left font-semibold wrap-anywhere after:absolute after:inset-0',
                                        FOCUS_RING,
                                    )}
                                >
                                    {rowLabel(row, presentation)}
                                </button>
                            </span>
                            <span className="flex min-w-0 items-center gap-2 max-lg:col-start-1 max-lg:empty:hidden">
                                <Place row={row} presentation={presentation} />
                            </span>
                            <span className="flex flex-wrap gap-2 max-lg:col-start-1">
                                <State row={row} presentation={presentation} />
                            </span>
                            <ChevronRight
                                aria-hidden
                                className="size-5 max-lg:col-start-2 max-lg:row-span-4 max-lg:row-start-1"
                            />
                        </li>
                    ))}
            </ul>
        </section>
    ));
}

function Place({
    row,
    presentation,
}: {
    row: Row;
    presentation: boolean;
}): ReactNode {
    return isTimed(row) && row.place && !presentation ? (
        <>
            <MapPin aria-hidden className="size-4 shrink-0" />
            <span className="min-w-0 wrap-anywhere">{row.place}</span>
        </>
    ) : null;
}

/** Kategorie, beim Gespräch der Stand der Bestätigung; eine Kollision steht immer dabei. */
function State({ row, presentation }: { row: Row; presentation: boolean }) {
    const status =
        isTimed(row) && isConversation(row) && !presentation
            ? row.status
            : null;

    return (
        <>
            {status === null ? (
                <CategoryBadge
                    category={
                        isTimed(row)
                            ? isConversation(row)
                                ? 'gespraech'
                                : 'fenster'
                            : row.category
                    }
                />
            ) : (
                <Badge variant={STATUS[status].variant}>
                    {STATUS[status].label}
                </Badge>
            )}
            {isTimed(row) && row.conflicts.length > 0 ? (
                <CategoryBadge category="kollision" />
            ) : null}
        </>
    );
}

/** Stil «Klassisch»: alle Einträge als Tabelle unter dem Kalender. */
function RowTable({
    rows,
    presentation,
    onSelect,
}: {
    rows: Row[];
    presentation: boolean;
    onSelect: (row: Row) => void;
}) {
    return (
        <ClassicTable
            title="Alle Einträge"
            empty="Keine Einträge in dieser Auswahl."
            columns={[
                { label: 'Datum', width: 'w-52' },
                { label: 'Zeit', width: 'w-32' },
                { label: 'Eintrag' },
                { label: 'Ort', width: 'w-44' },
                { label: 'Stand', width: 'w-56' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
            ]}
        >
            {rows.map((row) => {
                const label = rowLabel(row, presentation);

                return (
                    <TableRow key={row.key}>
                        <TableCell className="whitespace-nowrap">
                            {formatRange(
                                row.date,
                                isTimed(row) ? null : row.until,
                            )}
                        </TableCell>
                        <TableCell className="whitespace-nowrap">
                            {isTimed(row) ? timeRange(row) : ''}
                        </TableCell>
                        <TableCell>{label}</TableCell>
                        <TableCell>
                            {isTimed(row) && !presentation ? row.place : ''}
                        </TableCell>
                        <TableCell>
                            <span className="flex flex-wrap gap-2">
                                <State row={row} presentation={presentation} />
                            </span>
                        </TableCell>
                        <TableCell>
                            <ClassicActions
                                id={row.key}
                                name={`${label}, ${formatDate(row.date)}`}
                                columns={1}
                                items={[
                                    {
                                        label: 'Ansehen …',
                                        blocked: null,
                                        run: () => onSelect(row),
                                    },
                                ]}
                            />
                        </TableCell>
                    </TableRow>
                );
            })}
        </ClassicTable>
    );
}
