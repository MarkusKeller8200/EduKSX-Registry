import { Head, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Card,
    ToggleGroup,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    CalendarCheck,
    CalendarDays,
    CalendarRange,
    CircleCheck,
    Clock,
    Eye,
    EyeOff,
    List,
    ListPlus,
    Lock,
    Plus,
    Sparkles,
    Users,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import { FigureCard } from '@/components/figure-card';
import { OwnCalendarSheet } from '@/components/own-calendar-sheet';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { RuleDetails } from '@/components/rule-notes';
import {
    SLOTS_URL,
    SlotEditSheet,
    SlotSeriesSheet,
    SlotViewSheet,
    freeOfSeries,
} from '@/components/slot-edit-sheet';
import type { SlotForm } from '@/components/slot-edit-sheet';
import { SlotList } from '@/components/slot-list';
import { SlotSeriesForm } from '@/components/slot-series-form';
import { SlotSuggestionForm } from '@/components/slot-suggestion-form';
import { SlotWeek } from '@/components/slot-week';
import type { NewSlot } from '@/components/slot-week';
import { useOwnCalendar } from '@/hooks/use-own-calendar';
import type { CalendarFeed } from '@/hooks/use-own-calendar';
import TransitionLayout from '@/layouts/transition-layout';
import { clock, mondayOf, today } from '@/lib/day-time';
import { addDays } from '@/lib/ics-busy';
import { inTime, problemsOf, slotState, spanOf } from '@/lib/slot-plan';
import type { Holiday, Slot, SlotContext, Talk } from '@/lib/slot-plan';

type Props = {
    calendar_feed: CalendarFeed;
    class: { name: string; school: string; round: string };
    /** Kinder, die noch einen Termin brauchen */
    needed: number;
    slots: { items: Slot[]; locked: boolean };
    talks: Talk[];
    holidays: Holiday[];
    change_hours: number;
    /** Zeitraum der Übertrittsgespräche, längstens bis zur Frist */
    period: { from: string | null; until: string };
};

/** Geöffnete Detailansicht */
type Panel =
    | { kind: 'new'; form: SlotForm }
    | { kind: 'slot'; id: string }
    | { kind: 'series'; id: string }
    | { kind: 'form' }
    | { kind: 'suggestion' }
    | { kind: 'calendar' };

const windows = (count: number) =>
    count === 1 ? '1 Fenster' : `${count} Fenster`;

const later = (a: string, b: string) => (a > b ? a : b);

/**
 * Terminfenster der Klassenlehrperson (#679, #680): Wochenkalender als Arbeitsfläche, alles Umfangreiche in Detailansichten. Serie,
 * Vorschlag und Abgleich mit dem eigenen Kalender rechnet der Browser (Auflage 1853).
 */
export default function SlotPlanning({
    class: klass,
    needed,
    slots: { items, locked },
    talks,
    holidays,
    calendar_feed: feed,
    change_hours: changeHours,
    period,
}: Props) {
    const classic = useStil() === 'klassisch';
    const calendar = useOwnCalendar(feed);
    const [busyShown, setBusyShown] = useState(true);
    const [view, setView] = useState<'week' | 'list'>(() =>
        window.matchMedia('(min-width: 640px)').matches ? 'week' : 'list',
    );
    const [monday, setMonday] = useState(() => {
        const next = items.find((s) => s.date >= today())?.date;

        return mondayOf(next ?? later(period.from ?? '', today()));
    });
    const lastPlace = items.findLast((s) => s.place !== null)?.place ?? '';
    const [draft, setDraft] = useState<NewSlot>({
        duration: 30,
        place: lastPlace,
    });
    const [panel, setPanel] = useState<Panel | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [releasing, setReleasing] = useState(false);

    const context: SlotContext = {
        slots: items,
        talks,
        busy: calendar.busy,
        holidays,
    };
    const rows = items.map((slot) => {
        const state = slotState(slot, changeHours);

        return {
            slot,
            state,
            problems:
                state === 'past'
                    ? []
                    : problemsOf(spanOf(slot), context, [slot.id]).filter(
                          (p) => p.text !== 'In der Vergangenheit',
                      ),
        };
    });
    const withState = (state: string) =>
        rows.filter((r) => r.state === state).map((r) => r.slot);
    const available = withState('available');
    const hidden = withState('hidden');
    const conflicts = rows.filter((r) => r.problems.length > 0).length;
    // so nahe, dass Eltern sie auch nach der Freigabe nicht mehr online buchen können
    const tooLate = hidden.filter((s) => !inTime(s, changeHours)).length;
    const missing = Math.max(
        0,
        needed - available.length - hidden.length + tooLate,
    );
    // Vorgabe für Serie und Vorschlag: ab dem Zeitraum der Gespräche, frühestens buchbar nach der Frist für Änderungen
    const from = later(
        period.from ?? '',
        addDays(today(), Math.ceil(changeHours / 24) + 1),
    );
    const place = draft.place;

    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            setSaving(true);
            setMessage(null);
        },
        onFinish: () => setSaving(false),
        onError: (errors: Record<string, string>) =>
            setMessage(Object.values(errors)[0] ?? null),
    };
    /** Was sich sicher nicht speichern lässt, sagt die Seite sofort. */
    const refused = (
        span: { date: string; start: number; duration: number },
        except: string[] = [],
    ): boolean => {
        const problem = problemsOf(span, context, except).find(
            (p) => p.blocking,
        );
        setMessage(problem ? `${problem.text}. Nichts gespeichert.` : null);

        return problem !== undefined;
    };
    const create = (date: string, start: number) => {
        if (!saving && !refused({ date, start, duration: draft.duration })) {
            router.post(
                SLOTS_URL,
                {
                    starts: [{ date, time: clock(start) }],
                    ...draft,
                    release: false,
                },
                options,
            );
        }
    };
    const move = (slot: Slot, date: string, start: number) => {
        const { duration } = slot;
        const same = slot.date === date && slot.time === clock(start);
        if (
            !saving &&
            !same &&
            !refused({ date, start, duration }, [slot.id])
        ) {
            router.put(
                `${SLOTS_URL}/${slot.id}`,
                {
                    date,
                    time: clock(start),
                    duration,
                    place: slot.place ?? '',
                    lock_version: slot.lock_version,
                },
                options,
            );
        }
    };
    const release = (slots: Slot[]) =>
        router.post(
            `${SLOTS_URL}/freigeben`,
            { ids: slots.map((s) => s.id) },
            options,
        );
    const select = (slot: Slot) => setPanel({ kind: 'slot', id: slot.id });
    const close = () => setPanel(null);

    const figures = [
        {
            icon: Users,
            tone: 'violet' as const,
            value: needed,
            label: 'Benötigt',
        },
        {
            icon: Clock,
            tone: 'amber' as const,
            value: available.length,
            label: 'Verfügbar',
        },
        {
            icon: EyeOff,
            tone: 'sky' as const,
            value: hidden.length,
            label: 'Nicht freigegeben',
        },
        {
            icon: CircleCheck,
            tone: 'teal' as const,
            value: withState('booked').length,
            label: 'Gebucht',
        },
    ];

    const actions = locked ? null : (
        <ButtonRow>
            <Button
                icon={<Sparkles className="size-4" aria-hidden />}
                onClick={() => setPanel({ kind: 'suggestion' })}
            >
                Automatisch erstellen
            </Button>
            <Button
                variant="outline"
                icon={<ListPlus className="size-4" aria-hidden />}
                onClick={() => setPanel({ kind: 'form' })}
            >
                Serie erfassen
            </Button>
            <Button
                variant="outline"
                icon={<CalendarCheck className="size-4" aria-hidden />}
                onClick={() => setPanel({ kind: 'calendar' })}
            >
                {calendar.source ? 'Kalender verbunden' : 'Kalender verbinden'}
            </Button>
            <Button
                variant="outline"
                icon={<Eye className="size-4" aria-hidden />}
                disabled={hidden.length === 0 || saving}
                onClick={() => setReleasing(true)}
            >
                {hidden.length === 0
                    ? 'Alle freigegeben'
                    : `${windows(hidden.length)} freigeben`}
            </Button>
        </ButtonRow>
    );
    const openNew = (date: string, start: number) =>
        setPanel({
            kind: 'new',
            form: {
                date,
                time: clock(start),
                duration: String(draft.duration),
                place,
            },
        });
    /** Vorgabe: der Montag der gezeigten Woche, frühestens der erste buchbare Tag */
    const newSlot = () => openNew(later(monday, from), 15 * 60 + 30);
    const week = (
        <SlotWeek
            monday={monday}
            onMonday={setMonday}
            rows={rows}
            talks={talks}
            busy={calendar.source ? calendar.busy : null}
            busyShown={busyShown}
            onBusyShown={setBusyShown}
            holidays={holidays}
            locked={locked}
            draft={draft}
            onDraft={setDraft}
            onSelect={select}
            onCreate={create}
            onPick={openNew}
            onNew={newSlot}
            onMove={move}
        />
    );
    const list = (
        <SlotList
            rows={rows}
            locked={locked}
            releasing={saving}
            onSelect={select}
            onRelease={release}
        />
    );

    return (
        <TransitionLayout>
            <Head title="Terminfenster – Übertritt" />
            <PictureHero
                eyebrow={klass.school}
                title={`Terminfenster · Klasse ${klass.name}`}
                page="teacher_slots"
                badges={
                    <>
                        <Badge variant="outline">{klass.round}</Badge>
                        <Badge variant="outline" className="gap-1.5">
                            <Lock className="size-3.5" aria-hidden />
                            Nur Klasse {klass.name}
                        </Badge>
                    </>
                }
            />
            {locked ? (
                <Alert variant="warning">
                    Die Frist ist abgelaufen. Die Fenster sind nur noch lesbar.
                </Alert>
            ) : null}
            <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {figures.map(({ value, label, ...figure }) => (
                    <FigureCard key={label} label={label} {...figure}>
                        {value}
                    </FigureCard>
                ))}
            </ul>
            {!locked && missing > 0 ? (
                <Alert
                    variant="warning"
                    title={`Es ${missing === 1 ? 'fehlt' : 'fehlen'} noch ${windows(missing)}`}
                >
                    {needed === 1 ? 'Ein Kind hat' : `${needed} Kinder haben`}{' '}
                    noch keinen Termin. «Automatisch erstellen» schlägt passende
                    Zeiten vor.
                </Alert>
            ) : null}
            {conflicts > 0 ? (
                <Alert
                    variant="destructive"
                    title={
                        conflicts === 1
                            ? '1 Fenster mit Kollision'
                            : `${conflicts} Fenster mit Kollision`
                    }
                >
                    Den Grund sehen Sie in der Liste beim Stand.
                </Alert>
            ) : null}
            {calendar.error ? (
                <Alert variant="warning">{calendar.error}</Alert>
            ) : null}
            {actions}
            {message ? (
                <Alert variant="destructive" announce>
                    {message}
                </Alert>
            ) : null}
            {classic ? (
                <>
                    <PageSection number={1} title="Wochenkalender" columns={1}>
                        {week}
                    </PageSection>
                    <PageSection
                        number={2}
                        title="Liste der Fenster"
                        panel={false}
                    >
                        {list}
                    </PageSection>
                </>
            ) : (
                <Card className="flex flex-col gap-4 p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="flex items-center gap-2 font-title text-2xl font-bold">
                            <CalendarRange className="size-6" aria-hidden />
                            Meine Terminfenster
                        </h2>
                        <ToggleGroup<'week' | 'list'>
                            label="Ansicht der Terminfenster"
                            value={view}
                            onChange={setView}
                            options={[
                                {
                                    value: 'week',
                                    label: 'Woche',
                                    icon: <CalendarDays />,
                                },
                                {
                                    value: 'list',
                                    label: 'Liste',
                                    icon: <List />,
                                },
                            ]}
                        />
                    </div>
                    {view === 'list' && !locked ? (
                        <Button
                            variant="outline"
                            className="w-fit"
                            icon={<Plus className="size-4" aria-hidden />}
                            onClick={newSlot}
                        >
                            Neues Fenster
                        </Button>
                    ) : null}
                    {view === 'week' ? week : list}
                </Card>
            )}
            <RuleDetails
                title="Was die Eltern sehen"
                rules={[
                    'Eltern sehen nur freigegebene, freie Fenster, nie die Namen anderer Kinder.',
                    `Buchen, ändern und absagen können sie online bis ${changeHours} Stunden vorher.`,
                    'Sagt jemand ab oder löschen Sie den Termin eines Kindes, ist sein Fenster wieder buchbar.',
                    'Von Ihrem eigenen Kalender sehen die Eltern nichts.',
                ]}
            />
            <AlertDialog
                open={releasing}
                onOpenChange={setReleasing}
                title={`${windows(hidden.length)} freigeben?`}
                description={`Die Eltern Ihrer Klasse sehen die Fenster danach und können buchen.${tooLate > 0 ? ` ${tooLate === 1 ? '1 Fenster beginnt' : `${windows(tooLate)} beginnen`} in weniger als ${changeHours} Stunden und ${tooLate === 1 ? 'ist' : 'sind'} online nicht mehr buchbar.` : ''}`}
                confirmLabel="Freigeben"
                onConfirm={() => {
                    setReleasing(false);
                    release(hidden);
                }}
            />
            <OwnCalendarSheet
                open={panel?.kind === 'calendar'}
                onClose={close}
                feed={feed}
                calendar={calendar}
            />
            {panel?.kind === 'suggestion' ? (
                <SlotSuggestionForm
                    initial={{
                        from,
                        until: later(period.until, from),
                        place,
                        count: Math.max(1, missing),
                    }}
                    context={context}
                    calendarShown={calendar.source !== null}
                    onClose={close}
                />
            ) : null}
            {panel?.kind === 'form' ? (
                <SlotSeriesForm
                    initial={{
                        date: from,
                        place,
                        count: Math.min(6, Math.max(1, missing)),
                    }}
                    context={context}
                    onClose={close}
                />
            ) : null}
            {panel?.kind === 'new' ? (
                <SlotEditSheet
                    slot={null}
                    initial={panel.form}
                    context={context}
                    changeHours={changeHours}
                    onClose={close}
                />
            ) : null}
            <SlotPanel
                panel={panel}
                context={context}
                locked={locked}
                changeHours={changeHours}
                onSeries={(id) => setPanel({ kind: 'series', id })}
                onClose={close}
            />
        </TransitionLayout>
    );
}

