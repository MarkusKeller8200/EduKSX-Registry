import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Button,
    Card,
    NativeSelect,
    TableCell,
    TableRow,
    ToggleGroup,
    buttonClasses,
    cn,
    todayIso,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { CalendarDays, LayoutGrid, List, Pencil } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import { CategoryBadge, CategoryLegend } from '@/components/category-badge';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { MonthGrid, MonthNav, monthTitle } from '@/components/month-calendar';
import type { Holiday } from '@/components/month-calendar';
import { OverviewLayout } from '@/components/overview-layout';
import type { OverviewArea, OverviewRound } from '@/components/overview-layout';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { ScheduleChecks } from '@/components/schedule-checks';
import { ScheduleDetailSheet } from '@/components/schedule-detail-sheet';
import { ScheduleEntrySheet } from '@/components/schedule-entry-sheet';
import SchedulePrint from '@/components/schedule-print';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import { ScheduleSubscription } from '@/components/schedule-subscription';
import type { Subscription } from '@/components/schedule-subscription';
import { YearOverview } from '@/components/year-overview';
import { useShownMonth } from '@/hooks/use-season';
import { FOCUS_RING } from '@/lib/focus';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';
import {
    CATEGORIES,
    OFFICE_CATEGORIES,
    endDate,
    inCategory,
    inMonth,
    scheduleItems,
    startMonth,
} from '@/lib/schedule-items';
import type {
    ScheduleCategory,
    ScheduleCheck,
    ScheduleItem,
    ScheduleStep,
} from '@/lib/schedule-items';

const URLS = {
    sek: '/verwaltung/terminplan',
    primary: '/primar/terminplan',
};

type View = 'month' | 'list' | 'year';

type Editing = {
    lock_version: number;
    dates: Record<string, string | null>;
    notes: Record<string, string>;
};

type ScheduleProps = {
    /** die Klassenlehrperson hat eine eigene Seite (#676) */
    area: Exclude<OverviewArea, 'teacher'>;
    rounds: OverviewRound[];
    round: OverviewRound | null;
    entries: ScheduleEntry[];
    holidays: Holiday[];
    sheet: ScheduleSheetHead | null;
    /** interne Hinweise (#573): nur Verwaltung Sek mit dem Recht zum Bearbeiten */
    notes?: boolean;
    edit_url: string | null;
    /** Schritt im Ablauf je Termin, nur Verwaltung Sek */
    steps?: Record<string, ScheduleStep>;
    /** Terminprüfung (#666), nur Verwaltung Sek */
    checks?: ScheduleCheck[];
    editing?: Editing | null;
    /** Kalenderabo (#667), nur Verwaltung Sek */
    subscription?: Subscription | null;
};

/**
 * Überblick › Terminplan (#564, #665): Monat, Liste und Jahr aus denselben Daten wie «Vorbereitung und Planung». Welche
 * Termine erscheinen, bestimmt der Server je Gruppe. Im Stil «Klassisch» stehen Kalender und Tabelle untereinander.
 */
export default function Schedule(props: ScheduleProps) {
    const { area, rounds, round } = props;

    return (
        <OverviewLayout area={area}>
            <Head title="Terminplan" />
            <PictureHero
                eyebrow={round?.name}
                title="Terminplan"
                page={area === 'primary' ? 'primary_schedule' : 'schedule'}
                tools={
                    round !== null && rounds.length > 1 ? (
                        <RoundPicker
                            rounds={rounds.map((r) => ({
                                id: r.id,
                                school_year: r.name,
                            }))}
                            current={round.id}
                            href={(id) => `${URLS[area]}?einschulung=${id}`}
                        />
                    ) : undefined
                }
            />
            {round === null ? (
                <>
                    <Alert variant="info">
                        {area === 'sek'
                            ? 'Es gibt noch keine Einschulung.'
                            : 'Zurzeit gibt es keine Einschulung für Sie.'}
                    </Alert>
                    {/* ein bestehendes Abo lässt sich auch dann beenden */}
                    {props.subscription?.created_at ? (
                        <ButtonRow>
                            <ScheduleSubscription
                                subscription={props.subscription}
                            >
                                Interne Hinweise sind nicht dabei.
                            </ScheduleSubscription>
                        </ButtonRow>
                    ) : null}
                </>
            ) : (
                <Plan key={round.id} {...props} round={round} />
            )}
        </OverviewLayout>
    );
}

