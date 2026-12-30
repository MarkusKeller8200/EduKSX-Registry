import { useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    Field,
    FieldRow,
    Input,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, TextButton } from '@eduksx/ui/experimental';
import { CircleCheck, Download, Info, Send } from '@eduksx/ui/lucide';
import { useEffect, useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { CONTACTS_HIDDEN_LETTER } from '@/lib/dossier-text';
import { hearingNoticeState } from '@/components/board-hearing';
import { ChoiceGroup } from '@/components/choice-group';
import { SheetError } from '@/components/edit-sheet';
import { SaveButton } from '@/components/save-button';
import { REFERRAL_RESPONSIBLE } from '@/lib/board-case';
import { hasChanges } from '@/lib/form-changes';
import type {
    BoardCase,
    BoardStep,
    SchoolModel,
    StepKey,
} from '@/types/board-case';

type StepFormProps = {
    row: BoardCase;
    step: BoardStep;
    model: SchoolModel;
    places: string[];
    onSaved: () => void;
    /** Termin gespeichert: Einladung vor dem Senden zeigen */
    onInvite: () => void;
    onDelete: () => void;
    /** ungespeicherte Eingaben, für die Rückfrage beim Wechseln */
    onDirty: (dirty: boolean) => void;
};

/**
 * Eingaben eines Schritts im Verfahren vor der Schulpflege (#706), für den Bereich neben dem Verlauf und die Detailansicht
 * in «Klassisch». Jeder Schritt zeigt nur seine Felder; die übrigen Angaben gehen unverändert mit. Neu aufgebaut, sobald sich
 * der gespeicherte Stand ändert, ausser der Server hat abgelehnt: Dann bleiben Eingaben und Meldung stehen.
 */
export function BoardStepForm(props: StepFormProps) {
    const { row, step } = props;
    const board = useAccepted(`${row.id}-${row.board.lock_version}`);
    const hearing = useAccepted(`${row.id}-${row.hearing?.lock_version ?? 0}`);

    return step.key === 'hearing' ? (
        <HearingStep
            key={row.id}
            {...props}
            boardKey={board}
            hearingKey={hearing}
        />
    ) : (
        <DecisionStep key={`${row.id}-${step.key}-${board}`} {...props} />
    );
}

/** Der letzte Stand, den der Server ohne Fehler geliefert hat */
function useAccepted(current: string) {
    const { errors } = usePage().props;
    const [accepted, setAccepted] = useState(current);
    if (accepted !== current && Object.keys(errors ?? {}).length === 0) {
        setAccepted(current);
    }

    return accepted;
}

/** Anhörung: Termin planen und Durchführung festhalten, mit einer Rückfrage für beide bei ungespeicherten Eingaben */
function HearingStep({
    boardKey,
    hearingKey,
    onDirty,
    ...props
}: StepFormProps & { boardKey: string; hearingKey: string }) {
    const [plan, setPlan] = useState(false);
    const [held, setHeld] = useState(false);
    useDirty(plan || held, onDirty);

    // Beide Formulare zählen eigene Versionen: ohne eigenen Namen im Schlüssel stünde bei gleicher Zahl ein Formular doppelt da (#863)
    return (
        <div className="flex flex-col gap-6">
            {props.row.hearing_open ? (
                <HearingPlan
                    key={`plan-${hearingKey}`}
                    {...props}
                    onDirty={setPlan}
                />
            ) : null}
            <HearingHeld
                key={`held-${boardKey}`}
                {...props}
                onDirty={setHeld}
            />
        </div>
    );
}

function useDirty(changed: boolean, onDirty: (dirty: boolean) => void) {
    useEffect(() => {
        onDirty(changed);

        return () => onDirty(false);
    }, [changed, onDirty]);
}

/** Welche Felder ein Schritt zeigt; Fehler zu anderen Feldern stehen über dem Formular */
const FIELDS: Record<Exclude<StepKey, 'hearing'>, string[]> = {
    referral: ['referred_on', 'referral_responsible'],
    decision: [
        'decided_on',
        'hearing_absence',
        'division',
        'levels',
        'decision_reference',
    ],
    notice: ['notified_on'],
    appeal: ['appeal_filed_on', 'appeal_reference'],
    appeal_decision: [
        'appeal_decided_on',
        'appeal_outcome',
        'appeal_division',
        'appeal_levels',
    ],
};

/** Datum des Entscheids gelöscht: Der Entscheid wird als Ganzes zurückgenommen, sonst verlangt der Server das Datum. */
const CLEARED: Partial<
    Record<
        StepKey,
        {
            date: 'decided_on' | 'appeal_filed_on' | 'appeal_decided_on';
            rest: object;
        }
    >
> = {
    decision: {
        date: 'decided_on',
        rest: {
            division: '',
            levels: {},
            decision_reference: '',
            hearing_absence: '',
        },
    },
    appeal: { date: 'appeal_filed_on', rest: { appeal_reference: '' } },
    appeal_decision: {
        date: 'appeal_decided_on',
        rest: { appeal_outcome: '', appeal_division: '', appeal_levels: {} },
    },
};

function DecisionStep({ row, step, model, onSaved, onDirty }: StepFormProps) {
    const key = step.key as Exclude<StepKey, 'hearing'>;
    const b = row.board;
    const stored = {
        lock_version: b.lock_version,
        referred_on: b.referred_on ?? '',
        referral_responsible: b.referral_responsible ?? '',
        decided_on: b.decided_on ?? '',
        division: b.division ?? '',
        levels: { ...b.levels },
        decision_reference: b.decision_reference ?? '',
        notified_on: b.notified_on ?? '',
        hearing_absence: row.hearing_absence ?? '',
        appeal_filed_on: b.appeal_filed_on ?? '',
        appeal_decided_on: b.appeal_decided_on ?? '',
        appeal_outcome: b.appeal_outcome ?? '',
        appeal_division: b.appeal_division ?? '',
        // bei «geändert» mit den Stufen der Schulpflege vorbelegen: nur Abweichendes wählen
        appeal_levels: {
            ...(Object.keys(b.appeal_levels).length > 0
                ? b.appeal_levels
                : b.levels),
        },
        appeal_reference: b.appeal_reference ?? '',
    };
    const form = useForm(stored);
    const errors = form.errors as Record<string, string | undefined>;
    const changed = hasChanges(form.data, stored);
    useDirty(changed, onDirty);

    const cleared = CLEARED[key];
    form.transform((data) =>
        cleared && stored[cleared.date] !== '' && data[cleared.date] === ''
            ? { ...data, ...cleared.rest }
            : data,
    );
    const appeal = key === 'appeal' || key === 'appeal_decision';
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!changed || form.processing) {
            return;
        }
        form.put(
            `/verwaltung/kinder/${row.id}/${appeal ? 'rekurs' : 'schulpflege'}`,
            { preserveScroll: true, onSuccess: onSaved },
        );
    };
    const date = (
        name:
            | 'referred_on'
            | 'decided_on'
            | 'notified_on'
            | 'appeal_filed_on'
            | 'appeal_decided_on',
        label: string,
    ) => (
        <Field label={label} error={errors[name]} required>
            <Input
                type="date"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );
    const reference = (name: 'decision_reference' | 'appeal_reference') => (
        <Field
            label="Geschäftsnummer"
            hint="Nur die Nummer, ohne Namen."
            error={errors[name]}
        >
            <Input
                maxLength={50}
                autoComplete="off"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
            />
        </Field>
    );
    const levels = (name: 'levels' | 'appeal_levels', prefix: string) =>
        model.subjects.map((subject) => (
            <ChoiceGroup
                key={subject.value}
                legend={`${prefix} ${subject.label}`}
                name={`${name}-${subject.value}`}
                value={form.data[name][subject.value] ?? ''}
                options={model.levels}
                error={errors[`${name}.${subject.value}`]}
                onChange={(v) =>
                    form.setData(name, {
                        ...form.data[name],
                        [subject.value]: v,
                    })
                }
            />
        ));

    return (
        <form noValidate onSubmit={submit} className="flex flex-col gap-5">
            <SheetError
                errors={errors}
                fields={[
                    ...FIELDS[key],
                    // Stufen stehen nur bei ihrem Entscheid, sonst gehört die Meldung über das Formular
                    ...FIELDS[key]
                        .filter((name) => name.endsWith('levels'))
                        .flatMap((name) =>
                            model.subjects.map((s) => `${name}.${s.value}`),
                        ),
                ]}
            />
            {key === 'referral' ? (
                <>
                    {row.referral.state === 'done' ||
                    row.referral.state === 'late' ? null : (
                        <Notice>
                            {`${row.referral.label}. ${
                                row.referral.state === 'overdue'
                                    ? 'Sie können die Überweisung weiterhin erfassen.'
                                    : 'Es zählt der Tag, an dem die Akten übergeben wurden, nicht ein geplanter Termin.'
                            }`}
                        </Notice>
                    )}
                    {date('referred_on', 'Akten überwiesen am')}
                    <ChoiceGroup
                        legend="Überwiesen durch"
                        name="referral_responsible"
                        value={form.data.referral_responsible}
                        options={REFERRAL_RESPONSIBLE}
                        error={errors.referral_responsible}
                        onChange={(v) =>
                            form.setData('referral_responsible', v)
                        }
                    />
                    <p className="text-sm text-muted-foreground">
                        {row.referral_head
                            ? `Schulleitung laut Zuteilungsentscheid 2: ${row.referral_head}. `
                            : ''}
                        Ein Antrag der Eltern ist nicht nötig. Die Akten selbst
                        gehören nicht in die Registry.
                    </p>
                </>
            ) : null}
            {key === 'decision' ? (
                <>
                    {date('decided_on', 'Entschieden am')}
                    {row.hearing_held_on ? null : (
                        <HearingAbsence
                            value={form.data.hearing_absence}
                            error={errors.hearing_absence}
                            onChange={(v) => form.setData('hearing_absence', v)}
                        />
                    )}
                    <ChoiceGroup
                        legend="Zugeteilte Abteilung"
                        name="division"
                        value={form.data.division}
                        options={model.divisions}
                        error={errors.division}
                        onChange={(v) => form.setData('division', v)}
                    />
                    {levels('levels', 'Anforderungsstufe')}
                    {reference('decision_reference')}
                </>
            ) : null}
            {key === 'notice' ? (
                <>
                    {date('notified_on', 'Eröffnet am')}
                    <Notice>
                        Die Registry verschickt den Entscheid nicht. Bitte
                        separat eröffnen.
                    </Notice>
                </>
            ) : null}
            {(key === 'decision' && b.decided_on !== null) ||
            key === 'notice' ? (
                <DecisionLetters
                    row={row}
                    pending={key === 'decision' && changed}
                />
            ) : null}
            {key === 'appeal' ? (
                <>
                    {date('appeal_filed_on', 'Eingereicht am')}
                    {reference('appeal_reference')}
                </>
            ) : null}
            {key === 'appeal_decision' ? (
                <>
                    {date('appeal_decided_on', 'Entschieden am')}
                    <ChoiceGroup
                        legend="Ergebnis"
                        name="appeal_outcome"
                        value={form.data.appeal_outcome}
                        options={[
                            {
                                value: 'confirmed',
                                label: 'Entscheid bestätigt',
                            },
                            { value: 'changed', label: 'Zuteilung geändert' },
                        ]}
                        error={errors.appeal_outcome}
                        onChange={(v) => form.setData('appeal_outcome', v)}
                    />
                    {form.data.appeal_outcome === 'changed' ? (
                        <>
                            <ChoiceGroup
                                legend="Neue Abteilung"
                                name="appeal_division"
                                value={form.data.appeal_division}
                                options={model.divisions}
                                error={errors.appeal_division}
                                onChange={(v) =>
                                    form.setData('appeal_division', v)
                                }
                            />
                            {levels('appeal_levels', 'Neue Anforderungsstufe')}
                        </>
                    ) : null}
                </>
            ) : null}
            <ButtonRow className="ml-auto sm:w-fit">
                <SaveButton changed={changed} loading={form.processing} />
            </ButtonRow>
        </form>
    );
}

