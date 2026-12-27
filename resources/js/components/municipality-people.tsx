import { useForm } from '@inertiajs/react';
import {
    Checkbox,
    Field,
    FieldRow,
    Input,
    NativeSelect,
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import type { Round, School } from '@/components/municipality-classes';
import { hasChanges } from '@/lib/form-changes';

export type Teacher = {
    id: string;
    given_name: string;
    family_name: string;
    email: string;
    phone: string | null;
    note: string | null;
    lock_version: number;
    class_ids: string[];
    /** abgeschlossen oder mit einem Zugang, der nicht widerrufen ist: nicht lösbar */
    fixed_class_ids: string[];
    own: boolean;
    email_fixed: boolean;
    delete_blocked: string | null;
};

export type Head = {
    id: string;
    given_name: string;
    family_name: string;
    email: string;
    school_id: string;
    lock_version: number;
};

export type People = { teachers: Teacher[]; heads: Head[] };

const NOTE_HINT =
    'Nur dienstliche Angaben, z. B. Stellenteilung oder Erreichbarkeit. Keine Angaben zu Kindern, Gesundheit oder Beurteilungen. Höchstens 200 Zeichen; auch für die Schulgemeinde sichtbar.';

/** Vor- und Nachname, wie sie auf der Seite stehen */
export const fullName = (person: {
    given_name: string;
    family_name: string;
}): string => `${person.given_name} ${person.family_name}`;

/**
 * Detailansicht einer Klassenlehrperson (#596): Angaben und Klassen, mehrere Lehrpersonen je Klasse sind möglich
 * (Stellenteilung). Mit einer vorgewählten Klasse («Zuweisen») lässt sich auch eine schon erfasste Lehrperson wählen.
 */
export function useTeacherSheet({
    base,
    round,
    teachers,
}: {
    base: string;
    round: Round | null;
    teachers: Teacher[];
}): {
    open: (target: Teacher | 'new', classId?: string) => void;
    sheet: ReactNode;
} {
    const [teacher, setTeacher] = useState<Teacher | 'new' | null>(null);
    /** Klasse, für die eine Lehrperson gesucht wird */
    const [assignTo, setAssignTo] = useState<string | null>(null);
    const teacherForm = useForm({
        given_name: '',
        family_name: '',
        email: '',
        phone: '',
        note: '',
        class_ids: [] as string[],
        lock_version: 0 as number,
    });
    const editing = teacher === 'new' ? null : teacher;
    const foreign = editing !== null && !editing.own;
    const classes = round?.classes ?? [];
    const candidates =
        assignTo === null
            ? []
            : teachers.filter((t) => !t.class_ids.includes(assignTo));
    const teacherValues = (target: Teacher | 'new') =>
        target === 'new'
            ? {
                  given_name: '',
                  family_name: '',
                  email: '',
                  phone: '',
                  note: '',
                  class_ids: [],
                  lock_version: 0,
              }
            : {
                  given_name: target.given_name,
                  family_name: target.family_name,
                  email: target.email,
                  phone: target.phone ?? '',
                  note: target.note ?? '',
                  class_ids: target.class_ids,
                  lock_version: target.lock_version,
              };
    const show = (target: Teacher | 'new', classId: string | null) => {
        const values = teacherValues(target);
        teacherForm.clearErrors();
        teacherForm.setData({
            ...values,
            class_ids:
                classId === null || values.class_ids.includes(classId)
                    ? values.class_ids
                    : [...values.class_ids, classId],
        });
        setTeacher(target);
    };
    const save = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setTeacher(null),
        };
        if (round === null) {
            return;
        }
        if (editing === null) {
            teacherForm.post(
                `${base}/einschulungen/${round.id}/lehrpersonen`,
                options,
            );
        } else {
            teacherForm.put(`${base}/lehrpersonen/${editing.id}`, options);
        }
    };
    const sorted = (ids: string[]) => [...ids].sort();
    const teacherErrors = teacherForm.errors as Record<
        string,
        string | undefined
    >;
    const target = classes.find((c) => c.id === assignTo);
    // getippte Angaben: ein Wechsel der Lehrperson würde sie überschreiben
    const typed = hasChanges(
        { ...teacherForm.data, class_ids: [] },
        { ...teacherValues(editing ?? 'new'), class_ids: [] },
    );

    return {
        open: (next, classId) => {
            setAssignTo(classId ?? null);
            show(next, classId ?? null);
        },
        sheet: (
            <EditSheet
                open={teacher !== null}
                onClose={() => setTeacher(null)}
                title={
                    target !== undefined
                        ? `Lehrperson für ${target.name}`
                        : teacher === 'new'
                          ? 'Neue Klassenlehrperson'
                          : 'Klassenlehrperson bearbeiten'
                }
                description={
                    foreign
                        ? 'Die Angaben pflegt eine andere Schulgemeinde. Hier lassen sich nur die Klassen ändern.'
                        : target !== undefined
                          ? `${target.school}, ${round?.name}`
                          : round?.name
                }
                changed={hasChanges(
                    {
                        ...teacherForm.data,
                        class_ids: sorted(teacherForm.data.class_ids),
                    },
                    editing === null
                        ? { class_ids: assignTo === null ? [] : [assignTo] }
                        : {
                              ...teacherValues(editing),
                              class_ids: sorted(editing.class_ids),
                          },
                )}
                loading={teacherForm.processing}
                onSave={save}
            >
                {candidates.length > 0 ? (
                    <Field
                        label="Lehrperson"
                        hint={
                            typed
                                ? 'Gesperrt, solange unten geänderte Angaben stehen.'
                                : undefined
                        }
                    >
                        <NativeSelect
                            disabled={typed}
                            value={editing?.id ?? ''}
                            onChange={(e) =>
                                show(
                                    teachers.find(
                                        (t) => t.id === e.target.value,
                                    ) ?? 'new',
                                    assignTo,
                                )
                            }
                        >
                            <option value="">Neu erfassen</option>
                            {candidates.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {fullName(t)}, {t.email}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                ) : null}
                <FieldRow>
                    <Field
                        label="Vorname"
                        error={teacherErrors.given_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            disabled={foreign}
                            value={teacherForm.data.given_name}
                            onChange={(e) =>
                                teacherForm.setData(
                                    'given_name',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Name"
                        error={teacherErrors.family_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            disabled={foreign}
                            value={teacherForm.data.family_name}
                            onChange={(e) =>
                                teacherForm.setData(
                                    'family_name',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                </FieldRow>
                <Field
                    label="E-Mail"
                    error={teacherErrors.email}
                    hint={
                        editing?.email_fixed
                            ? 'Schon eingeladen: Die Adresse ändert die Administration auf der Seite der Klasse.'
                            : 'Dienstliche Adresse. Mit ihr erhält die Lehrperson den Zugang zum Formular.'
                    }
                    required
                >
                    <Input
                        type="email"
                        maxLength={254}
                        disabled={foreign || editing?.email_fixed === true}
                        value={teacherForm.data.email}
                        onChange={(e) =>
                            teacherForm.setData('email', e.target.value)
                        }
                    />
                </Field>
                <Field label="Telefon" error={teacherErrors.phone}>
                    <Input
                        type="tel"
                        maxLength={40}
                        disabled={foreign}
                        value={teacherForm.data.phone}
                        onChange={(e) =>
                            teacherForm.setData('phone', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Notiz"
                    error={teacherErrors.note}
                    hint={NOTE_HINT}
                >
                    <Textarea
                        rows={2}
                        maxLength={200}
                        disabled={foreign}
                        value={teacherForm.data.note}
                        onChange={(e) =>
                            teacherForm.setData('note', e.target.value)
                        }
                    />
                </Field>
                <fieldset className="flex flex-col gap-2">
                    <legend className="mb-2 text-sm font-medium">
                        Klassen
                    </legend>
                    {classes.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Noch keine 6. Klasse erfasst. Sie lässt sich später
                            zuordnen.
                        </p>
                    ) : null}
                    {classes.map((c) => {
                        const fixed =
                            editing?.fixed_class_ids.includes(c.id) === true;

                        return (
                            <Checkbox
                                key={c.id}
                                label={`${c.name}, ${c.school}`}
                                hint={
                                    fixed
                                        ? 'Schon eingeladen oder abgeschlossen. Den Zugang widerruft man auf der Seite der Klasse.'
                                        : undefined
                                }
                                disabled={fixed}
                                checked={teacherForm.data.class_ids.includes(
                                    c.id,
                                )}
                                onChange={(e) =>
                                    teacherForm.setData(
                                        'class_ids',
                                        e.target.checked
                                            ? [
                                                  ...teacherForm.data.class_ids,
                                                  c.id,
                                              ]
                                            : teacherForm.data.class_ids.filter(
                                                  (id) => id !== c.id,
                                              ),
                                    )
                                }
                            />
                        );
                    })}
                    {teacherErrors.class_ids ? (
                        <p role="alert" className="text-sm text-destructive">
                            {teacherErrors.class_ids}
                        </p>
                    ) : null}
                </fieldset>
                <SheetError
                    errors={teacherErrors}
                    fields={[
                        'given_name',
                        'family_name',
                        'email',
                        'phone',
                        'note',
                        'class_ids',
                    ]}
                />
            </EditSheet>
        ),
    };
}

/** Detailansicht einer Schulleitung (#596): freiwillig, nur als Kontakt für Einladungen zu Gesprächen. */
export function useHeadSheet({
    base,
    round,
    schools,
}: {
    base: string;
    round: Round | null;
    schools: School[];
}): { open: (target: Head | 'new') => void; sheet: ReactNode } {
    const [head, setHead] = useState<Head | 'new' | null>(null);
    const headForm = useForm({
        given_name: '',
        family_name: '',
        email: '',
        school_id: '',
        lock_version: 0 as number,
    });
    const headValues = (target: Head | 'new') =>
        target === 'new'
            ? {
                  given_name: '',
                  family_name: '',
                  email: '',
                  school_id: schools.length === 1 ? schools[0].id : '',
                  lock_version: 0,
              }
            : {
                  given_name: target.given_name,
                  family_name: target.family_name,
                  email: target.email,
                  school_id: target.school_id,
                  lock_version: target.lock_version,
              };
    const save = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setHead(null),
        };
        if (head === 'new' && round !== null) {
            headForm.post(
                `${base}/einschulungen/${round.id}/schulleitungen`,
                options,
            );
        } else if (head !== null && head !== 'new') {
            headForm.put(`${base}/schulleitungen/${head.id}`, options);
        }
    };
    const headErrors = headForm.errors as Record<string, string | undefined>;

    return {
        open: (target) => {
            headForm.clearErrors();
            headForm.setData(headValues(target));
            setHead(target);
        },
        sheet: (
            <EditSheet
                open={head !== null}
                onClose={() => setHead(null)}
                title={
                    head === 'new'
                        ? 'Neue Schulleitung'
                        : 'Schulleitung bearbeiten'
                }
                description={`${round?.name ?? ''}. Nur als Kontakt für Einladungen zu Gesprächen. Die Schulleitung erhält damit keinen Zugang.`}
                changed={hasChanges(
                    headForm.data,
                    head === null || head === 'new'
                        ? headValues('new')
                        : headValues(head),
                )}
                loading={headForm.processing}
                onSave={save}
            >
                <FieldRow>
                    <Field
                        label="Vorname"
                        error={headErrors.given_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            value={headForm.data.given_name}
                            onChange={(e) =>
                                headForm.setData('given_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Name" error={headErrors.family_name} required>
                        <Input
                            maxLength={100}
                            value={headForm.data.family_name}
                            onChange={(e) =>
                                headForm.setData('family_name', e.target.value)
                            }
                        />
                    </Field>
                </FieldRow>
                <Field
                    label="E-Mail"
                    error={headErrors.email}
                    hint="Dienstliche Adresse, keine private."
                    required
                >
                    <Input
                        type="email"
                        maxLength={254}
                        value={headForm.data.email}
                        onChange={(e) =>
                            headForm.setData('email', e.target.value)
                        }
                    />
                </Field>
                <Field label="Schulhaus" error={headErrors.school_id} required>
                    <NativeSelect
                        value={headForm.data.school_id}
                        onChange={(e) =>
                            headForm.setData('school_id', e.target.value)
                        }
                    >
                        <option value="">Bitte wählen</option>
                        {schools.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <SheetError
                    errors={headErrors}
                    fields={['given_name', 'family_name', 'email', 'school_id']}
                />
            </EditSheet>
        ),
    };
}