function Plan({
    area,
    round,
    entries,
    holidays,
    sheet,
    notes = false,
    edit_url: editUrl,
    steps = {},
    checks = [],
    editing = null,
    subscription = null,
}: ScheduleProps & { round: OverviewRound }) {
    const classic = useStil() === 'klassisch';
    const today = todayIso();
    const [month, setMonth] = useState(() => startMonth(entries, today));
    const [chosenView, setView] = useState<View>('month');
    // «Klassisch»: Die Liste steht immer unter dem Kalender
    const view = classic && chosenView === 'list' ? 'month' : chosenView;
    const [all, setAll] = useState(false);
    const [category, setCategory] = useState<ScheduleCategory | ''>('');
    // geschlossene Detailansichten bleiben im DOM, damit der Fokus an den Knopf zurückgeht; `n` baut sie je Öffnen neu auf
    const [detail, setDetail] = useState({ key: '', open: false, n: 0 });
    const [edit, setEdit] = useState({ key: '', open: false, n: 0 });
    useShownMonth(month);

    const items = scheduleItems(entries, holidays, steps);
    const shown =
        category === '' ? items : items.filter((i) => inCategory(i, category));
    const selected = items.find((i) => i.key === detail.key);
    const show = (key: string) =>
        setDetail((d) => ({ key, open: true, n: d.n + 1 }));
    const open = checks.filter((c) => !c.confirmed);
    const everyMonth = view === 'year' || (view === 'list' && all) || classic;
    const here = everyMonth ? open : open.filter((c) => inMonth(c, month));
    const elsewhere = open.filter((c) => !here.includes(c));
    const categories = OFFICE_CATEGORIES.filter(
        (c) => c !== 'ueberfaellig' || area === 'sek',
    );

    const printing =
        sheet !== null ? (
            <SchedulePrint
                menu
                fill
                head={sheet}
                entries={entries}
                holidays={holidays}
                notes={notes}
            />
        ) : null;
    const editLink =
        editUrl !== null ? (
            <Link
                href={`${editUrl}?reiter=terminplan`}
                className={buttonClasses({})}
            >
                <Pencil aria-hidden className="size-4" />
                Termine bearbeiten
            </Link>
        ) : null;
    const review = (
        <ScheduleChecks
            checks={here}
            onReview={(check) => show(check.key)}
            more={elsewhere.length}
            onMore={() => {
                setMonth(elsewhere[0].date.slice(0, 7));
                show(elsewhere[0].key);
            }}
        />
    );
    const calendar =
        view === 'year' ? (
            <YearOverview
                year={month.slice(0, 4)}
                today={today}
                items={shown}
                onOpen={(m) => {
                    setMonth(m);
                    setView('month');
                }}
            />
        ) : (
            <MonthGrid
                month={month}
                today={today}
                items={shown}
                onSelect={(item) => show(item.key)}
            />
        );
    const list = (monthly: boolean) => (
        <ItemList
            items={shown}
            month={monthly ? month : null}
            onSelect={(item) => show(item.key)}
            onOpenMonth={setMonth}
        />
    );

    return (
        <>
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
                            value: 'month',
                            label: 'Monat',
                            icon: <CalendarDays />,
                        },
                        ...(classic
                            ? []
                            : [
                                  {
                                      value: 'list' as const,
                                      label: 'Liste',
                                      icon: <List />,
                                  },
                              ]),
                        { value: 'year', label: 'Jahr', icon: <LayoutGrid /> },
                    ]}
                />
                <div className="w-full sm:w-64">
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
                {printing || editLink || subscription ? (
                    <ButtonRow className="sm:ml-auto">
                        {subscription ? (
                            <ScheduleSubscription subscription={subscription}>
                                Interne Hinweise sind nicht dabei.
                            </ScheduleSubscription>
                        ) : null}
                        {printing}
                        {editLink}
                    </ButtonRow>
                ) : null}
            </div>

            <Card
                className={cn(
                    'flex flex-col gap-4 p-4',
                    classic ? 'rounded-lg shadow-none' : 'sm:p-5',
                )}
            >
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    {view === 'list' && all ? (
                        <h2 className="font-title text-xl font-bold sm:text-2xl">
                            Alle Termine
                        </h2>
                    ) : (
                        <MonthNav
                            month={month}
                            today={today}
                            onChange={setMonth}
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
                {view === 'list' ? (
                    list(!all)
                ) : view === 'month' ? (
                    <>
                        <div className="hidden md:block">{calendar}</div>
                        {/* schmal: Das Raster hat keinen Platz, die Liste zeigt dasselbe */}
                        <div className="md:hidden">{list(true)}</div>
                    </>
                ) : (
                    calendar
                )}
                {review}
            </Card>

            {classic ? (
                <ItemTable
                    items={shown}
                    notes={notes}
                    onSelect={(item) => show(item.key)}
                />
            ) : null}

            {selected ? (
                <ScheduleDetailSheet
                    key={`detail-${detail.n}`}
                    item={selected}
                    step={steps[selected.key]}
                    check={checks.find((c) => c.key === selected.key)}
                    open={detail.open}
                    onClose={() => setDetail((d) => ({ ...d, open: false }))}
                    editing={
                        editing
                            ? {
                                  roundId: round.id,
                                  lockVersion: editing.lock_version,
                                  onEdit: () => {
                                      setDetail((d) => ({ ...d, open: false }));
                                      setEdit((e) => ({
                                          key: selected.key,
                                          open: true,
                                          n: e.n + 1,
                                      }));
                                  },
                              }
                            : undefined
                    }
                />
            ) : null}
            {editing && edit.n > 0 ? (
                <ScheduleEntrySheet
                    key={`termin-${edit.n}`}
                    open={edit.open}
                    roundId={round.id}
                    lockVersion={editing.lock_version}
                    entryKey={edit.key}
                    dates={editing.dates}
                    notes={editing.notes}
                    onClose={() => setEdit((e) => ({ ...e, open: false }))}
                />
            ) : null}
        </>
    );
}