/** Entscheid als Word, je erziehungsberechtigte Person ein Brief (#740). */
function DecisionLetters({
    row,
    pending,
}: {
    row: BoardCase;
    pending: boolean;
}) {
    const letters = row.decision_letters ?? [];

    return (
        <section className="flex flex-col gap-3">
            <h3 className="font-semibold">Brief an die Eltern</h3>
            {pending ? (
                <p>Speichern Sie zuerst. Danach gibt es den Brief.</p>
            ) : row.contacts_hidden ? (
                <p>{CONTACTS_HIDDEN_LETTER}</p>
            ) : letters.length === 0 ? (
                <p>
                    Keine erziehungsberechtigte Person erfasst. Ergänzen Sie sie
                    beim Kind.
                </p>
            ) : (
                <>
                    {row.letters_access_gone ? (
                        <p>
                            Vermerke zum Elternzugang sind seit dem Abschluss
                            der Einschulung gelöscht. Klären Sie vor dem
                            Zustellen, ob jede Person den Entscheid erhält.
                        </p>
                    ) : null}
                    <ul className="flex flex-col divide-y divide-border rounded-lg border border-input">
                        {letters.map((letter) => (
                            <li
                                key={letter.id}
                                className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3"
                            >
                                <span className="min-w-0 flex-1 basis-40">
                                    <span className="block font-medium wrap-anywhere">
                                        {letter.name}
                                    </span>
                                    {letter.clarify ? (
                                        <span className="block text-sm">
                                            Vor dem Zustellen klären, ob diese
                                            Person den Entscheid erhält.
                                        </span>
                                    ) : null}
                                    {letter.address ? null : (
                                        <span className="block text-sm">
                                            Eigene Adresse dieser Person in Word
                                            ergänzen, nicht jene des Kindes.
                                        </span>
                                    )}
                                </span>
                                <ButtonRow className="sm:w-fit">
                                    <PdfPreviewLink
                                        href={`/verwaltung/kinder/${row.id}/schulpflege/entscheid/${letter.id}/vorschau.pdf`}
                                        subject={`Brief an ${letter.name}`}
                                    />
                                    <a
                                        href={`/verwaltung/kinder/${row.id}/schulpflege/entscheid/${letter.id}.docx`}
                                        aria-label={`Brief an ${letter.name} als Word herunterladen`}
                                        className={buttonClasses({
                                            variant: 'outline',
                                        })}
                                    >
                                        <Download
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Word
                                    </a>
                                </ButtonRow>
                            </li>
                        ))}
                    </ul>
                    <p className="text-sm text-muted-foreground">
                        In Word ergänzen Sie die Begründung und was während
                        eines Rekurses gilt. Der Brief trägt «ENTWURF», solange
                        das Datum der Anhörung oder der Bezirksrat in den
                        Einstellungen fehlt, die Vorlage offene Punkte hat oder
                        ihr Wortlaut nicht bestätigt ist. Fand keine Anhörung
                        statt, passen Sie den Satz dazu in Word an. Registry
                        speichert und versendet den Brief nicht. Entfernen Sie
                        in der Kopie für die Schulleitungen die Adresse der
                        Eltern und senden Sie sie nicht unverschlüsselt per
                        E-Mail. Löschen Sie die Datei nach Gebrauch.
                    </p>
                </>
            )}
        </section>
    );
}

