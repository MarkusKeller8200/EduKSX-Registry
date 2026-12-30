import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Dialog,
    Field,
    Input,
    NativeSelect,
    Textarea,
    cn,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { type ReactNode, useId, useState } from 'react';
import { ChoiceGroup } from '@/components/choice-group';
import { formatDate, type SharedProps } from '@/types/shared';
import { HouseLabel } from '@/components/house-label';
import { SaveButton } from '@/components/save-button';

export type Option = { value: string; label: string };

/**
 * Zuteilungswunsch der Eltern (#115, mit Auswahl #204): Grund nur mit «Zuteilung lesen» (sonst null vom Server);
 * «Nicht mit Kind» liefert der Server nur mit diesem Recht.
 */
export type Wish = {
    id: string;
    kind: string;
    kind_label: string;
    /**
     * Anzeige: Schulhaus, Kind, Lehrperson oder bisheriger Freitext; null bei bisherigem Freitext ohne «Zuteilung lesen»
     * (Auflage 642)
     */
    detail: string | null;
    /** bisheriger Wunsch mit Freitext: Ändern überführt in die Auswahl */
    legacy: boolean;
    /** false bei bisherigem Freitext ohne «Zuteilung lesen»: nur löschen */
    editable: boolean;
    secondary_school_house_id: string | null;
    target_student_id: string | null;
    teacher_name: string | null;
    /** school | class_teacher | parent | email */
    source: string;
    source_label: string;
    /** Gesuch aus dem Elternzugang (#746): nur das Kind zuordnen */
    from_parents: boolean;
    /** Name der Eltern, noch keinem Kind zugeordnet */
    unassigned: boolean;
    reason_code: string | null;
    /** Grund des Gesuchs aus der festen Liste */
    reason_label: string | null;
    /** Hinweis der Eltern zum Grund (#746); null ohne das Recht, ihn zu lesen */
    reason_note: string | null;
    has_reason_note: boolean;
    received_on: string | null;
    outcome: string;
    outcome_label: string;
    outcome_reason: string | null;
    lock_version: number;
};

/** Anzeige des Wunsches; bisheriger Freitext ohne «Zuteilung lesen» nur als Hinweis (Auflage 642) */
export function wishDetail(
    wish: Pick<Wish, 'detail'> & { unassigned?: boolean },
): string {
    if (wish.unassigned) {
        return `«${wish.detail}», noch keinem Kind zugeordnet`;
    }

    return wish.detail ?? 'Bisheriger Freitext (nur mit «Zuteilung lesen»)';
}

/** Inhalt eines Wunsches; ein Schulhaus steht mit seiner Farbe (#709). */
export function WishDetail({
    wish,
}: {
    wish: Pick<Wish, 'kind' | 'detail'> & { unassigned?: boolean };
}) {
    return wish.kind === 'school_house' && wish.detail !== null ? (
        <HouseLabel name={wish.detail} />
    ) : (
        <>{wishDetail(wish)}</>
    );
}

/** Höchstlänge des Grundes (Auflage 265) */
const MAX_LENGTH = 500;

/** Höchstlänge des Namens der Lehrperson (#204) */
export const MAX_TEACHER_NAME = 100;

/** Felder der Auswahl je Art (#204) */
export type WishChoice = {
    kind: string;
    secondary_school_house_id: string;
    target_student_id: string;
    teacher_name: string;
};

/**
 * Auswahl je Art: Schulhaus, Kind (mit / nicht mit) oder Name der Lehrperson. Ohne Freitext und ohne Begründung
 * (Auflage 640).
 */
