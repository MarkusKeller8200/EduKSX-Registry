import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Avatar,
    Checkbox,
    Dialog,
    Button,
    Field,
    Input,
    NativeSelect,
    cn,
} from '@eduksx/ui';
import { ChevronRight, Info } from '@eduksx/ui/lucide';
import { useState, type ReactNode } from 'react';
import { invitationMail } from '@/lib/second-talk';
import { MailPreview } from '@/components/mail-preview';
import { FOCUS_RING } from '@/lib/focus';
import type { TalkCase, TalkTeacher } from '@/types/second-talk';

/** Karte eines Registers mit Titel und Bedienung rechts */
export function TalkCard({
    title,
    id,
    note,
    actions,
    children,
}: {
    title: string;
    id: string;
    note?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="flex min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <div className="min-w-0">
                    <h2
                        id={id}
                        tabIndex={-1}
                        className={cn(
                            'scroll-mt-20 rounded-sm font-title text-2xl font-bold wrap-anywhere hyphens-auto',
                            FOCUS_RING,
                        )}
                    >
                        {title}
                    </h2>
                    {note ? <p className="text-sm">{note}</p> : null}
                </div>
                {actions}
            </div>
            {children}
        </section>
    );
}

/** Eintrag der Liste links; der gewählte zeigt darunter seine Angaben. */
export function TalkEntry({
    name,
    detail,
    badge,
    selected,
    onSelect,
    children,
}: {
    name: string;
    detail: string;
    badge: ReactNode;
    selected: boolean;
    onSelect: () => void;
    children: ReactNode;
}) {
    return (
        <li>
            <button
                type="button"
                aria-current={selected ? 'true' : undefined}
                onClick={onSelect}
                className={cn(
                    'flex w-full cursor-pointer items-center gap-3 border-l-4 px-3 py-3 text-left',
                    FOCUS_RING,
                    'focus-visible:-outline-offset-2',
                    selected
                        ? 'border-l-primary-mark bg-secondary text-secondary-foreground'
                        : 'border-l-transparent hover:bg-muted',
                )}
            >
                <Avatar name={name} size="lg" colored />
                <span className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    <span className="min-w-0">
                        <span className="block font-semibold wrap-anywhere">
                            {name}
                        </span>
                        <span className="block text-sm wrap-anywhere">
                            {detail}
                        </span>
                    </span>
                    {badge}
                </span>
                <ChevronRight
                    className={cn('size-5 shrink-0', selected && 'rotate-90')}
                    aria-hidden
                />
            </button>
            {selected ? (
                <div className="flex flex-col gap-4 px-3 py-4">{children}</div>
            ) : null}
        </li>
    );
}