/** Termin mit den Eltern und Einladung an Schulleitung Primar und Lehrperson Sek (#203). */
function HearingPlan({
    row,
    places,
    onSaved,
    onInvite,
    onDelete,
    onDirty,
}: StepFormProps) {
    const placesId = useId();
    const hearing = row.hearing ?? null;
    const defaults = row.hearing_defaults ?? null;
    const stored = {
        lock_version: hearing?.lock_version ?? 0,
        date: hearing?.date ?? '',
        time: hearing?.time ?? '',
        place: hearing?.place ?? '',
        school_head_name: hearing?.school_head_name ?? '',
        school_head_email: hearing?.school_head_email ?? '',
        secondary_teacher_name: hearing?.secondary_teacher_name ?? '',
        secondary_teacher_email: hearing?.secondary_teacher_email ?? '',
    };
    const form = useForm(
        hearing === null && defaults ? { ...stored, ...defaults } : stored,
    );
    const errors = form.errors as Record<string, string | undefined>;
    const [teacher, setTeacher] = useState(
        form.data.secondary_teacher_name !== '',
    );
    form.transform((data) =>
        teacher
            ? data
            : {
                  ...data,
                  secondary_teacher_name: '',
                  secondary_teacher_email: '',
              },
    );
    // Vorbelegte Personen gelten erst mit dem Speichern
    const changed =
        hearing === null
            ? form.isDirty
            : hasChanges(form.data, stored) ||
              teacher !== (stored.secondary_teacher_name !== '');
    useDirty(changed, onDirty);
    const save = (then: () => void) =>
        form.put(`/verwaltung/kinder/${row.id}/anhoerung`, {
            preserveScroll: true,
            onSuccess: then,
        });

    return (
        <form
            noValidate
            className="flex flex-col gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                if (changed && !form.processing) {
                    save(onSaved);
                }
            }}
        >
            <SheetError
                errors={errors}
                fields={Object.keys(stored).filter((k) => k !== 'lock_version')}
            />
            <FieldRow>
                <Field label="Datum" error={errors.date} required>
                    <Input
                        type="date"
                        value={form.data.date}
                        onChange={(e) => form.setData('date', e.target.value)}
                    />
                </Field>
                <Field label="Zeit" error={errors.time} required>
                    <Input
                        type="time"
                        value={form.data.time}
                        onChange={(e) => form.setData('time', e.target.value)}
                    />
                </Field>
            </FieldRow>
            <Field
                label="Ort"
                hint="Nur Schulhaus und Raum, keine Angaben zum Kind oder zum Verfahren."
                error={errors.place}
            >
                <Input
                    maxLength={200}
                    autoComplete="off"
                    list={placesId}
                    value={form.data.place}
                    onChange={(e) => form.setData('place', e.target.value)}
                />
            </Field>
            <datalist id={placesId}>
                {places.map((place) => (
                    <option key={place} value={place} />
                ))}
            </datalist>
            <fieldset className="flex flex-col gap-3">
                <legend className="mb-2 font-semibold">
                    Einladung per E-Mail
                </legend>
                {row.hearing_wrong_head ? (
                    <Alert variant="warning">
                        Erfasst ist keine Adresse der Primarschule. Tragen Sie
                        die Schulleitung der Primarschule ein und speichern Sie
                        den Termin, bevor Sie einladen.
                    </Alert>
                ) : hearing === null && defaults?.school_head_email === '' ? (
                    <Alert variant="info">
                        Zum Schulhaus ist keine Schulleitung erfasst. Tragen Sie
                        sie hier ein. Dauerhaft erfasst sie die Schulverwaltung
                        der Primarschule oder die Schulverwaltung der
                        Sekundarschule bei der Schulgemeinde.
                    </Alert>
                ) : null}
                <Recipient
                    title={
                        <span className="flex items-center gap-2 font-medium">
                            <CircleCheck
                                className="size-5 text-success"
                                aria-hidden
                            />
                            Schulleitung Primarschule
                        </span>
                    }
                    startEditing={row.hearing_wrong_head === true}
                    role="Schulleitung Primarschule"
                    name={form.data.school_head_name}
                    email={form.data.school_head_email}
                    nameError={errors.school_head_name}
                    emailError={errors.school_head_email}
                    onName={(v) => form.setData('school_head_name', v)}
                    onEmail={(v) => form.setData('school_head_email', v)}
                />
                <Recipient
                    title={
                        <Checkbox
                            label="Lehrperson Sek"
                            checked={teacher}
                            onChange={(e) => setTeacher(e.target.checked)}
                        />
                    }
                    active={teacher}
                    role="Lehrperson Sek"
                    name={form.data.secondary_teacher_name}
                    email={form.data.secondary_teacher_email}
                    nameError={errors.secondary_teacher_name}
                    emailError={errors.secondary_teacher_email}
                    onName={(v) => form.setData('secondary_teacher_name', v)}
                    onEmail={(v) => form.setData('secondary_teacher_email', v)}
                />
            </fieldset>
            <Notice>
                Die Eltern erhalten keine E-Mail. Laden Sie sie mit dem Brief
                ein.{' '}
                {row.contacts_hidden ? (
                    CONTACTS_HIDDEN_LETTER
                ) : hearing && !changed ? (
                    <a
                        href={`/verwaltung/kinder/${row.id}/anhoerung/einladung.pdf`}
                        target="_blank"
                        rel="noreferrer"
                        className="underline underline-offset-4"
                    >
                        Einladungsbrief ansehen und drucken (PDF, neues Fenster)
                    </a>
                ) : (
                    'Den Brief gibt es, sobald der Termin gespeichert ist.'
                )}{' '}
                Eltern mit anderer Adresse als das Kind stehen nicht darauf;
                laden Sie diese einzeln ein.
            </Notice>
            <p className="text-sm text-muted-foreground">
                {`Ohne Link. In der E-Mail steht nur «${row.mail_child ?? ''}»`}
                {hearing ? `. ${hearingNoticeState(hearing)}.` : '.'}
            </p>
            <div className="flex flex-wrap items-center justify-between gap-3">
                {hearing ? (
                    <TextButton onClick={onDelete}>Termin löschen</TextButton>
                ) : null}
                <ButtonRow className="ml-auto sm:w-fit">
                    <SaveButton
                        variant="outline"
                        changed={changed}
                        loading={form.processing}
                    />
                    <Button
                        disabled={form.processing}
                        onClick={() => {
                            if (changed || hearing === null) {
                                save(onInvite);
                            } else {
                                onInvite();
                            }
                        }}
                    >
                        <Send className="size-4" aria-hidden />
                        Einladung prüfen
                    </Button>
                </ButtonRow>
            </div>
        </form>
    );
}