/** Detailansicht eines bestehenden Fensters oder seiner Serie; verschwindet das Fenster, schliesst sie. */
function SlotPanel({
    panel,
    context,
    locked,
    changeHours,
    onSeries,
    onClose,
}: {
    panel: Panel | null;
    context: SlotContext;
    locked: boolean;
    changeHours: number;
    onSeries: (id: string) => void;
    onClose: () => void;
}) {
    if (panel?.kind === 'series') {
        const free = freeOfSeries(context.slots, panel.id);

        return free.length > 0 ? (
            <SlotSeriesSheet slots={free} context={context} onClose={onClose} />
        ) : null;
    }
    const slot =
        panel?.kind === 'slot'
            ? context.slots.find((s) => s.id === panel.id)
            : undefined;
    if (!slot) {
        return null;
    }
    if (locked || slot.booked_by !== null) {
        return (
            <SlotViewSheet
                slot={slot}
                changeHours={changeHours}
                onClose={onClose}
            />
        );
    }
    const { series } = slot;

    return (
        <SlotEditSheet
            slot={slot}
            initial={{
                date: slot.date,
                time: slot.time,
                duration: String(slot.duration),
                place: slot.place ?? '',
            }}
            context={context}
            changeHours={changeHours}
            onSeries={series ? () => onSeries(series) : undefined}
            onClose={onClose}
        />
    );
}
