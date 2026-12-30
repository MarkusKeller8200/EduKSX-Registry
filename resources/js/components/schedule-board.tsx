import {
    Alert,
    Badge,
    Button,
    Card,
    CountBadge,
    IconButton,
    MONTHS_DE,
    SearchField,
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
    todayIso,
} from '@eduksx/ui';
import { ButtonRow, TextButton, useStil } from '@eduksx/ui/experimental';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    List,
    ListTree,
    Pencil,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ClassicActions } from '@/components/classic-actions';
import { DateTile } from '@/components/date-tile';
import { DeadlineBadge } from '@/components/deadline-badge';
import { MonthGrid, MonthNav } from '@/components/month-calendar';
import type { Holiday } from '@/components/month-calendar';
import SchedulePrint from '@/components/schedule-print';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import { FOCUS_RING } from '@/lib/focus';
import {
    DATE_FIELDS,
    isDeadline,
    isPast,
    monthsOf,
} from '@/lib/schedule-dates';
import { formatRange } from '@/lib/schedule-format';
import type { ScheduleEntry } from '@/lib/schedule-format';
import { scheduleItems, startMonth } from '@/lib/schedule-items';
import type { ScheduleCheck, ScheduleStep } from '@/lib/schedule-items';

type View = 'timeline' | 'table' | 'calendar';

const monthName = (month: string): string =>
    `${MONTHS_DE[Number(month.slice(5)) - 1]} ${month.slice(0, 4)}`;

const monthShort = (month: string): string =>
    `${MONTHS_DE[Number(month.slice(5)) - 1].slice(0, 3)} ${month.slice(2, 4)}`;

/**
 * Terminplan einer Einschulung (#619): Zeitachse mit Monatswahl, Tabelle oder Kalender, Suche und Druck. `onEdit` öffnet
 * einen einzelnen Termin; ohne Recht oder nach dem Abschluss fehlt es.
 */