/** Angaben als Liste mit gleicher Spaltenbreite */
export function Facts({
    rows,
}: {
    rows: { label: string; value: ReactNode }[];
}) {
    return (
        <dl className="divide-y divide-border">
            {rows.map(({ label, value }) => (
                <div
                    key={label}
                    className="grid gap-x-4 gap-y-1 py-2.5 sm:grid-cols-[11rem_minmax(0,1fr)]"
                >
                    <dt className="font-semibold">{label}</dt>
                    <dd className="wrap-anywhere">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Hinweis mit Symbol auf warnfarbenem Grund */
export function TalkHint({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-start gap-3 rounded-lg bg-warning-soft px-4 py-3 text-foreground">
            <Info className="mt-0.5 size-5 shrink-0 text-warning" aria-hidden />
            {children}
        </p>
    );
}

export type PlanForm = ReturnType<typeof usePlanForm>;

/** Zuteilung eines Falls: Lehrperson aus der Liste der Schulleitung oder von Hand, Termin und Ort freiwillig */
export function usePlanForm(row: TalkCase, teachers: TalkTeacher[]) {
    const { plan } = row;
    const form = useForm({
        lock_version: plan?.lock_version ?? 0,
        secondary_teacher_name: plan?.secondary_teacher_name ?? '',
        secondary_teacher_email: plan?.secondary_teacher_email ?? '',
        date: plan?.date ?? '',
        time: plan?.time ?? '',
        place: plan?.place ?? '',
    });
    const listed = teachers.filter((t) => t.listed);
    const chosen =
        teachers.find(
            (t) =>
                t.email.toLowerCase() ===
                form.data.secondary_teacher_email.toLowerCase(),
        ) ?? null;
    const startsManual =
        plan !== null &&
        !listed.some(
            (t) =>
                t.email.toLowerCase() ===
                plan.secondary_teacher_email.toLowerCase(),
        );
    const [manual, setManual] = useState(startsManual);

    return {
        form,
        teachers,
        listed,
        chosen,
        manual,
        choose: (email: string) => {
            const pick = listed.find((t) => t.email === email);
            setManual(email === MANUAL);
            form.setData((data) => ({
                ...data,
                secondary_teacher_name: pick?.name ?? '',
                secondary_teacher_email: pick?.email ?? '',
            }));
        },
        reset: () => {
            form.reset();
            form.clearErrors();
            setManual(startsManual);
        },
        save: (onSuccess: () => void, onError?: () => void) =>
            form.put(`/verwaltung/kinder/${row.id}/gespraech/planung`, {
                onSuccess,
                onError,
                preserveScroll: true,
            }),
    };
}

const MANUAL = 'manual';

const talks = (count: number) =>
    count === 1 ? '1 Zweitgespräch' : `${count} Zweitgespräche`;

const profile = (t: TalkTeacher) =>
    [
        t.house,
        t.divisions.length > 0 ? `Abteilung ${t.divisions.join(', ')}` : null,
        t.talks_partial
            ? `${talks(t.talks)} im eigenen Schulhaus`
            : talks(t.talks),
    ].filter(Boolean);

function optionLabel(t: TalkTeacher): string {
    return t.takes_first_class
        ? `${t.name} – übernimmt eine 1. Klasse`
        : `${t.name} – ${profile(t).join(', ')}`;
}

export function PlanFields({
    plan: { form, teachers, listed, chosen, manual, choose },
}: {
    plan: PlanForm;
}) {
    const errors = form.errors as Record<string, string | undefined>;
    const free = listed.length === 0 || manual;

    return (
        <div className="flex flex-col gap-4">
            {errors.lock_version || errors.plan ? (
                <Alert variant="destructive" announce>
                    {errors.lock_version ?? errors.plan}
                </Alert>
            ) : null}
            {listed.length > 0 ? (
                <>
                    <Field
                        label="Lehrperson aus der Liste der Schulleitung"
                        error={
                            free
                                ? undefined
                                : (errors.secondary_teacher_email ??
                                  errors.secondary_teacher_name)
                        }
                        required
                    >
                        <NativeSelect
                            value={manual ? MANUAL : (chosen?.email ?? '')}
                            onChange={(e) => choose(e.target.value)}
                        >
                            <option value="">Bitte wählen</option>
                            {listed.map((t) => (
                                <option
                                    key={t.email}
                                    value={t.email}
                                    disabled={
                                        t.takes_first_class &&
                                        t.email !== chosen?.email
                                    }
                                >
                                    {optionLabel(t)}
                                </option>
                            ))}
                            <option value={MANUAL}>
                                Andere Lehrperson (von Hand)
                            </option>
                        </NativeSelect>
                    </Field>
                    {chosen?.listed && !manual ? (
                        <TeacherProfile teacher={chosen} />
                    ) : null}
                </>
            ) : (
                <TalkHint>
                    Die Schulleitung hat noch keine Lehrpersonen gemeldet. Bitte
                    von Hand erfassen.
                </TalkHint>
            )}
            {free ? (
                <>
                    <Field
                        label="Lehrperson Sek"
                        error={errors.secondary_teacher_name}
                        required
                    >
                        <Input
                            list="ze2-teachers"
                            maxLength={200}
                            autoComplete="off"
                            value={form.data.secondary_teacher_name}
                            onChange={(e) => {
                                const name = e.target.value;
                                const known = teachers.find(
                                    (t) => !t.listed && t.name === name,
                                );
                                form.setData((data) => ({
                                    ...data,
                                    secondary_teacher_name: name,
                                    secondary_teacher_email:
                                        known &&
                                        data.secondary_teacher_email === ''
                                            ? known.email
                                            : data.secondary_teacher_email,
                                }));
                            }}
                        />
                    </Field>
                    <datalist id="ze2-teachers">
                        {teachers
                            .filter((t) => !t.listed)
                            .map((t) => (
                                <option
                                    key={`${t.name}|${t.email}`}
                                    value={t.name}
                                />
                            ))}
                    </datalist>
                    <Field
                        label="Schulische E-Mail-Adresse"
                        hint="Bitte keine Lehrperson wählen, die nach den Sommerferien eine 1. Klasse übernimmt."
                        error={errors.secondary_teacher_email}
                        required
                    >
                        <Input
                            type="email"
                            maxLength={254}
                            autoComplete="off"
                            value={form.data.secondary_teacher_email}
                            onChange={(e) =>
                                form.setData(
                                    'secondary_teacher_email',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                </>
            ) : null}
            <fieldset className="flex flex-col gap-4 border-t border-border pt-4">
                <legend className="sr-only">Termin und Ort, freiwillig</legend>
                <div>
                    <p aria-hidden className="text-lg font-bold">
                        Termin und Ort (freiwillig)
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Die Klassenlehrperson kann den Termin nach dem
                        Vorgespräch selbst eintragen.
                    </p>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Datum" error={errors.date}>
                        <Input
                            type="date"
                            value={form.data.date}
                            onChange={(e) =>
                                form.setData('date', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Zeit" error={errors.time}>
                        <Input
                            type="time"
                            value={form.data.time}
                            onChange={(e) =>
                                form.setData('time', e.target.value)
                            }
                        />
                    </Field>
                </div>
                <Field label="Schulhaus und Zimmer" error={errors.place}>
                    <Input
                        maxLength={200}
                        value={form.data.place}
                        onChange={(e) => form.setData('place', e.target.value)}
                    />
                </Field>
            </fieldset>
        </div>
    );
}

function TeacherProfile({ teacher }: { teacher: TalkTeacher }) {
    return (
        <div className="rounded-lg bg-muted px-4 py-3 text-sm">
            <p>{profile(teacher).join(' · ')}</p>
            <p>
                Verfügbarkeit: {teacher.availability ?? 'keine Angabe'}
                {teacher.phone ? ` · Telefon ${teacher.phone}` : ''}
            </p>
        </div>
    );
}

/** Einladung per E-Mail: Empfänger:innen einzeln wählen, keine Vorauswahl (Auflage 729) */
export function InviteDialog({
    row,
    onClose,
}: {
    row: TalkCase | null;
    onClose: () => void;
}) {
    const [selected, setSelected] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const guardians = row?.guardians ?? [];
    const send = () => {
        if (!row) {
            return;
        }
        setBusy(true);
        router.post(
            `/verwaltung/kinder/${row.id}/gespraech/einladung/mail`,
            { guardian_ids: selected },
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusy(false);
                    onClose();
                },
            },
        );
    };

    return (
        <Dialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Einladung an die Eltern senden: ${row?.name ?? ''}`}
            description="Je gewählte Person geht eine E-Mail ohne Link mit Termin und Ort, ohne Namen des Kindes. Wählen Sie nur Personen, die eingeladen werden sollen, zum Beispiel bei getrennt lebenden Eltern."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        disabled={busy || selected.length === 0}
                        onClick={send}
                    >
                        {busy ? 'Wird gesendet …' : 'Senden'}
                    </Button>
                </>
            }
        >
            {guardians.length === 0 ? (
                <p className="text-sm">
                    Für die Erziehungsberechtigten ist keine E-Mail-Adresse
                    erfasst.
                </p>
            ) : (
                <fieldset className="flex flex-col gap-2">
                    <legend className="text-sm font-medium">
                        Empfänger:innen
                    </legend>
                    {guardians.map((g) => (
                        <Checkbox
                            key={g.id}
                            label={`${g.name} (${g.email ?? 'Adresse geschützt'})`}
                            checked={selected.includes(g.id)}
                            onChange={(e) =>
                                setSelected((current) =>
                                    e.target.checked
                                        ? [...current, g.id]
                                        : current.filter((id) => id !== g.id),
                                )
                            }
                        />
                    ))}
                </fieldset>
            )}
            {row ? <MailPreview mails={[invitationMail(row)]} /> : null}
        </Dialog>
    );
}
