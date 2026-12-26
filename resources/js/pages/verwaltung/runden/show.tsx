import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    AlertDialog,
    Button,
    Checkbox,
    buttonClasses,
    Dialog,
    RadioGroup,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import {
    ApplyDefaultsButton,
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
import SchedulePrint from '@/components/schedule-print';
import type { ScheduleSheetHead } from '@/components/schedule-print';
import type { Holiday } from '@/components/month-calendar';
import type { ScheduleEntry } from '@/lib/schedule-format';
import MunicipalityDeliveries, {
    type DeliveryMunicipality,
} from '@/components/municipality-deliveries';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { kinder } from '@/lib/kinder';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type Round = {
    id: string;
    name: string;
    school_year_start: number;
    school_year: string;
    submission_due_on: string;
    second_submission_due_on: string | null;
    links_valid_until_on: string;
    placement_requests_due_on: string | null;
    reminder_days_before: number | null;
    status: string;
    status_label: string;
    /** Zugang der Gemeinden, Lehrpersonen und Eltern (#510) */
    access_ends_on: string;
    access_ended: boolean;
    /** nach dem Abschluss für Korrekturen wieder geöffnet, schliesst selbsttätig */
    reopened: boolean;
    /** gesperrt nach dem Zurückspielen einer Sicherung, bis der Stand bestätigt ist */
    held_since: string | null;
    held_backup_at: string | null;
    reopening_ends_on: string | null;
    last_access_on: string;
    lock_version: number;
    open_students_count: number;
    /** laufende digitale Unterschriften, ohne Rückseite (#513, Auflage 1527) */
    running_signatures_count: number;
    closed_at: string | null;
    schedule: Record<keyof ScheduleFormData, string | null>;
    schedule_hints: string[];
    /** interne Hinweise (#573): nur mit `transition_rounds.write` */
    schedule_notes?: ScheduleNotes;
    /** alle Termine chronologisch mit Warnung Ferien/Wochenende (#329) */
    schedule_list?: {
        key: string;
        label: string;
        date: string;
        warning: string | null;
        note?: string | null;
    }[];
    delivery_default_due: string;
};

type Municipality = DeliveryMunicipality;

type ImportRun = {
    id: string;
    municipality: string;
    status: string;
    created_at: string | null;
    row_count: number;
    error_count: number;
    duplicate_count: number;
    created_count: number;
};

/** Export der eingeteilten Lernenden (#116): nur Zahlen, nur mit Recht */
type ExportCounts = {
    exportable: number;
    not_entering: number;
    without_placement: number;
};

/** Importdateien für CMI und Escola (#142): nur ob verfügbar, nur mit Recht */
type EscolaFile = { available: boolean };

/** Zielsysteme der Importdateien (#142) */
const ESCOLA_FILE_FORMATS = [
    {
        format: 'cmi',
        label: 'Für CMI (103 Spalten)',
        hint: 'Spalten wie die Vorlage der Sek «SUS Eintritt (CMI Import)»; mit Sek-Schulhaus, Sek-Klasse und Abteilung.',
    },
    {
        format: 'escola',
        label: 'Für Escola (65 Spalten)',
        hint: 'Spalten wie der Escola-Export der Primar; Klasse = Sek-Klasse, ohne Abteilung.',
    },
] as const;

const EXPORT_COLUMNS = [
    'Registry-ID',
    'Escola-ID',
    'Nachname',
    'Vorname',
    'Geburtsdatum',
    'Abteilung',
    'Primarschule',
    'Klasse Primar',
    'Schulhaus Sek',
    'Klasse Sek',
];

const IMPORT_STATUS: Record<string, string> = {
    mapping: 'Spalten zuordnen',
    preview: 'Vorschau',
    applied: 'Übernommen',
    discarded: 'Verworfen',
};

/** Formular «Einschulung bearbeiten» aus dem geladenen Stand, auch bei jedem Öffnen des Dialogs. */
function roundData(round: Round): RoundFormData & { lock_version: number } {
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
    round: Round,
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

/**
 * V2 Einschulung: Angaben, Stand je Gemeinde, Importe (Stories B1, A1); Erinnerungen (G2) und Abschluss mit
 * Bestätigung (H2). Eröffnen, Abschliessen und Wiederöffnen sind eigene Aktionen (#510). Abgeschlossen: nur lesen.
 */
export default function RoundShow({
    round,
    municipalities,
    default_dates: defaultDates,
    default_notes: defaultNotes,
    print_sheet: printSheet,
    imports,
    reopen_reasons: reopenReasons,
    ident_closing_pending_since: identClosingPendingSince,
    ident_closed_first: identClosedFirst,
    export: exportCounts,
    escola_file: escolaFile,
    data_deletion: dataDeletion,
    next_step: nextStep,
}: {
    round: Round;
    municipalities: Municipality[];
    /** Standardwerte für das Schuljahr dieser Einschulung (#562) */
    default_dates: DefaultDates;
    default_notes?: ScheduleNotes;
    print_sheet: ScheduleSheetHead & {
        entries: ScheduleEntry[];
        holidays: Holiday[];
    };
    imports: ImportRun[];
    reopen_reasons: { value: string; label: string }[];
    /** Tag des Abschlusses, solange ihn EduKSX-Ident nicht bestätigt hat */
    ident_closing_pending_since: string | null;
    /** In EduKSX-Ident abgeschlossen, hier noch offen */
    ident_closed_first: boolean;
    export: ExportCounts | null;
    escola_file: EscolaFile | null;
    data_deletion: {
        proposed_on: string;
        due: boolean;
        count: number;
    } | null;
    next_step: string | null;
}) {
    const { auth, features } = usePage<SharedProps>().props;
    // Klasseneinteilung ruht in der Januar-Fassung (#344): keine Schaltfläche, Dateien ohne Schulhaus und Klasse
    const classAssignment = features?.class_assignment === true;
    const canWrite = auth?.can['transition_rounds.write'] === true;
    const canOpenClose = auth?.can['transition_rounds.open_close'] === true;
    const canImport = auth?.can['imports.write'] === true;
    const canRemind = auth?.can['invitations.write'] === true;
    const canInvite = auth?.can['primary_offices.invite'] === true;
    // ZE2-Gespräche (#114) und Rekurse/Wünsche (#115): Links nur mit Recht
    const canSecondTalks =
        auth?.can['second_talks.write'] === true &&
        auth?.can['placement_decisions.read_sensitive'] === true;
    const canWishes = auth?.can['placement_wishes.write'] === true;
    // Klasseneinteilung (#31): Einteilen nur mit «Einteilen» und «Zuteilung lesen» (Auflage 522), sonst nur die
    // Übersicht mit Kinderzahlen
    const canClassAssignment =
        auth?.can['class_assignments.write'] === true &&
        auth?.can['placement_decisions.read_sensitive'] === true;
    const closed = round.status === 'closed';
    const draft = round.status === 'draft';
    const held = round.held_since !== null;
    const accessible = round.status === 'open' && !round.access_ended && !held;
    const [confirmingState, setConfirmingState] = useState(false);
    const [editing, setEditing] = useState(false);
    const [closing, setClosing] = useState(false);
    const [opening, setOpening] = useState(false);
    const [reopening, setReopening] = useState(false);
    const [reason, setReason] = useState('');
    const [reasonError, setReasonError] = useState<string | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [archived, setArchived] = useState(false);
    const [archiveError, setArchiveError] = useState<string | null>(null);
    const [reminding, setReminding] = useState(false);
    const [scheduling, setScheduling] = useState(false);
    // Terminplan (#66, U28): eigenes Formular, Reihenfolge nur als Hinweis
    const schedule = useForm<
        ScheduleFormData & {
            lock_version: number;
            schedule_notes: ScheduleNotes;
        }
    >(scheduleData(round));
    const showNotes = round.schedule_notes !== undefined;
    const scheduleList = round.schedule_list ?? [];
    const scheduleWarnings = scheduleList.filter((e) => e.warning !== null);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm<RoundFormData & { lock_version: number }>(
        roundData(round),
    );

    const submit = () => {
        form.put(`/verwaltung/einschulungen/${round.id}`, {
            onSuccess: () => setEditing(false),
        });
    };

    return (
        <AdminLayout>
            <Head title={round.name} />
            <PageBand
                title={round.name}
                back={{
                    href: '/verwaltung/einschulungen',
                    label: 'Vorbereitung und Planung',
                }}
                badges={
                    <>
                        <Badge variant="outline">{round.status_label}</Badge>
                        <Badge variant="outline">
                            Schuljahr {round.school_year}
                        </Badge>
                    </>
                }
                actions={
                    <>
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Ablauf
                        </Link>
                        {canImport && round.status !== 'closed' ? (
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/import`}
                                className={buttonClasses()}
                            >
                                Liste einlesen
                            </Link>
                        ) : null}
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/klassen`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Klassen und Zugänge
                        </Link>
                        {canSecondTalks ? (
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/ze2`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                ZE2-Gespräche
                            </Link>
                        ) : null}
                        {canWishes ? (
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/rekurse-wuensche`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Rekurse und Wünsche
                            </Link>
                        ) : null}
                        {classAssignment ? (
                            <Link
                                href={
                                    canClassAssignment
                                        ? `/verwaltung/einschulungen/${round.id}/klasseneinteilung`
                                        : `/verwaltung/einschulungen/${round.id}/klasseneinteilung/uebersicht`
                                }
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                {canClassAssignment
                                    ? 'Klasseneinteilung'
                                    : 'Übersicht Klasseneinteilung'}
                            </Link>
                        ) : null}
                        {canRemind && accessible ? (
                            <Button
                                variant="outline"
                                onClick={() => setReminding(true)}
                            >
                                Offene Klassen erinnern
                            </Button>
                        ) : null}
                        {canWrite && !closed ? (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    form.setData(roundData(round));
                                    form.clearErrors();
                                    setEditing(true);
                                }}
                            >
                                Bearbeiten
                            </Button>
                        ) : null}
                        {canOpenClose && draft && !round.access_ended ? (
                            <Button onClick={() => setOpening(true)}>
                                Einschulung eröffnen
                            </Button>
                        ) : null}
                        {canOpenClose && held ? (
                            <Button onClick={() => setConfirmingState(true)}>
                                Stand bestätigen …
                            </Button>
                        ) : null}
                        {canOpenClose && closed ? (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    setReason('');
                                    setReasonError(null);
                                    setReopening(true);
                                }}
                            >
                                Wieder öffnen …
                            </Button>
                        ) : null}
                        {canOpenClose && !closed ? (
                            <Button
                                variant="destructive"
                                onClick={() => setClosing(true)}
                            >
                                Einschulung abschliessen
                            </Button>
                        ) : null}
                    </>
                }
            >
                {nextStep ? (
                    <p>
                        Nächster Schritt: {nextStep} –{' '}
                        <Link
                            href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                            className="underline underline-offset-4"
                        >
                            zum Ablauf
                        </Link>
                    </p>
                ) : null}
            </PageBand>
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen
                    {round.closed_at ? ` (${formatDate(round.closed_at)})` : ''}
                    . Alle Angaben sind nur noch lesbar, die Links der
                    Klassenlehrpersonen gelten nicht mehr.
                </Alert>
            ) : null}
            {identClosingPendingSince ? (
                <Alert variant="warning">
                    Der Abschluss vom {formatDate(identClosingPendingSince)} ist
                    in EduKSX-Ident noch nicht bestätigt. In der Registry gibt
                    es über EduKSX-Ident trotzdem keinen Zugang mehr. Die
                    Registry wiederholt die Meldung.
                </Alert>
            ) : null}
            {round.reopened ? (
                <Alert variant="info">
                    Die Einschulung ist für Korrekturen wieder geöffnet. Sie
                    schliesst nach dem {formatDate(round.reopening_ends_on)} von
                    selbst.
                    {round.access_ended
                        ? ''
                        : ' Frühere Zugänge bleiben beendet. Klassenlehrpersonen und Schulgemeinden lassen sich nur einzeln neu einladen, Eltern erhalten keinen Zugang mehr.'}
                </Alert>
            ) : null}
            {held ? (
                <Alert
                    variant="warning"
                    title="Gesperrt nach dem Zurückspielen einer Sicherung"
                >
                    <p>
                        Am {formatDate(round.held_since)} wurde eine Sicherung
                        zurückgespielt
                        {round.held_backup_at
                            ? ` (Stand: ${round.held_backup_at}).`
                            : '. Ihren Stand kennt der Betrieb.'}{' '}
                        Was seither geändert wurde, fehlt hier. Schulgemeinden,
                        Klassenlehrpersonen und Eltern haben keinen Zugang, und
                        es gehen keine Mails zur Einschulung an sie, bis der
                        Stand bestätigt ist.
                    </p>
                    <p className="mt-2">Bitte vorher prüfen und nachtragen:</p>
                    <ul className="list-disc pl-5">
                        <li>
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/klassen`}
                                className="underline"
                            >
                                Klassen und Zugänge
                            </Link>
                            : widerrufene Links, geänderte Adressen
                        </li>
                        {auth?.can['parent_access.write'] === true ? (
                            <li>
                                <Link
                                    href={`/verwaltung/einschulungen/${round.id}/elternzugaenge`}
                                    className="underline"
                                >
                                    Elternzugänge
                                </Link>
                                : widerrufene Zugänge, Vermerke «kein
                                Elternzugang»
                            </li>
                        ) : null}
                        <li>
                            bei den Kindern: Vermerke «keine Zustellung», «nicht
                            eintretend»
                        </li>
                        <li>
                            Schulgemeinden: seither gesperrte Konten der
                            Primar-Verwaltung wieder sperren
                        </li>
                        <li>
                            Digitale Unterschriften: Beim Dienst laufende
                            Aufträge laufen weiter; noch nicht versendete bitte
                            nach dem Bestätigen neu senden
                        </li>
                    </ul>
                    <p className="mt-2">
                        Der Betrieb gibt eine Liste der seither beendeten
                        Zugänge. War die Einschulung schon abgeschlossen, bitte
                        erneut abschliessen, statt den Stand zu bestätigen.
                        {canOpenClose
                            ? ''
                            : ' Bestätigen kann eine Person mit dem Recht «Übertritt eröffnen, abschliessen und wieder öffnen».'}
                    </p>
                </Alert>
            ) : null}
            {draft && !round.access_ended ? (
                <Alert variant="info">
                    Die Einschulung ist vorbereitet. Schulgemeinden und
                    Klassenlehrpersonen erhalten erst nach dem Eröffnen Zugang.
                    {canOpenClose
                        ? ''
                        : ' Eröffnen kann sie eine Person mit dem Recht «Übertritt eröffnen, abschliessen und wieder öffnen».'}
                </Alert>
            ) : null}
            {identClosedFirst ? (
                <Alert variant="warning">
                    In EduKSX-Ident ist dieser Übertritt schon abgeschlossen.
                    Zugänge über EduKSX-Ident gelten nicht mehr und leben nicht
                    wieder auf.{' '}
                    {held
                        ? 'Vermutlich war die Einschulung auch hier schon abgeschlossen. Bitte prüfen und erneut abschliessen.'
                        : 'Die Einschulung hier ist weiter offen; andere Zugänge gelten bis zum Abschluss.'}
                </Alert>
            ) : null}
            {!closed && round.access_ended ? (
                <Alert variant="warning">
                    {draft
                        ? `Das Sek-Schuljahr hat am ${formatDate(round.access_ends_on)} begonnen. Die Einschulung lässt sich nicht mehr eröffnen. Bitte das Schuljahr prüfen.`
                        : `Das Sek-Schuljahr hat am ${formatDate(round.access_ends_on)} begonnen. Schulgemeinden, Klassenlehrpersonen und Eltern haben keinen Zugang mehr. Bitte die Einschulung abschliessen.`}
                </Alert>
            ) : null}
            {errors.close ||
            errors.open ||
            errors.reopen ||
            errors.restored ||
            errors.reason ||
            errors.reminder ||
            errors.round ||
            errors.archived ||
            errors.confirm ? (
                <Alert variant="destructive" announce>
                    {errors.close ??
                        errors.open ??
                        errors.reopen ??
                        errors.restored ??
                        errors.reason ??
                        errors.reminder ??
                        errors.round ??
                        errors.archived ??
                        errors.confirm}
                </Alert>
            ) : null}
            <PageSection
                title="Angaben"
                columns={1}
                description={<p>Schuljahr, Status, Fristen und Erinnerung.</p>}
            >
                <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                    <dt className="font-medium">Schuljahr</dt>
                    <dd>{round.school_year}</dd>
                    <dt className="font-medium">Status</dt>
                    <dd>{round.status_label}</dd>
                    <dt className="font-medium">Zugang für andere</dt>
                    <dd>
                        {accessible && round.reopened
                            ? `nur neu eingeladene Personen, spätestens bis ${formatDate(round.last_access_on)}`
                            : accessible
                              ? `Schulgemeinden, Klassenlehrpersonen und Eltern: endet mit dem Abschluss, spätestens am ${formatDate(round.access_ends_on)}`
                              : 'keiner'}
                    </dd>
                    <dt className="font-medium">Frist ZE1</dt>
                    <dd>{formatDate(round.submission_due_on)}</dd>
                    <dt className="font-medium">Frist ZE2</dt>
                    <dd>{formatDate(round.second_submission_due_on)}</dd>
                    <dt className="font-medium">Links gültig bis</dt>
                    <dd>{formatDate(round.links_valid_until_on)}</dd>
                    <dt className="font-medium">Frist Einteilungsgesuche</dt>
                    <dd>{formatDate(round.placement_requests_due_on)}</dd>
                    <dt className="font-medium">Erinnerung</dt>
                    <dd>
                        {round.reminder_days_before === null
                            ? 'keine automatische'
                            : `${round.reminder_days_before} Tage vor der Frist`}
                    </dd>
                    <dt className="font-medium">Formulare offen</dt>
                    <dd>{round.open_students_count}</dd>
                </dl>
            </PageSection>

            <PageSection
                title="Terminplan"
                columns={1}
                description={
                    <>
                        <p>Termine nach der Handreichung der Volksschule.</p>
                        <div>
                            {canWrite && !closed ? (
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        schedule.setData(scheduleData(round));
                                        schedule.clearErrors();
                                        setScheduling(true);
                                    }}
                                >
                                    Terminplan bearbeiten
                                </Button>
                            ) : null}
                        </div>
                    </>
                }
            >
                {round.schedule_hints.length > 0 ? (
                    <Alert variant="warning" title="Bitte Reihenfolge prüfen">
                        <ul className="list-disc pl-5">
                            {round.schedule_hints.map((hint) => (
                                <li key={hint}>{hint}</li>
                            ))}
                        </ul>
                        <p className="mt-1">
                            Der Terminplan ist trotzdem gespeichert.
                        </p>
                    </Alert>
                ) : null}
                {scheduleWarnings.length > 0 ? (
                    <Alert
                        variant="warning"
                        title="Termine in den Ferien oder am Wochenende"
                    >
                        <ul className="list-disc pl-5">
                            {scheduleWarnings.map((e) => (
                                <li key={e.key}>
                                    {`«${e.label}» (${formatDate(e.date)}) ${e.warning}.`}
                                </li>
                            ))}
                        </ul>
                        <p className="mt-1">
                            Die Ferien pflegt die Administration unter
                            Einstellungen › Stufenübertritt.
                        </p>
                    </Alert>
                ) : null}
                {scheduleList.length === 0 ? (
                    <p className="text-sm">Noch keine Termine erfasst.</p>
                ) : (
                    <Table scrollLabel="Termine chronologisch">
                        <TableCaption className="sr-only">
                            Termine chronologisch
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Datum</TableHead>
                                <TableHead>Termin</TableHead>
                                <TableHead>Hinweis</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {scheduleList.map((e) => (
                                <TableRow key={e.key}>
                                    <TableCell className="whitespace-nowrap">
                                        {formatDate(e.date)}
                                    </TableCell>
                                    <TableCell>{e.label}</TableCell>
                                    <TableCell>
                                        {e.note}
                                        {e.warning ? (
                                            <span className="block">
                                                {`Achtung: ${e.warning}`}
                                            </span>
                                        ) : null}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                <SchedulePrint
                    head={printSheet}
                    entries={printSheet.entries}
                    holidays={printSheet.holidays}
                    notes={showNotes}
                />
            </PageSection>

            <MunicipalityDeliveries
                municipalities={municipalities}
                canInvite={canInvite && accessible}
            />

            <PageSection
                title="Importe"
                panel={false}
                description={<p>Eingelesene Listen dieser Einschulung.</p>}
            >
                <TablePanel>
                    <Table scrollLabel="Importe">
                        <TableCaption>Importe dieser Einschulung</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Schulgemeinde</TableHead>
                                <TableHead>Datum</TableHead>
                                <TableHead numeric>Zeilen</TableHead>
                                <TableHead numeric>Fehler</TableHead>
                                <TableHead numeric>Dubletten</TableHead>
                                <TableHead numeric>Neu</TableHead>
                                <TableHead>Stand</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {imports.length === 0 ? (
                                <TableEmpty colSpan={7}>
                                    Für diese Einschulung ist noch keine Liste
                                    eingelesen.
                                </TableEmpty>
                            ) : (
                                imports.map((run) => (
                                    <TableRow key={run.id}>
                                        <TableCell>
                                            {run.municipality}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(run.created_at)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {run.row_count}
                                        </TableCell>
                                        <TableCell numeric>
                                            {run.error_count}
                                        </TableCell>
                                        <TableCell numeric>
                                            {run.duplicate_count}
                                        </TableCell>
                                        <TableCell numeric>
                                            {run.created_count}
                                        </TableCell>
                                        <TableCell>
                                            {run.status === 'mapping' ||
                                            run.status === 'preview' ? (
                                                <Link
                                                    href={`/verwaltung/importe/${run.id}/${run.status === 'mapping' ? 'zuordnung' : 'vorschau'}`}
                                                    className="underline underline-offset-4"
                                                >
                                                    {IMPORT_STATUS[run.status]}
                                                </Link>
                                            ) : (
                                                IMPORT_STATUS[run.status]
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>

            {exportCounts !== null ? (
                <PageSection
                    title="Export der eingeteilten Lernenden (CSV)"
                    columns={1}
                    description={
                        <SectionNote>
                            Die Spalten «Schulhaus Sek» und «Klasse Sek» kommen
                            aus der Schulhaus- und Klasseneinteilung (Schritt
                            11). Sie bleiben leer für Kinder, die noch nicht
                            eingeteilt sind, bzw. «Klasse Sek» für Kinder, deren
                            Klasse noch offen ist.
                        </SectionNote>
                    }
                >
                    {exportCounts.exportable === 0 ? (
                        <p>
                            Noch kein Kind hat eine massgebende Abteilung. Der
                            Export ist möglich, sobald Abteilungen festgelegt
                            sind.
                        </p>
                    ) : (
                        <p>
                            Für den Import in Escola. Die Datei enthält{' '}
                            {kinder(exportCounts.exportable)} der Einschulung «
                            {round.name}» mit massgebender Abteilung. Nicht
                            enthalten: Kinder «nicht eintretend» oder «nicht
                            einzuteilen» ({exportCounts.not_entering}) und
                            Kinder ohne massgebende Abteilung (
                            {exportCounts.without_placement}).
                        </p>
                    )}
                    <div className="text-sm">
                        <p id="export-columns">Spalten:</p>
                        <ul
                            aria-labelledby="export-columns"
                            className="list-disc pl-5"
                        >
                            {EXPORT_COLUMNS.map((column) => (
                                <li key={column}>{column}</li>
                            ))}
                        </ul>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Die Datei zeigt den aktuellen Stand; die Abteilung kann
                        sich durch Schulpflege oder Rekurs noch ändern.
                    </p>
                    {exportCounts.exportable > 0 ? (
                        <>
                            <p
                                id="export-privacy"
                                className="text-sm text-muted-foreground"
                            >
                                Die Datei enthält Personendaten. Nur auf
                                schuleigenen Geräten bzw. Ablagen speichern,
                                nicht per E-Mail versenden und nach dem Import
                                löschen. Der Download wird protokolliert.
                            </p>
                            <div>
                                <a
                                    href={`/verwaltung/einschulungen/${round.id}/export/einteilung.csv`}
                                    download
                                    aria-describedby="export-privacy"
                                    className={buttonClasses({
                                        variant: 'outline',
                                    })}
                                >
                                    Export herunterladen (CSV)
                                </a>
                            </div>
                        </>
                    ) : null}
                </PageSection>
            ) : null}

            {dataDeletion !== null ? (
                <PageSection
                    title="Übertrittsdaten löschen"
                    columns={1}
                    description={
                        <SectionNote>
                            Die Schullaufbahn wird nicht über die Registry
                            geführt. Die Übertrittsdaten dieser Einschulung
                            werden deshalb hier von Hand gelöscht: nach dem
                            Abschluss der Einschulung, frühestens 30 Tage nach
                            Beginn des Sek-Schuljahrs.
                        </SectionNote>
                    }
                >
                    {dataDeletion.count === 0 ? (
                        <p>Zu dieser Einschulung sind keine Kinder erfasst.</p>
                    ) : dataDeletion.due ? (
                        <>
                            <p>
                                {dataDeletion.count === 1
                                    ? '1 Kind ist'
                                    : `${dataDeletion.count} Kinder sind`}{' '}
                                zum Löschen vorgeschlagen. Kinder mit laufendem
                                Rekurs bleiben.
                            </p>
                            <div>
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        setArchived(false);
                                        setArchiveError(null);
                                        setDeleting(true);
                                    }}
                                >
                                    Übertrittsdaten löschen
                                </Button>
                            </div>
                        </>
                    ) : (
                        <p>
                            Zum Löschen vorgeschlagen ab{' '}
                            {formatDate(dataDeletion.proposed_on)}.
                        </p>
                    )}
                </PageSection>
            ) : null}

            {escolaFile !== null ? (
                <PageSection
                    title="Importdateien für CMI und Escola (CSV)"
                    columns={1}
                    description={
                        <SectionNote>
                            Alle Angaben der Gemeindelisten der eintretenden
                            Kinder mit massgebender Abteilung, zum Einlesen in
                            CMI oder Escola.{' '}
                            {classAssignment
                                ? 'Mit Sek-Schulhaus und Sek-Klasse.'
                                : 'Die Spalten für Sek-Schulhaus und Sek-Klasse bleiben leer, weil die Klasseneinteilung nicht über die Registry läuft.'}{' '}
                            Enthält auch AHV-Nummer und besondere Angaben
                            (Konfession, ISR, Gesundheit, Ernährung). Die letzte
                            Spalte ist die Registry-ID (eindeutige Kennung des
                            Kindes).
                        </SectionNote>
                    }
                >
                    {escolaFile.available ? (
                        <>
                            <p
                                id="escola-file-privacy"
                                className="text-sm text-muted-foreground"
                            >
                                Die Datei enthält besonders schützenswerte
                                Personendaten. Nur auf schuleigenen Geräten bzw.
                                Ablagen speichern, nicht per E-Mail versenden
                                und nach dem Einlesen in CMI bzw. Escola
                                löschen. Der Download wird protokolliert. Die
                                PDFs eines Kindes tragen dieselbe Registry-ID im
                                Dateinamen.
                            </p>
                            <ul className="flex flex-col gap-3">
                                {ESCOLA_FILE_FORMATS.map((item) => (
                                    <li
                                        key={item.format}
                                        className="flex flex-col gap-1"
                                    >
                                        <div>
                                            <a
                                                href={`/verwaltung/einschulungen/${round.id}/export/${item.format}-import.csv`}
                                                download
                                                aria-describedby={`escola-file-${item.format} escola-file-privacy`}
                                                className={buttonClasses({
                                                    variant: 'outline',
                                                })}
                                            >
                                                {item.label}
                                            </a>
                                        </div>
                                        <p
                                            id={`escola-file-${item.format}`}
                                            className="text-sm text-muted-foreground"
                                        >
                                            {item.hint}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </>
                    ) : (
                        <p>
                            Die Importdateien stehen bereit, sobald die
                            Klasseneinteilung abgeschlossen ist.
                        </p>
                    )}
                </PageSection>
            ) : null}

            <Dialog
                open={editing}
                onOpenChange={setEditing}
                title="Einschulung bearbeiten"
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(form.data, roundData(round))}
                            onClick={submit}
                            loading={form.processing}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {form.errors.lock_version ? (
                        <Alert variant="destructive" announce>
                            {form.errors.lock_version}
                        </Alert>
                    ) : null}
                    <RoundFields
                        data={form.data}
                        errors={form.errors}
                        setData={(key, value) => form.setData(key, value)}
                        yearFixed={!draft}
                    />
                    {canWrite ? (
                        <ApplyDefaultsButton
                            onClick={() =>
                                form.setData((data) =>
                                    withDefaults(data, defaultDates),
                                )
                            }
                        />
                    ) : null}
                </div>
            </Dialog>
            <Dialog
                open={scheduling}
                onOpenChange={setScheduling}
                title="Terminplan bearbeiten"
                description="Termine nach der Handreichung der Volksschule. Weicht die Reihenfolge ab, erscheint ein Hinweis; gespeichert wird trotzdem."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setScheduling(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                schedule.data,
                                scheduleData(round),
                            )}
                            loading={schedule.processing}
                            onClick={() =>
                                schedule.put(
                                    `/verwaltung/einschulungen/${round.id}/terminplan`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setScheduling(false),
                                    },
                                )
                            }
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {schedule.errors.lock_version ? (
                        <Alert variant="destructive" announce>
                            {schedule.errors.lock_version}
                        </Alert>
                    ) : null}
                    {canWrite ? (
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
                    ) : null}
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
                </div>
            </Dialog>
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
                        Formular, Eltern, Rückseite, Zuteilungsentscheiden und
                        Unterschriften, dazu die internen Hinweise je Termin.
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
                description="Alle Zugänge aus der Sicherung gelten danach wieder, auch solche, die seither beendet und noch nicht erneut widerrufen wurden. Das Bestätigen wird protokolliert."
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
                description={`${
                    round.open_students_count === 0
                        ? 'Alle Formulare sind abgeschlossen.'
                        : `${round.open_students_count} Kind(er) haben noch kein abgeschlossenes Formular.`
                }${
                    round.running_signatures_count === 0
                        ? ''
                        : round.running_signatures_count === 1
                          ? ' Eine digitale Unterschrift zu Formular oder Zuteilungsentscheid läuft noch.'
                          : ` ${round.running_signatures_count} digitale Unterschriften zu Formular oder Zuteilungsentscheid laufen noch.`
                } Der Abschluss zieht alle laufenden Unterschriften zurück, auch zur Rückseite; fertig unterschriebene Dokumente bleiben. Mit dem Abschluss enden alle Zugänge von Klassenlehrpersonen, Schulgemeinden und Eltern. Meldungen der Eltern, Gesprächstermine und provisorische Zuteilungen werden endgültig gelöscht, alle übrigen Angaben sind nur noch lesbar. Die Löschfristen beginnen mit dem Sek-Schuljahr.`}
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
            />
        </AdminLayout>
    );
}