/** Eingeladene Person: Name und Adresse als Text, zum Ändern aufklappbar; offen, solange etwas fehlt oder falsch ist. */
function Recipient({
    title,
    active = true,
    startEditing = false,
    role,
    name,
    email,
    nameError,
    emailError,
    onName,
    onEmail,
}: {
    title: ReactNode;
    active?: boolean;
    startEditing?: boolean;
    role: string;
    name: string;
    email: string;
    nameError?: string;
    emailError?: string;
    onName: (value: string) => void;
    onEmail: (value: string) => void;
}) {
    const [editing, setEditing] = useState(
        startEditing || name === '' || email === '',
    );
    const open = editing || nameError !== undefined || emailError !== undefined;

    return (
        <div className="flex flex-col gap-3 rounded-lg border border-input px-4 py-3">
            <div className="flex min-h-8 flex-wrap items-center justify-between gap-x-4 gap-y-1">
                {title}
                {active && !open ? (
                    <span className="flex min-w-0 flex-wrap items-center gap-x-3 text-sm">
                        <span className="wrap-anywhere">{name}</span>
                        <TextButton
                            aria-label={`${role} ändern`}
                            onClick={() => setEditing(true)}
                        >
                            Ändern
                        </TextButton>
                    </span>
                ) : null}
            </div>
            {active && open ? (
                <FieldRow>
                    <Field label="Name" error={nameError} required>
                        <Input
                            maxLength={200}
                            autoComplete="off"
                            aria-label={`Name ${role}`}
                            value={name}
                            onChange={(e) => onName(e.target.value)}
                        />
                    </Field>
                    <Field
                        label="E-Mail-Adresse der Schule"
                        error={emailError}
                        required
                    >
                        <Input
                            type="email"
                            maxLength={254}
                            autoComplete="off"
                            aria-label={`E-Mail-Adresse ${role}`}
                            value={email}
                            onChange={(e) => onEmail(e.target.value)}
                        />
                    </Field>
                </FieldRow>
            ) : null}
        </div>
    );
}