/** Liste, chronologisch: ein Monat oder, mit `month` null, der ganze Terminplan nach Monaten. */
function ItemList({
    items,
    month,
    onSelect,
    onOpenMonth,
}: {
    items: ScheduleItem[];
    month: string | null;
    onSelect: (item: ScheduleItem) => void;
    onOpenMonth: (month: string) => void;
}) {
    if (month === null) {
        const months = [...new Set(items.map((i) => i.date.slice(0, 7)))];

        return months.length === 0 ? (
            <p>Keine Termine in dieser Auswahl.</p>
        ) : (
            months.map((m) => (
                <section key={m} aria-labelledby={`liste-${m}`}>
                    <h3
                        id={`liste-${m}`}
                        className="font-title text-lg font-bold"
                    >
                        {monthTitle(m)}
                    </h3>
                    <Rows
                        items={items.filter((i) => i.date.startsWith(m))}
                        onSelect={onSelect}
                    />
                </section>
            ))
        );
    }
    const found = items.filter((i) => inMonth(i, month));
    if (found.length > 0) {
        return <Rows items={found} onSelect={onSelect} />;
    }
    const next =
        items.find((i) => i.date.slice(0, 7) > month) ??
        [...items].reverse().find((i) => endDate(i).slice(0, 7) < month);

    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2">
            <p>{`Keine Einträge im ${monthTitle(month)}.`}</p>
            {next ? (
                <Button
                    variant="outline"
                    onClick={() => onOpenMonth(next.date.slice(0, 7))}
                >
                    {`Zum ${monthTitle(next.date.slice(0, 7))}`}
                </Button>
            ) : null}
        </div>
    );
}

function Rows({
    items,
    onSelect,
}: {
    items: ScheduleItem[];
    onSelect: (item: ScheduleItem) => void;
}) {
    return (
        <ul className="flex flex-col divide-y divide-border border-y border-border">
            {items.map((item) => (
                <li
                    key={item.key}
                    className="relative grid items-center gap-x-6 gap-y-1 px-1 py-3 hover:bg-muted/60 sm:grid-cols-[13.5rem_1fr_8rem]"
                >
                    <span className="font-semibold tabular-nums">
                        {formatRange(item.date, item.until)}
                    </span>
                    <span className="flex min-w-0 flex-col sm:border-l sm:border-border sm:pl-6">
                        {/* der Knopf füllt die ganze Zeile */}
                        <button
                            type="button"
                            onClick={() => onSelect(item)}
                            className={cn(
                                'cursor-pointer text-left font-semibold wrap-anywhere after:absolute after:inset-0',
                                FOCUS_RING,
                            )}
                        >
                            {item.label}
                        </button>
                        {item.note ? (
                            <span className="text-sm wrap-anywhere text-muted-foreground">
                                {item.note}
                            </span>
                        ) : null}
                    </span>
                    <span className="sm:justify-self-end">
                        <CategoryBadge category={item.category} />
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** Stil «Klassisch»: alle Termine und Ferien als Tabelle unter dem Kalender. */
function ItemTable({
    items,
    notes,
    onSelect,
}: {
    items: ScheduleItem[];
    notes: boolean;
    onSelect: (item: ScheduleItem) => void;
}) {
    return (
        <ClassicTable
            title="Alle Termine und Ferien"
            empty="Keine Termine in dieser Auswahl."
            minWidth={notes ? undefined : 'min-w-[48rem]'}
            columns={[
                { label: 'Datum', width: 'w-60' },
                { label: 'Termin' },
                ...(notes ? [{ label: 'Hinweis' }] : []),
                { label: 'Kategorie', width: 'w-36' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
            ]}
        >
            {items.map((item) => (
                <TableRow key={item.key}>
                    <TableCell className="whitespace-nowrap">
                        {formatRange(item.date, item.until)}
                    </TableCell>
                    <TableCell>{item.label}</TableCell>
                    {notes ? <TableCell>{item.note}</TableCell> : null}
                    <TableCell>
                        <CategoryBadge category={item.category} />
                    </TableCell>
                    <TableCell>
                        <ClassicActions
                            id={item.key}
                            name={item.label}
                            columns={1}
                            items={[
                                {
                                    label: 'Ansehen …',
                                    blocked: null,
                                    run: () => onSelect(item),
                                },
                            ]}
                        />
                    </TableCell>
                </TableRow>
            ))}
        </ClassicTable>
    );
}