export function ScheduleBoard({
    entries,
    checks,
    steps,
    holidays,
    sheet,
    notes,
    missing,
    onEdit,
    onEditAll,
}: {
    entries: ScheduleEntry[];
    /** Ferien oder Wochenende (#666) */
    checks: ScheduleCheck[];
    steps: Record<string, ScheduleStep>;
    holidays: Holiday[];
    sheet: ScheduleSheetHead;
    /** interne Hinweise (#573): nur, wenn der Server sie liefert */
    notes: boolean;
    /** Terminfelder ohne Datum */
    missing: string[];
    onEdit?: (key: string) => void;
    onEditAll?: () => void;
}) {
    const today = todayIso();
    // «Klassisch»: wie ursprünglich die Tabelle, ohne Zeitachse
    const classic = useStil() === 'klassisch';
    const [chosenView, setView] = useState<View>('timeline');
    const view = classic && chosenView === 'timeline' ? 'table' : chosenView;
    const [search, setSearch] = useState('');
    const [calendarMonth, setCalendarMonth] = useState(() =>
        startMonth(entries, today),
    );
    const months = monthsOf(entries);
    const filled = months.filter((m) =>
        entries.some((e) => e.date.startsWith(m)),
    );
    const [chosen, setChosen] = useState<string | null>(null);
    const upcoming = entries.find((e) => !isPast(e, today));
    // ein verschobener Termin kann den gewählten Monat leeren
    const month =
        chosen !== null && filled.includes(chosen)
            ? chosen
            : ((upcoming ?? entries[0])?.date.slice(0, 7) ?? null);

    const needle = search.trim().toLowerCase();
    const found =
        needle === ''
            ? entries
            : entries.filter((e) =>
                  `${e.label} ${e.note ?? ''} ${formatRange(e.date, e.until)}`
                      .toLowerCase()
                      .includes(needle),
              );
    const warningOf = (entry: ScheduleEntry) =>
        checks.find((c) => c.key === entry.key && !c.confirmed)?.message;
    const open = DATE_FIELDS.filter((field) => missing.includes(field.key));

    const buttons = (
        <>
            <SchedulePrint
                menu
                head={sheet}
                entries={entries}
                holidays={holidays}
                notes={notes}
            />
            {onEditAll ? (
                <Button
                    icon={<Pencil aria-hidden className="size-4" />}
                    onClick={onEditAll}
                >
                    Alle bearbeiten
                </Button>
            ) : null}
        </>
    );

    return (
        <Card
            className={cn(
                'flex flex-col gap-4 p-4',
                classic ? 'rounded-lg shadow-none' : 'sm:p-5',
            )}
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
                {classic ? null : (
                    <h2 className="font-title text-2xl font-bold">
                        Terminplan
                    </h2>
                )}
                <Badge variant="outline">
                    {entries.length === 1
                        ? '1 Termin'
                        : `${entries.length} Termine`}
                </Badge>
                <div className="flex w-full flex-wrap items-center gap-2 lg:ml-auto lg:w-auto">
                    <div className="w-full sm:w-56">
                        <SearchField
                            value={search}
                            onValueChange={setSearch}
                            placeholder="Suchen"
                            aria-label="Termine suchen"
                        />
                    </div>
                    {classic ? (
                        <ButtonRow className="sm:w-fit">{buttons}</ButtonRow>
                    ) : (
                        buttons
                    )}
                </div>
            </div>
            <ToggleGroup<View>
                label="Ansicht des Terminplans"
                value={view}
                onChange={setView}
                className="w-fit"
                options={[
                    ...(classic
                        ? []
                        : [
                              {
                                  value: 'timeline' as const,
                                  label: 'Zeitachse',
                                  icon: <ListTree />,
                              },
                          ]),
                    { value: 'table', label: 'Tabelle', icon: <List /> },
                    {
                        value: 'calendar',
                        label: 'Kalender',
                        icon: <CalendarDays />,
                    },
                ]}
            />
            <p role="status" className={needle === '' ? 'sr-only' : 'text-sm'}>
                {needle === ''
                    ? ''
                    : found.length === 1
                      ? '1 Termin gefunden'
                      : `${found.length} Termine gefunden`}
            </p>

            {view === 'timeline' && month !== null ? (
                <>
                    {needle === '' ? (
                        <MonthBar
                            months={months}
                            filled={filled}
                            month={month}
                            onChange={setChosen}
                        />
                    ) : null}
                    <Timeline
                        entries={
                            needle === ''
                                ? found.filter((e) => e.date >= month)
                                : found
                        }
                        today={today}
                        warningOf={warningOf}
                        onEdit={onEdit}
                    />
                </>
            ) : null}
            {view === 'timeline' && month === null ? (
                <p className="text-sm">Noch keine Termine erfasst.</p>
            ) : null}
            {view === 'table' ? (
                <Table
                    scrollLabel="Termine chronologisch"
                    className={
                        classic
                            ? 'min-w-[48rem] table-fixed [&_td]:wrap-anywhere [&_td:first-child]:pl-0 [&_td:last-child]:pr-0 [&_th:first-child]:pl-0 [&_th:last-child]:pr-0'
                            : undefined
                    }
                >
                    <TableCaption className="sr-only">
                        Termine chronologisch
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead className={classic ? 'w-52' : undefined}>
                                Datum
                            </TableHead>
                            <TableHead>Termin</TableHead>
                            <TableHead>Hinweis</TableHead>
                            {onEdit ? (
                                <TableHead
                                    className={classic ? 'w-40' : undefined}
                                >
                                    <span
                                        className={
                                            classic ? undefined : 'sr-only'
                                        }
                                    >
                                        {classic ? 'Aktionen' : 'Bearbeiten'}
                                    </span>
                                </TableHead>
                            ) : null}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {found.length === 0 ? (
                            <TableEmpty colSpan={onEdit ? 4 : 3}>
                                {needle === ''
                                    ? 'Noch keine Termine erfasst.'
                                    : 'Kein Termin gefunden.'}
                            </TableEmpty>
                        ) : (
                            found.map((entry) => (
                                <TableRow key={entry.key}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatRange(entry.date, entry.until)}
                                    </TableCell>
                                    <TableCell>
                                        <span className="mr-2">
                                            {entry.label}
                                        </span>
                                        {isDeadline(entry.key) ? (
                                            <DeadlineBadge />
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        <Remarks
                                            note={entry.note}
                                            warning={warningOf(entry)}
                                        />
                                    </TableCell>
                                    {onEdit ? (
                                        <TableCell>
                                            {classic ? (
                                                <ClassicActions
                                                    id={entry.key}
                                                    name={entry.label}
                                                    columns={1}
                                                    items={[
                                                        {
                                                            label: 'Bearbeiten …',
                                                            blocked: null,
                                                            run: () =>
                                                                onEdit(
                                                                    entry.key,
                                                                ),
                                                        },
                                                    ]}
                                                />
                                            ) : (
                                                <EditButton
                                                    entry={entry}
                                                    onEdit={onEdit}
                                                />
                                            )}
                                        </TableCell>
                                    ) : null}
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            ) : null}
            {view === 'calendar' ? (
                <>
                    <div className="hidden md:block">
                        <div className="mb-3">
                            <MonthNav
                                month={calendarMonth}
                                today={today}
                                onChange={setCalendarMonth}
                            />
                        </div>
                        <MonthGrid
                            month={calendarMonth}
                            today={today}
                            items={scheduleItems(found, holidays, steps)}
                            onSelect={
                                onEdit ? (item) => onEdit(item.key) : undefined
                            }
                            selectable={(item) => item.category !== 'ferien'}
                        />
                    </div>
                    <Alert variant="info" className="md:hidden">
                        Der Kalender braucht einen breiteren Bildschirm. Bitte
                        {classic
                            ? '«Tabelle»'
                            : '«Zeitachse» oder «Tabelle»'}{' '}
                        wählen.
                    </Alert>
                </>
            ) : null}

            {onEdit && open.length > 0 && needle === '' ? (
                <section
                    aria-labelledby="termine-ohne-datum"
                    className="flex flex-col gap-2 border-t border-border pt-4"
                >
                    <h3
                        id="termine-ohne-datum"
                        className="flex items-center gap-2 font-semibold"
                    >
                        Noch ohne Datum
                        <CountBadge count={open.length} label="ohne Datum" />
                    </h3>
                    <ul className="flex flex-col divide-y divide-border">
                        {open.map((field) => (
                            <li
                                key={field.key}
                                className="flex flex-wrap items-center justify-between gap-x-4 py-1 text-sm"
                            >
                                <span>
                                    {field.label}
                                    {field.hint?.startsWith('optional') ? (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            (freiwillig)
                                        </span>
                                    ) : null}
                                </span>
                                {classic ? (
                                    <ClassicActions
                                        id={`ohne-${field.key}`}
                                        name={field.label}
                                        columns={1}
                                        items={[
                                            {
                                                label: 'Datum setzen …',
                                                blocked: null,
                                                run: () => onEdit(field.key),
                                            },
                                        ]}
                                    />
                                ) : (
                                    <TextButton
                                        className="w-fit"
                                        aria-label={`Datum setzen: ${field.label}`}
                                        onClick={() => onEdit(field.key)}
                                    >
                                        Datum setzen
                                    </TextButton>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            ) : null}
        </Card>
    );
}

/** Monate zum Antippen; Monate ohne Termin sind gesperrt, die Pfeile überspringen sie. */
function MonthBar({
    months,
    filled,
    month,
    onChange,
}: {
    months: string[];
    filled: string[];
    month: string;
    onChange: (month: string) => void;
}) {
    const index = filled.indexOf(month);

    return (
        <nav aria-label="Monat wählen" className="flex items-center gap-2">
            <IconButton
                label="Voriger Monat mit Terminen"
                variant="outline"
                size="icon"
                icon={<ChevronLeft />}
                disabled={index <= 0}
                onClick={() => onChange(filled[index - 1])}
            />
            <ul className="flex min-w-0 flex-1 gap-1 overflow-x-auto p-1">
                {months.map((m) => (
                    <li key={m} className="shrink-0 grow">
                        <button
                            type="button"
                            disabled={!filled.includes(m)}
                            aria-current={m === month ? 'true' : undefined}
                            onClick={() => onChange(m)}
                            className={cn(
                                'min-h-9 w-full cursor-pointer border border-border px-3 text-sm whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-50',
                                m === month
                                    ? 'border-primary bg-primary font-semibold text-primary-foreground'
                                    : 'bg-card enabled:hover:bg-muted',
                                FOCUS_RING,
                            )}
                        >
                            {monthShort(m)}
                        </button>
                    </li>
                ))}
            </ul>
            <IconButton
                label="Nächster Monat mit Terminen"
                variant="outline"
                size="icon"
                icon={<ChevronRight />}
                disabled={index >= filled.length - 1}
                onClick={() => onChange(filled[index + 1])}
            />
        </nav>
    );
}

function Timeline({
    entries,
    today,
    warningOf,
    onEdit,
}: {
    entries: ScheduleEntry[];
    today: string;
    warningOf: (entry: ScheduleEntry) => string | undefined;
    onEdit?: (key: string) => void;
}) {
    const months = [...new Set(entries.map((e) => e.date.slice(0, 7)))];
    if (months.length === 0) {
        return <p className="text-sm">Kein Termin gefunden.</p>;
    }

    return months.map((month) => (
        <section key={month} aria-labelledby={`monat-${month}`}>
            <h3
                id={`monat-${month}`}
                className="mb-2 font-title text-lg font-bold"
            >
                {monthName(month)}
            </h3>
            <ol>
                {entries
                    .filter((e) => e.date.startsWith(month))
                    .map((entry) => (
                        <li
                            key={entry.key}
                            className="group flex gap-3 sm:gap-4"
                        >
                            <div className="py-2">
                                <DateTile
                                    date={entry.date}
                                    until={entry.until}
                                />
                            </div>
                            {/* Linie der Zeitachse, nur Schmuck */}
                            <div
                                aria-hidden
                                className="relative flex w-4 shrink-0 justify-center"
                            >
                                <span className="absolute inset-y-0 w-0.5 bg-border group-first:top-7 group-last:bottom-[calc(100%-1.75rem)]" />
                                <span
                                    className={cn(
                                        'relative mt-6 size-3.5 rounded-full border-2',
                                        isPast(entry, today)
                                            ? 'border-input bg-input'
                                            : isDeadline(entry.key)
                                              ? 'border-warning bg-warning-soft'
                                              : 'border-primary-mark bg-card',
                                    )}
                                />
                            </div>
                            <div className="flex min-w-0 flex-1 items-start justify-between gap-2 border-b border-border py-3 group-last:border-b-0">
                                <div className="flex min-w-0 flex-col gap-0.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold">
                                            {entry.label}
                                        </span>
                                        {isDeadline(entry.key) ? (
                                            <DeadlineBadge />
                                        ) : null}
                                        {isPast(entry, today) ? (
                                            <Badge variant="outline">
                                                vorbei
                                            </Badge>
                                        ) : null}
                                    </div>
                                    {entry.until !== null ? (
                                        <span
                                            aria-hidden
                                            className="text-sm text-muted-foreground"
                                        >
                                            {formatRange(
                                                entry.date,
                                                entry.until,
                                            )}
                                        </span>
                                    ) : null}
                                    <Remarks
                                        note={entry.note}
                                        warning={warningOf(entry)}
                                    />
                                </div>
                                {onEdit ? (
                                    <EditButton entry={entry} onEdit={onEdit} />
                                ) : null}
                            </div>
                        </li>
                    ))}
            </ol>
        </section>
    ));
}

function Remarks({
    note,
    warning,
}: {
    note?: string | null;
    warning?: string;
}) {
    return (
        <>
            {note ? (
                <span className="block text-sm wrap-anywhere text-muted-foreground">
                    {note}
                </span>
            ) : null}
            {warning ? (
                <span className="block text-sm text-warning">
                    {`Achtung: ${warning}`}
                </span>
            ) : null}
        </>
    );
}

function EditButton({
    entry,
    onEdit,
}: {
    entry: ScheduleEntry;
    onEdit: (key: string) => void;
}) {
    return (
        <IconButton
            label={`${entry.label} bearbeiten`}
            variant="ghost"
            size="icon"
            icon={<Pencil />}
            onClick={() => onEdit(entry.key)}
        />
    );
}
