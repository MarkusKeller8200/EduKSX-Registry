import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Checkbox,
    DropdownMenu,
    RadioGroup,
    buttonClasses,
    Button,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { CalendarDays } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import type { Holiday } from '@/components/month-calendar';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { closingDescription } from '@/lib/closing-text';
import { PictureHero } from '@/components/picture-hero';
import {
    type Planning,
    type PlanningEdit,
    PlanningSheets,
} from '@/components/planning-checklist';
import { PlanningClassic } from '@/components/planning-classic';
import { PlanningNotices } from '@/components/planning-notices';
import { PlanningOverview } from '@/components/planning-overview';
import {
    type DataDeletion,
    isAccessible,
    PlanningSettings,
} from '@/components/planning-settings';
import {
    ApplyDefaultsButton,
    DEADLINE_NOTE_FIELDS,
    type DefaultDates,
    RoundFields,
    type RoundFormData,
    SCHEDULE_FIELDS,
    ScheduleFields,
    type ScheduleFormData,
    type ScheduleNotes,
    withDefaultNotes,
    withDefaults,
} from '@/components/round-form';
import { ScheduleBoard } from '@/components/schedule-board';
import { ScheduleChecks } from '@/components/schedule-checks';
import { ScheduleDetailSheet } from '@/components/schedule-detail-sheet';
import { ScheduleEntrySheet } from '@/components/schedule-entry-sheet';
import { ScheduleHints } from '@/components/schedule-hints';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import { ParentDatesCard } from '@/components/parent-dates-card';
import AdminLayout from '@/layouts/admin-layout';
import { hasChanges } from '@/lib/form-changes';
import type { ScheduleEntry } from '@/lib/schedule-format';
import { scheduleItems } from '@/lib/schedule-items';
import type { PlanningRound } from '@/types/planning-round';
import { formatDate, type SharedProps } from '@/types/shared';

/** Formular «Einschulung bearbeiten» aus dem geladenen Stand, auch bei jedem Öffnen des Dialogs. */
function roundData(
    round: PlanningRound,
): RoundFormData & { lock_version: number } {
    return {
        school_year_start: String(round.school_year_start),
        name: round.name,
        submission_due_on: round.submission_due_on,
        second_submission_due_on: round.second_submission_due_on ?? '',
        links_valid_until_on: round.links_valid_until_on,
        placement_requests_due_on: round.placement_requests_due_on ?? '',
        reminder_days_before:
            round.reminder_days_before === null
                ? ''
                : String(round.reminder_days_before),
        lock_version: round.lock_version,
    };
}

/** Formular «Terminplan bearbeiten» aus dem geladenen Stand, auch bei jedem Öffnen des Dialogs. */
function scheduleData(
    round: PlanningRound,
): ScheduleFormData & { lock_version: number; schedule_notes: ScheduleNotes } {
    return {
        ...(Object.fromEntries(
            SCHEDULE_FIELDS.map((field) => [
                field.key,
                round.schedule[field.key] ?? '',
            ]),
        ) as ScheduleFormData),
        lock_version: round.lock_version,
        schedule_notes: round.schedule_notes ?? {},
    };
}

type Opened<T> = { value: T | null; open: boolean; n: number };

const CLOSED = { value: null, open: false, n: 0 };

const opened =
    <T,>(value: T) =>
    (previous: Opened<T>): Opened<T> => ({
        value,
        open: true,
        n: previous.n + 1,
    });

const shut = <T,>(previous: Opened<T>): Opened<T> => ({
    ...previous,
    open: false,
});

/** Termine und Fristen der Einschulung in einer Liste, für die Bearbeitung einzelner Termine. */
function allDates(round: PlanningRound): Record<string, string | null> {
    return {
        ...round.schedule,
        placement_requests_due_on: round.placement_requests_due_on,
        submission_due_on: round.submission_due_on,
        second_submission_due_on: round.second_submission_due_on,
        links_valid_until_on: round.links_valid_until_on,
    };
}