/** Durchgeführte Anhörung: nur das Datum (U92). */
function HearingHeld({ row, onSaved, onDirty, onDelete }: StepFormProps) {
    const stored = {
        lock_version: row.board.lock_version,
        held_on: row.hearing_held_on ?? '',
        hearing_absence: row.hearing_absence ?? '',
    };
    const form = useForm(stored);
    const errors = form.errors as Record<string, string | undefined>;
    const changed = hasChanges(form.data, stored);
    const planning = row.hearing_open === true;
    useDirty(changed, onDirty);

    return (
        <form
            noValidate
            className={
                planning
                    ? 'flex flex-col gap-4 border-t border-border pt-5'
                    : 'flex flex-col gap-4'
            }
            onSubmit={(e) => {
                e.preventDefault();
                if (changed && !form.processing) {
                    form.put(
                        `/verwaltung/kinder/${row.id}/anhoerung/durchgefuehrt`,
                        { preserveScroll: true, onSuccess: onSaved },
                    );
                }
            }}
        >
            {planning ? (
                <h3 className="font-semibold">Anhörung festhalten</h3>
            ) : null}
            {errors.lock_version || errors.board ? (
                <Alert variant="destructive" announce>
                    {errors.lock_version ?? errors.board}
                </Alert>
            ) : null}
            <Field
                label="Durchgeführt am"
                hint="Nur das Datum. Inhalt und Akten bleiben bei der Schulpflege."
                error={errors.held_on}
            >
                <Input
                    type="date"
                    value={form.data.held_on}
                    onChange={(e) => form.setData('held_on', e.target.value)}
                />
            </Field>
            {row.board.decided_on !== null && form.data.held_on === '' ? (
                <HearingAbsence
                    value={form.data.hearing_absence}
                    error={errors.hearing_absence}
                    onChange={(v) => form.setData('hearing_absence', v)}
                />
            ) : null}
            <div className="flex flex-wrap items-center justify-between gap-3">
                {row.hearing && !planning ? (
                    <TextButton onClick={onDelete}>
                        Geplanten Termin löschen
                    </TextButton>
                ) : null}
                <ButtonRow className="ml-auto sm:w-fit">
                    <SaveButton
                        variant={planning ? 'outline' : 'default'}
                        changed={changed}
                        loading={form.processing}
                    >
                        {planning ? 'Als durchgeführt speichern' : 'Speichern'}
                    </SaveButton>
                </ButtonRow>
            </div>
        </form>
    );
}

/** Entscheid ohne festgehaltene Anhörung: Warnung und Grund (#830) */
export function HearingAbsence({
    value,
    error,
    onChange,
}: {
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <>
            <Alert variant="warning" title="Keine Anhörung festgehalten">
                Hat eine Anhörung stattgefunden, tragen Sie zuerst ihr Datum
                ein. Sonst wählen Sie den Grund.
            </Alert>
            <ChoiceGroup
                legend="Grund"
                name="hearing_absence"
                value={value}
                options={[
                    { value: 'waived', label: 'Verzicht' },
                    { value: 'not_attended', label: 'nicht erschienen' },
                ]}
                error={error}
                onChange={onChange}
            />
        </>
    );
}

function Notice({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-start gap-3 rounded-lg bg-info-soft px-4 py-3 text-foreground">
            <Info className="mt-0.5 size-5 shrink-0 text-link" aria-hidden />
            <span className="min-w-0">{children}</span>
        </p>
    );
}