export function WishChoiceFields({
    data,
    setData,
    errors,
    kinds,
    houses,
    students,
    teachers = [],
    idPrefix,
}: {
    data: WishChoice;
    setData: (key: keyof WishChoice, value: string) => void;
    errors: Record<string, string | undefined>;
    kinds: Option[];
    houses: Option[];
    students: Option[];
    /** bekannte Klassenlehrpersonen als Vorschlag beim Tippen */
    teachers?: string[];
    idPrefix: string;
}) {
    return (
        <>
            <ChoiceGroup
                legend="Art"
                name={`${idPrefix}-kind`}
                value={data.kind}
                options={kinds}
                error={errors.kind}
                onChange={(v) => setData('kind', v)}
            />
            {data.kind === 'school_house' ? (
                <WishHouseField
                    value={data.secondary_school_house_id}
                    houses={houses}
                    error={errors.secondary_school_house_id}
                    onChange={(v) => setData('secondary_school_house_id', v)}
                />
            ) : null}
            {data.kind === 'with_student' ||
            data.kind === 'not_with_student' ? (
                <Field
                    label={
                        data.kind === 'with_student'
                            ? 'Mit welchem Kind'
                            : 'Nicht mit welchem Kind'
                    }
                    required
                    error={errors.target_student_id}
                >
                    <NativeSelect
                        placeholder="Bitte wählen"
                        value={data.target_student_id}
                        onChange={(e) =>
                            setData('target_student_id', e.target.value)
                        }
                    >
                        {students.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
            {data.kind === 'with_teacher' ? (
                <WishTeacherField
                    value={data.teacher_name}
                    teachers={teachers}
                    error={errors.teacher_name}
                    onChange={(v) => setData('teacher_name', v)}
                />
            ) : null}
        </>
    );
}

/** Herkunft und Grund (#746): Grund nur zu einem Gesuch per E-Mail und nie zu «nicht mit Kind» */
export type WishOrigin = { source: string; reason_code: string };

export const wishOrigin = (wish: Wish | null): WishOrigin => ({
    source: wish?.source ?? 'school',
    reason_code: wish?.reason_code ?? '',
});

export function WishOriginFields({
    data,
    kind,
    reasons,
    errors,
    onChange,
    idPrefix,
}: {
    data: WishOrigin;
    kind: string;
    reasons: Option[];
    errors: Record<string, string | undefined>;
    onChange: (key: keyof WishOrigin, value: string) => void;
    idPrefix: string;
}) {
    // der Wunsch aus dem Gespräch bleibt der Klassenlehrperson zugeordnet
    if (data.source === 'class_teacher') {
        return null;
    }

    return (
        <>
            <ChoiceGroup
                legend="Herkunft"
                name={`${idPrefix}-source`}
                value={data.source}
                options={[
                    { value: 'school', label: 'Gespräch, Telefon oder Brief' },
                    { value: 'email', label: 'E-Mail der Eltern' },
                ]}
                error={errors.source}
                onChange={(v) => onChange('source', v)}
            />
            {data.source === 'email' && kind !== 'not_with_student' ? (
                <Field
                    label="Grund"
                    hint="Nur wenn die Eltern ihn nennen. Die E-Mail selbst wird nicht gespeichert."
                    error={errors.reason_code}
                >
                    <NativeSelect
                        value={data.reason_code}
                        onChange={(e) =>
                            onChange('reason_code', e.target.value)
                        }
                    >
                        <option value="">Kein Grund</option>
                        {reasons.map((r) => (
                            <option key={r.value} value={r.value}>
                                {r.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
        </>
    );
}

export function WishHouseField({
    value,
    houses,
    error,
    onChange,
}: {
    value: string;
    houses: Option[];
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field
            label="Schulhaus"
            required
            error={error}
            hint={
                houses.length === 0
                    ? 'Noch keine Schulhäuser der Sekundarschule erfasst.'
                    : undefined
            }
        >
            <NativeSelect
                placeholder="Bitte wählen"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                {houses.map((h) => (
                    <option key={h.value} value={h.value}>
                        {h.label}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}

export function WishTeacherField({
    value,
    teachers,
    error,
    onChange,
}: {
    value: string;
    teachers: string[];
    error?: string;
    onChange: (value: string) => void;
}) {
    const listId = useId();

    return (
        <Field
            label="Name der Lehrperson der Sekundarschule"
            hint={`Höchstens ${MAX_TEACHER_NAME} Zeichen.`}
            required
            error={error}
        >
            <Input
                maxLength={MAX_TEACHER_NAME}
                autoComplete="off"
                list={teachers.length > 0 ? listId : undefined}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            />
            {teachers.length > 0 ? (
                <datalist id={listId}>
                    {teachers.map((name) => (
                        <option key={name} value={name} />
                    ))}
                </datalist>
            ) : null}
        </Field>
    );
}

export function ConflictAlert({
    errors,
}: {
    errors: Record<string, string | undefined>;
}) {
    const message = errors.lock_version ?? errors.wish;

    return message ? (
        <Alert variant="destructive" announce>
            {message}
        </Alert>
    ) : null;
}

/** Hinweis beim Zuordnen eines Gesuchs aus dem Elternzugang (#746) */
export const assignHint = (wish: Wish) =>
    wish.unassigned
        ? `Die Eltern haben «${wish.detail}» geschrieben. Wählen Sie das passende Kind; der geschriebene Name wird danach gelöscht.`
        : 'Dieses Gesuch haben die Eltern gestellt. Sie können nur ein anderes Kind zuordnen.';

/** Beschriftung zum Bearbeiten: Ein Gesuch der Eltern lässt sich nur zuordnen */
export const editLabel = (wish: Pick<Wish, 'from_parents'>) =>
    wish.from_parents ? 'Kind zuordnen' : 'Ändern';

/** Wunsch erfassen oder ändern: Art mit Auswahl, Herkunft, eingegangen am. */
export function WishDialog({
    title,
    url,
    method,
    wish,
    kinds,
    houses,
    students,
    teachers,
    reasons,
    hint,
    onClose,
    onMissingTarget,
    children,
}: {
    title: string;
    /** null: noch kein Kind gewählt */
    url: string | null;
    method: 'post' | 'put';
    wish: Wish | null;
    kinds: Option[];
    houses: Option[];
    /** Kinder der Einschulung zur Auswahl (ohne das Kind selbst) */
    students: Option[];
    teachers?: string[];
    reasons: Option[];
    hint: string;
    onClose: () => void;
    /** Speichern ohne gewähltes Kind (url null): Hinweis am Feld zeigen */
    onMissingTarget?: () => void;
    children?: ReactNode;
}) {
    const form = useForm({
        lock_version: wish?.lock_version ?? 0,
        kind: wish && !wish.legacy ? wish.kind : '',
        secondary_school_house_id: wish?.secondary_school_house_id ?? '',
        target_student_id: wish?.target_student_id ?? '',
        teacher_name: wish?.teacher_name ?? '',
        received_on: wish?.received_on ?? '',
        ...wishOrigin(wish),
    });
    const fromParents = wish?.from_parents ?? false;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={title}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={() => {
                            if (url === null) {
                                onMissingTarget?.();

                                return;
                            }
                            form.submit(method, url, {
                                preserveScroll: true,
                                onSuccess: onClose,
                            });
                        }}
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <ConflictAlert errors={errors} />
                {children}
                <p className="text-sm">
                    {fromParents && wish ? assignHint(wish) : hint}
                </p>
                {wish?.legacy ? (
                    <Alert
                        variant="info"
                        title="Bisheriger Wunsch mit Freitext"
                    >
                        <p className="whitespace-pre-wrap">{`${wish.kind_label}: ${wishDetail(wish)}`}</p>
                        <p className="mt-1">
                            Beim Speichern wird der Freitext durch die Auswahl
                            ersetzt.
                        </p>
                    </Alert>
                ) : null}
                <WishChoiceFields
                    data={form.data}
                    setData={(key, value) => form.setData(key, value)}
                    errors={errors}
                    kinds={
                        fromParents
                            ? kinds.filter((k) => k.value === wish?.kind)
                            : kinds
                    }
                    houses={houses}
                    students={students}
                    teachers={teachers}
                    idPrefix="wish"
                />
                {fromParents ? null : (
                    <>
                        <WishOriginFields
                            data={form.data}
                            kind={form.data.kind}
                            reasons={reasons}
                            errors={errors}
                            onChange={(key, value) => form.setData(key, value)}
                            idPrefix="wish"
                        />
                        <Field
                            label="Eingegangen am"
                            required={form.data.source === 'email'}
                            error={form.errors.received_on}
                        >
                            <Input
                                type="date"
                                value={form.data.received_on}
                                onChange={(e) =>
                                    form.setData('received_on', e.target.value)
                                }
                            />
                        </Field>
                    </>
                )}
            </div>
        </Dialog>
    );
}

/** Ergebnis setzen mit Grund (nur mit «Zuteilung lesen», Auflage 266). */
export function WishOutcomeDialog({
    wish,
    outcomes,
    onClose,
}: {
    wish: Wish;
    outcomes: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        lock_version: wish.lock_version,
        outcome: wish.outcome,
        outcome_reason: wish.outcome_reason ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title="Ergebnis setzen"
            description={`${wish.kind_label}: ${wishDetail(wish)}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/wuensche/${wish.id}/ergebnis`,
                                {
                                    preserveScroll: true,
                                    onSuccess: onClose,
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
                <ConflictAlert errors={errors} />
                <WishOutcomeFields
                    outcome={form.data.outcome}
                    reason={form.data.outcome_reason}
                    outcomes={outcomes}
                    errors={errors}
                    onChange={(outcome, outcome_reason) =>
                        form.setData((data) => ({
                            ...data,
                            outcome,
                            outcome_reason,
                        }))
                    }
                />
            </div>
        </Dialog>
    );
}

/** Ergebnis und Grund; «Offen» leert den Grund. */
export function WishOutcomeFields({
    outcome,
    reason,
    outcomes,
    errors,
    onChange,
}: {
    outcome: string;
    reason: string;
    outcomes: Option[];
    errors: Record<string, string | undefined>;
    onChange: (outcome: string, reason: string) => void;
}) {
    return (
        <>
            <ChoiceGroup
                legend="Ergebnis"
                name="wish-outcome"
                value={outcome}
                options={outcomes}
                error={errors.outcome}
                onChange={(v) => onChange(v, v === 'open' ? '' : reason)}
            />
            {outcome !== 'open' ? (
                <Field
                    label="Grund"
                    hint={`Kurz, ohne Gesundheitsangaben. Höchstens ${MAX_LENGTH} Zeichen.`}
                    error={errors.outcome_reason}
                >
                    <Textarea
                        maxLength={MAX_LENGTH}
                        rows={3}
                        value={reason}
                        onChange={(e) => onChange(outcome, e.target.value)}
                    />
                </Field>
            ) : null}
        </>
    );
}

/** Wunsch löschen mit Stand (lock_version), Fehler (veraltet, «nicht eintretend») über onError. */
export function WishDeleteDialog({
    wish,
    childName,
    onClose,
    onError,
}: {
    wish: Wish | null;
    childName: string;
    onClose: () => void;
    onError?: (message: string) => void;
}) {
    return (
        <AlertDialog
            open={wish !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title="Wunsch löschen?"
            description={`Der Wunsch für ${childName} wird endgültig gelöscht.`}
            confirmLabel="Löschen"
            tone="destructive"
            onConfirm={() => {
                if (wish) {
                    router.delete(
                        `/verwaltung/wuensche/${wish.id}?lock_version=${wish.lock_version}`,
                        {
                            preserveScroll: true,
                            onError: (errors) => {
                                const message =
                                    errors.lock_version ?? errors.wish;
                                if (message) {
                                    onError?.(message);
                                }
                            },
                        },
                    );
                }
                onClose();
            }}
        />
    );
}

/** Abschnitt «Zuteilungswünsche» auf der Kinderseite (#115, #204), Aufbau wie der Block Schulpflege. */
export function WishesSection({
    studentId,
    studentName,
    wishes,
    kinds,
    houses,
    students,
    reasons,
    outcomes,
    hint,
    readOnly,
}: {
    studentId: string;
    /** Name des Kindes für Knopfbeschriftungen und den Löschdialog */
    studentName: string;
    wishes: Wish[];
    kinds: Option[];
    houses: Option[];
    students: Option[];
    reasons: Option[];
    outcomes: Option[];
    hint: string;
    readOnly: boolean;
}) {
    const { auth } = usePage<SharedProps>().props;
    const sensitive = auth?.can['placement_decisions.read_sensitive'] === true;
    const campus = useStil() !== 'klassisch';
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState<Wish | null>(null);
    const [deciding, setDeciding] = useState<Wish | null>(null);
    const [deleting, setDeleting] = useState<Wish | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    return (
        <section
            className={cn(
                'flex min-w-0 flex-col gap-3 border border-border p-4',
                campus
                    ? 'rounded-xl bg-card text-card-foreground shadow-card sm:p-5'
                    : 'rounded-md',
            )}
            aria-labelledby="wishes-heading"
        >
            <h2
                id="wishes-heading"
                className={
                    campus
                        ? 'font-title text-xl font-bold'
                        : 'text-lg font-semibold'
                }
            >
                Zuteilungswünsche
            </h2>
            {deleteError ? (
                <Alert variant="destructive" announce>
                    {deleteError}
                </Alert>
            ) : null}
            {wishes.length === 0 ? (
                <p className="text-sm">Keine Wünsche erfasst.</p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {wishes.map((w) => (
                        <li
                            key={w.id}
                            className="flex flex-col gap-1 border-b border-border pb-3 last:border-b-0"
                        >
                            <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                <dt className="font-medium">Art</dt>
                                <dd>{w.kind_label}</dd>
                                <dt className="font-medium">Wunsch</dt>
                                <dd className="whitespace-pre-wrap">
                                    <WishDetail wish={w} />
                                </dd>
                                {w.reason_label ? (
                                    <>
                                        <dt className="font-medium">
                                            Grund der Eltern
                                        </dt>
                                        <dd>
                                            <WishReasonText wish={w} />
                                        </dd>
                                    </>
                                ) : null}
                                <dt className="font-medium">Herkunft</dt>
                                <dd>{w.source_label}</dd>
                                <dt className="font-medium">Eingegangen am</dt>
                                <dd>{formatDate(w.received_on)}</dd>
                                <dt className="font-medium">Ergebnis</dt>
                                <dd>{w.outcome_label}</dd>
                                {sensitive ? (
                                    <>
                                        <dt className="font-medium">Grund</dt>
                                        <dd className="whitespace-pre-wrap">
                                            {w.outcome_reason ?? '–'}
                                        </dd>
                                    </>
                                ) : null}
                            </dl>
                            {!readOnly ? (
                                <div className="flex flex-wrap gap-2">
                                    {w.editable ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`${editLabel(w)}, Wunsch «${w.kind_label}» für ${studentName}`}
                                            onClick={() => setEditing(w)}
                                        >
                                            {editLabel(w)}
                                        </Button>
                                    ) : null}
                                    {sensitive ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`Ergebnis für Wunsch «${w.kind_label}» von ${studentName} setzen`}
                                            onClick={() => setDeciding(w)}
                                        >
                                            Ergebnis setzen
                                        </Button>
                                    ) : null}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Wunsch «${w.kind_label}» für ${studentName} löschen`}
                                        onClick={() => {
                                            setDeleteError(null);
                                            setDeleting(w);
                                        }}
                                    >
                                        Löschen
                                    </Button>
                                </div>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
            {!readOnly ? (
                <div>
                    <Button variant="outline" onClick={() => setCreating(true)}>
                        Wunsch erfassen
                    </Button>
                </div>
            ) : null}
            {creating ? (
                <WishDialog
                    title="Wunsch erfassen"
                    url={`/verwaltung/kinder/${studentId}/wuensche`}
                    method="post"
                    wish={null}
                    kinds={kinds}
                    houses={houses}
                    students={students}
                    reasons={reasons}
                    hint={hint}
                    onClose={() => setCreating(false)}
                />
            ) : null}
            {editing ? (
                <WishDialog
                    title={
                        editing.from_parents ? 'Kind zuordnen' : 'Wunsch ändern'
                    }
                    url={`/verwaltung/wuensche/${editing.id}`}
                    method="put"
                    wish={editing}
                    kinds={kinds}
                    houses={houses}
                    students={students}
                    reasons={reasons}
                    hint={hint}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            {deciding ? (
                <WishOutcomeDialog
                    wish={deciding}
                    outcomes={outcomes}
                    onClose={() => setDeciding(null)}
                />
            ) : null}
            <WishDeleteDialog
                wish={deleting}
                childName={studentName}
                onClose={() => setDeleting(null)}
                onError={setDeleteError}
            />
        </section>
    );
}

/** Grund der Eltern mit ihrem Hinweis (#746); ohne das Recht steht nur, dass es einen Hinweis gibt. */
export function WishReasonText({
    wish,
}: {
    wish: Pick<Wish, 'reason_label' | 'reason_note' | 'has_reason_note'>;
}) {
    return (
        <>
            {wish.reason_label}
            {wish.reason_note ? (
                <span className="block wrap-anywhere whitespace-pre-wrap">
                    {`Hinweis: ${wish.reason_note}`}
                </span>
            ) : wish.has_reason_note ? (
                <span className="block">
                    Hinweis der Eltern vorhanden, sichtbar für die Schulleitung
                </span>
            ) : null}
        </>
    );
}