/**
 * V2 «Vorbereitung und Planung» einer Einschulung als Planungscockpit (#619, vorher #572): Übersicht (nächster Schritt,
 * Planung prüfen, nächste Termine), Terminplan und Einstellungen. Eröffnen, Abschliessen und Wiederöffnen sind eigene
 * Aktionen mit Rückfrage (#510). Abgeschlossen: nur lesen. Alles andere steht im Menü.
 */
export default function RoundShow({
    round,
    rounds,
    default_dates: defaultDates,
    default_notes: defaultNotes,
    print_sheet: printSheet,
    reopen_reasons: reopenReasons,
    ident_closing_pending_since: identClosingPendingSince,
    ident_closed_first: identClosedFirst,
    data_deletion: dataDeletion,
    next_step: nextStep,
    next_step_link: nextStepLink,
    planning,
}: {
    round: PlanningRound;
    /** alle Einschulungen, für die Wahl des Schuljahrs */
    rounds: { id: string; name: string; school_year: string }[];
    /** Standardwerte für das Schuljahr dieser Einschulung (#562) */
    default_dates: DefaultDates;
    default_notes?: ScheduleNotes;
    print_sheet: ScheduleSheetHead & {
        entries: ScheduleEntry[];
        holidays: Holiday[];
    };
    reopen_reasons: { value: string; label: string }[];
    ident_closing_pending_since: string | null;
    ident_closed_first: boolean;
    data_deletion: DataDeletion | null;
    next_step: string | null;
    next_step_link: { href: string; label: string } | null;
    /** «Planung bestätigen» (#571) */
    planning: Planning;
}) {
    const { auth } = usePage<SharedProps>().props;
    const classic = useStil() === 'klassisch';
    const canWrite = auth?.can['transition_rounds.write'] === true;
    const canOpenClose = auth?.can['transition_rounds.open_close'] === true;
    const canRemind = auth?.can['invitations.write'] === true;
    const closed = round.status === 'closed';
    const draft = round.status === 'draft';
    const editable = canWrite && !closed;
    const [tab, setTab] = usePageTab([
        'uebersicht',
        'terminplan',
        'einstellungen',
    ]);
    const [confirmingState, setConfirmingState] = useState(false);
    const [editing, setEditing] = useState<'year' | 'deadlines' | null>(null);
    // geschlossene Detailansichten bleiben im DOM, damit der Fokus an den Knopf zurückgeht; `n` baut sie je Öffnen neu auf
    const [planningEdit, setPlanningEdit] =
        useState<Opened<PlanningEdit>>(CLOSED);
    const [entry, setEntry] = useState<Opened<string>>(CLOSED);
    const [scheduling, setScheduling] = useState(false);
    const [closing, setClosing] = useState(false);
    const [opening, setOpening] = useState(false);
    const [reopening, setReopening] = useState(false);
    const [reason, setReason] = useState('');
    const [reasonError, setReasonError] = useState<string | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [archived, setArchived] = useState(false);
    const [archiveError, setArchiveError] = useState<string | null>(null);
    const [reminding, setReminding] = useState(false);
    // Terminplan (#66, U28): eigenes Formular, Reihenfolge nur als Hinweis
    const schedule = useForm<
        ScheduleFormData & {
            lock_version: number;
            schedule_notes: ScheduleNotes;
        }
    >(scheduleData(round));
    const form = useForm<RoundFormData & { lock_version: number }>(
        roundData(round),
    );
    const dates = allDates(round);
    const checks = round.schedule_checks;
    const scheduleEntries = scheduleItems(
        printSheet.entries,
        printSheet.holidays,
        round.schedule_steps,
    );
    const [detail, setDetail] = useState<Opened<string>>(CLOSED);
    const detailItem = scheduleEntries.find((i) => i.key === detail.value);
    const complete = planning.points.every((p) => p.state === 'confirmed');
    const canOpen = canOpenClose && draft && !round.access_ended;
    const editPlanning = (value: PlanningEdit) =>
        setPlanningEdit(opened(value));
    const editRound = (part: 'year' | 'deadlines') => {
        form.setData(roundData(round));
        form.clearErrors();
        setEditing(part);
    };
    const editSchedule = () => {
        schedule.setData(scheduleData(round));
        schedule.clearErrors();
        setScheduling(true);
    };

    const askReopen = () => {
        setReason('');
        setReasonError(null);
        setReopening(true);
    };
    const askDelete = () => {
        setArchived(false);
        setArchiveError(null);
        setDeleting(true);
    };
    const schedulePlan = (
        <div className="flex flex-col gap-4">
            <ScheduleHints hints={round.schedule_hints} />
            <ScheduleChecks
                checks={checks.filter((c) => !c.confirmed)}
                onReview={(check) => setDetail(opened(check.key))}
            />
            <ScheduleBoard
                entries={printSheet.entries}
                checks={checks}
                steps={round.schedule_steps}
                holidays={printSheet.holidays}
                sheet={printSheet}
                notes={round.schedule_notes !== undefined}
                missing={Object.keys(dates).filter((key) => !dates[key])}
                onEdit={editable ? (key) => setEntry(opened(key)) : undefined}
                onEditAll={editable ? editSchedule : undefined}
            />
            <ParentDatesCard round={round} editable={editable} />
        </div>
    );
    /** Knöpfe im Kopfband, Stil «Klassisch» */
    const bandActions = (
        <>
            {canRemind && isAccessible(round) ? (
                <Button variant="outline" onClick={() => setReminding(true)}>
                    Offene Klassen erinnern …
                </Button>
            ) : null}
            {canOpen ? (
                <Button
                    disabled={!complete}
                    aria-describedby={complete ? undefined : 'eroeffnen-grund'}
                    onClick={() => setOpening(true)}
                >
                    Einschulung eröffnen …
                </Button>
            ) : null}
            {canOpenClose && !closed && !draft ? (
                <Button variant="destructive" onClick={() => setClosing(true)}>
                    Einschulung abschliessen …
                </Button>
            ) : null}
            {canOpenClose && closed ? (
                <Button variant="outline" onClick={askReopen}>
                    Wieder öffnen …
                </Button>
            ) : null}
        </>
    );

    return (
        <AdminLayout>
            <Head title={round.name} />
            <PictureHero
                eyebrow="Sekundarschule"
                title={round.name}
                picture="school"
                badges={<Badge variant="outline">{round.status_label}</Badge>}
                action={classic ? bandActions : undefined}
                tools={
                    <DropdownMenu
                        label="Schuljahr wählen"
                        align="end"
                        triggerClassName={buttonClasses(
                            classic
                                ? { variant: 'outline', className: 'size-full' }
                                : { variant: 'ghost' },
                        )}
                        trigger={
                            <>
                                <CalendarDays className="size-4" aria-hidden />
                                {
                                    rounds.find((r) => r.id === round.id)
                                        ?.school_year
                                }
                            </>
                        }
                        items={[
                            ...rounds.map((r) => ({
                                id: r.id,
                                label:
                                    r.id === round.id
                                        ? `${r.school_year} (gewählt)`
                                        : r.school_year,
                                onSelect: () =>
                                    router.visit(
                                        `/verwaltung/einschulungen/${r.id}`,
                                    ),
                            })),
                            {
                                id: 'alle',
                                label: 'Alle Schuljahre',
                                separatorBefore: true,
                                onSelect: () =>
                                    router.visit('/verwaltung/einschulungen'),
                            },
                            ...(canWrite
                                ? [
                                      {
                                          id: 'neu',
                                          label: 'Neues Schuljahr anlegen',
                                          onSelect: () =>
                                              router.visit(
                                                  '/verwaltung/einschulungen?neu=1',
                                              ),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                }
            />
            {classic && canOpen && !complete ? (
                <p
                    id="eroeffnen-grund"
                    className="text-right text-sm text-muted-foreground"
                >
                    Eröffnen geht, sobald alle Punkte der Planung bestätigt
                    sind.
                </p>
            ) : null}
            <PlanningNotices
                round={round}
                canOpenClose={canOpenClose}
                identClosingPendingSince={identClosingPendingSince}
                identClosedFirst={identClosedFirst}
                onConfirmState={() => setConfirmingState(true)}
            />
            {classic ? (
                <PlanningClassic
                    round={round}
                    planning={planning}
                    nextStep={nextStep}
                    nextStepLink={nextStepLink}
                    entries={printSheet.entries}
                    dataDeletion={dataDeletion}
                    schedule={schedulePlan}
                    onEditPlanning={editPlanning}
                    onEditRound={editable ? editRound : undefined}
                    onDelete={askDelete}
                />
            ) : (
                <PageTabs
                    label="Bereiche der Planung"
                    value={tab}
                    onChange={setTab}
                    tabs={[
                        {
                            id: 'uebersicht',
                            title: 'Übersicht',
                            content: (
                                <PlanningOverview
                                    roundId={round.id}
                                    lockVersion={round.lock_version}
                                    draft={draft}
                                    planning={planning}
                                    nextStep={nextStep}
                                    nextStepLink={nextStepLink}
                                    entries={printSheet.entries}
                                    onEdit={editPlanning}
                                    onOpenSchedule={() => setTab('terminplan')}
                                    onOpen={
                                        canOpen
                                            ? () => setOpening(true)
                                            : undefined
                                    }
                                    complete={complete}
                                />
                            ),
                        },
                        {
                            id: 'terminplan',
                            title: 'Terminplan',
                            content: schedulePlan,
                        },
                        {
                            id: 'einstellungen',
                            title: 'Einstellungen',
                            content: (
                                <PlanningSettings
                                    round={round}
                                    planning={planning}
                                    dataDeletion={dataDeletion}
                                    complete={complete}
                                    onEditRound={
                                        editable ? editRound : undefined
                                    }
                                    onEditPlanning={
                                        planning.editable
                                            ? editPlanning
                                            : undefined
                                    }
                                    onRemind={
                                        canRemind
                                            ? () => setReminding(true)
                                            : undefined
                                    }
                                    onOpen={
                                        canOpen
                                            ? () => setOpening(true)
                                            : undefined
                                    }
                                    onClose={
                                        canOpenClose && !closed && !draft
                                            ? () => setClosing(true)
                                            : undefined
                                    }
                                    onReopen={
                                        canOpenClose && closed
                                            ? askReopen
                                            : undefined
                                    }
                                    onDelete={askDelete}
                                />
                            ),
                        },
                    ]}
                />
            )}

            {planningEdit.value !== null ? (
                <PlanningSheets
                    key={planningEdit.n}
                    open={planningEdit.open}
                    roundId={round.id}
                    lockVersion={round.lock_version}
                    planning={planning}
                    editing={planningEdit.value}
                    onClose={() => setPlanningEdit(shut)}
                />
            ) : null}
            {detailItem ? (
                <ScheduleDetailSheet
                    key={`detail-${detail.n}`}
                    open={detail.open}
                    item={detailItem}
                    step={round.schedule_steps[detailItem.key]}
                    check={checks.find((c) => c.key === detailItem.key)}
                    onClose={() => setDetail(shut)}
                    editing={
                        editable
                            ? {
                                  roundId: round.id,
                                  lockVersion: round.lock_version,
                                  onEdit: () => {
                                      setDetail(shut);
                                      setEntry(opened(detailItem.key));
                                  },
                              }
                            : undefined
                    }
                />
            ) : null}
            {entry.value !== null ? (
                <ScheduleEntrySheet
                    key={entry.n}
                    open={entry.open}
                    roundId={round.id}
                    lockVersion={round.lock_version}
                    entryKey={entry.value}
                    dates={dates}
                    notes={round.schedule_notes ?? {}}
                    onClose={() => setEntry(shut)}
                />
            ) : null}
            <EditSheet
                open={editing !== null}
                onClose={() => setEditing(null)}
                title={
                    editing === 'year'
                        ? 'Schuljahr und Bezeichnung'
                        : 'Fristen und Erinnerung'
                }
                changed={hasChanges(form.data, roundData(round))}
                loading={form.processing}
                onSave={() =>
                    form.put(`/verwaltung/einschulungen/${round.id}`, {
                        preserveScroll: true,
                        onSuccess: () => setEditing(null),
                    })
                }
            >
                <SheetError
                    errors={form.errors}
                    fields={
                        editing === 'year'
                            ? ['school_year_start', 'name']
                            : [
                                  'submission_due_on',
                                  'second_submission_due_on',
                                  'links_valid_until_on',
                                  'placement_requests_due_on',
                                  'reminder_days_before',
                              ]
                    }
                />
                <RoundFields
                    part={editing ?? undefined}
                    data={form.data}
                    errors={form.errors}
                    setData={(key, value) => form.setData(key, value)}
                    yearFixed={!draft}
                />
                {editing === 'deadlines' ? (
                    <ApplyDefaultsButton
                        onClick={() =>
                            form.setData((data) =>
                                withDefaults(data, defaultDates),
                            )
                        }
                    />
                ) : null}
            </EditSheet>
            <EditSheet
                open={scheduling}
                onClose={() => setScheduling(false)}
                title="Terminplan bearbeiten"
                description="Termine nach der Handreichung der Volksschule. Weicht die Reihenfolge ab, erscheint ein Hinweis; gespeichert wird trotzdem."
                changed={hasChanges(schedule.data, scheduleData(round))}
                loading={schedule.processing}
                onSave={() =>
                    schedule.put(
                        `/verwaltung/einschulungen/${round.id}/terminplan`,
                        {
                            preserveScroll: true,
                            onSuccess: () => setScheduling(false),
                        },
                    )
                }
            >
                <SheetError
                    errors={schedule.errors}
                    fields={[
                        ...SCHEDULE_FIELDS,
                        ...DEADLINE_NOTE_FIELDS,
                    ].flatMap((f) => [f.key, `schedule_notes.${f.key}`])}
                />
                <ApplyDefaultsButton
                    notes
                    onClick={() =>
                        schedule.setData((data) => ({
                            ...withDefaults(data, defaultDates),
                            schedule_notes: withDefaultNotes(
                                data.schedule_notes,
                                defaultNotes ?? {},
                            ),
                        }))
                    }
                />
                <ScheduleFields
                    data={schedule.data}
                    errors={schedule.errors}
                    setData={(key, value) => schedule.setData(key, value)}
                    notes={schedule.data.schedule_notes}
                    setNote={(key, value) =>
                        schedule.setData('schedule_notes', {
                            ...schedule.data.schedule_notes,
                            [key]: value,
                        })
                    }
                />
            </EditSheet>
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Übertrittsdaten löschen?"
                description="Das lässt sich nicht rückgängig machen."
                confirmLabel="Endgültig löschen"
                tone="destructive"
                onConfirm={() => {
                    if (!archived) {
                        setArchiveError(
                            'Bitte bestätigen, dass die Daten übernommen sind.',
                        );
                        return;
                    }
                    router.delete(
                        `/verwaltung/einschulungen/${round.id}/uebertrittsdaten`,
                        { data: { confirm: true, archived: true } },
                    );
                    setDeleting(false);
                }}
            >
                <div className="flex flex-col gap-3 text-sm">
                    <p>
                        Gelöscht werden alle Kinder dieser Einschulung mit
                        Formular, Eltern, Beilage «Fördermassnahmen»,
                        Zuteilungsentscheiden und Unterschriften, dazu die
                        internen Hinweise je Termin.
                    </p>
                    <p>
                        Es bleiben Kinder mit laufendem Rekurs und Kinder, deren
                        Dokument beim Signaturdienst noch nicht gelöscht ist.
                        Ist ein Auskunftsbegehren hängig, bitte zuerst die
                        Auskunft erteilen.
                    </p>
                    <Checkbox
                        id="uebertrittsdaten-archiviert"
                        label="Ich bestätige: Die Daten und Zuteilungsentscheide sind in die Schulverwaltungsanwendung übernommen; dort werden sie archiviert."
                        checked={archived}
                        error={archiveError ?? undefined}
                        onChange={(e) => {
                            setArchived(e.target.checked);
                            setArchiveError(null);
                        }}
                    />
                </div>
            </AlertDialog>
            <AlertDialog
                open={opening}
                onOpenChange={setOpening}
                title="Einschulung eröffnen?"
                description={`Danach können Sie Schulgemeinden und Klassenlehrpersonen einladen. Der Zugang endet mit dem Abschluss, spätestens mit dem Beginn des Sek-Schuljahres am ${formatDate(round.access_ends_on)}. Das Schuljahr lässt sich danach nicht mehr ändern, und die Einschulung lässt sich nicht auf «Vorbereitet» zurücksetzen.`}
                confirmLabel="Eröffnen"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/eroeffnen`,
                        { confirm: true, lock_version: round.lock_version },
                    );
                    setOpening(false);
                }}
            />
            <AlertDialog
                open={confirmingState}
                onOpenChange={setConfirmingState}
                title="Stand nach dem Zurückspielen bestätigen?"
                description="Alle Zugänge aus der Sicherung gelten danach wieder, auch solche, die seither beendet und noch nicht erneut widerrufen wurden. Prüft auch die Vermerke «keine Zustellung» bei den Eltern und «Kontaktangaben geschützt» bei den Kindern: Spätere fehlen. Das Bestätigen wird protokolliert."
                confirmLabel="Stand bestätigen"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/stand-bestaetigen`,
                        { confirm: true, lock_version: round.lock_version },
                    );
                    setConfirmingState(false);
                }}
            />
            <AlertDialog
                open={reopening}
                onOpenChange={setReopening}
                title="Einschulung wieder öffnen?"
                description={`Die Angaben lassen sich danach wieder ändern. ${
                    round.access_ended
                        ? 'Schulgemeinden, Klassenlehrpersonen und Eltern erhalten keinen Zugang mehr, weil das Sek-Schuljahr begonnen hat.'
                        : 'Frühere Zugänge bleiben beendet. Bei Bedarf können Sie Klassenlehrpersonen und Schulgemeinden einzeln neu einladen; Eltern erhalten keinen Zugang mehr.'
                } Nach 30 Tagen schliesst die Einschulung von selbst. Das Wiederöffnen wird mit dem Grund protokolliert.`}
                confirmLabel="Wieder öffnen"
                onConfirm={() => {
                    if (reason === '') {
                        setReasonError('Bitte einen Grund wählen.');
                        return;
                    }
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/wieder-oeffnen`,
                        {
                            confirm: true,
                            reason,
                            lock_version: round.lock_version,
                        },
                    );
                    setReopening(false);
                }}
            >
                <RadioGroup
                    legend="Grund"
                    name="reason"
                    required
                    value={reason}
                    onChange={(value) => {
                        setReason(value);
                        setReasonError(null);
                    }}
                    error={reasonError ?? undefined}
                    options={reopenReasons}
                />
            </AlertDialog>
            <AlertDialog
                open={closing}
                onOpenChange={setClosing}
                title="Einschulung abschliessen?"
                description={closingDescription(round)}
                confirmLabel="Abschliessen"
                tone="destructive"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/abschliessen`,
                        { confirm: true, lock_version: round.lock_version },
                    );
                    setClosing(false);
                }}
            />
            <AlertDialog
                open={reminding}
                onOpenChange={setReminding}
                title="Offene Klassen erinnern?"
                description="Alle Klassenlehrpersonen mit offenen Formularen und gültigem Link erhalten eine E-Mail ohne Kindernamen. Wer heute schon erinnert wurde, erhält keine weitere."
                confirmLabel="Erinnern"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/erinnerungen`,
                    );
                    setReminding(false);
                }}
            >
                <MailPreview mails={[{ template: 'erinnerung-klp' }]} />
            </AlertDialog>
        </AdminLayout>
    );
}
