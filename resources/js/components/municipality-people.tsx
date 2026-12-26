import { router, useForm } from '@inertiajs/react';
import {
    AlertDialog,
    Button,
    Checkbox,
    Dialog,
    Field,
    FieldRow,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import type { Round, School } from '@/components/municipality-classes';
import { TablePanel } from '@/components/page-layout';
import { RowActions } from '@/components/row-actions';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type Teacher = {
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

type Head = {
    id: string;
    given_name: string;
    family_name: string;
    email: string;
    school_id: string;
    lock_version: number;
};

export type People = { teachers: Teacher[]; heads: Head[] };

type Confirm = { title: string; description: string; url: string };

const NOTE_HINT =
    'Nur dienstliche Angaben, z. B. Stellenteilung oder Erreichbarkeit. Keine Angaben zu Kindern, Gesundheit oder Beurteilungen. Höchstens 200 Zeichen; auch für die Schulgemeinde sichtbar.';

/**
 * Klassenlehrpersonen und Schulleitungen der Schulgemeinde in einer Einschulung (#596): nur mit dem Recht, Einladungen
 * zu versenden. Klassen wählt man bei der Lehrperson, mehrere je Klasse sind möglich (Stellenteilung).
 */
export function MunicipalityPeople({
    base,
    round,
    schools,
    people: { teachers, heads },
    archived,
}: {
    base: string;
    round: Round;
    schools: School[];
    people: People;
    archived: boolean;
}) {
    const [teacher, setTeacher] = useState<Teacher | 'new' | null>(null);
    const [head, setHead] = useState<Head | 'new' | null>(null);
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const teacherForm = useForm({
        given_name: '',
        family_name: '',
        email: '',
        phone: '',
        note: '',
        class_ids: [] as string[],
        lock_version: 0 as number,
    });
    const headForm = useForm({
        given_name: '',
        family_name: '',
        email: '',
        school_id: '',
        lock_version: 0 as number,
    });
    const editing = teacher === 'new' ? null : teacher;
    const foreign = editing !== null && !editing.own;
    const className = (id: string) => {
        const found = round.classes.find((c) => c.id === id);

        return found ? `${found.name}, ${found.school}` : '';
    };
    const schoolName = (id: string) =>
        schools.find((s) => s.id === id)?.name ?? '';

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
    const openTeacher = (target: Teacher | 'new') => {
        teacherForm.clearErrors();
        teacherForm.setData(teacherValues(target));
        setTeacher(target);
    };
    const saveTeacher = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setTeacher(null),
        };
        if (editing === null) {
            teacherForm.post(
                `${base}/einschulungen/${round.id}/lehrpersonen`,
                options,
            );
        } else {
            teacherForm.put(`${base}/lehrpersonen/${editing.id}`, options);
        }
    };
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
    const openHead = (target: Head | 'new') => {
        headForm.clearErrors();
        headForm.setData(headValues(target));
        setHead(target);
    };
    const saveHead = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setHead(null),
        };
        if (head === 'new') {
            headForm.post(
                `${base}/einschulungen/${round.id}/schulleitungen`,
                options,
            );
        } else if (head !== null) {
            headForm.put(`${base}/schulleitungen/${head.id}`, options);
        }
    };
    const teacherErrors = teacherForm.errors as Record<
        string,
        string | undefined
    >;
    const headErrors = headForm.errors as Record<string, string | undefined>;

    return (
        <>
            <div>
                <Button
                    variant="outline"
                    disabled={archived}
                    aria-label={`Neue Klassenlehrperson, ${round.name}`}
                    onClick={() => openTeacher('new')}
                >
                    Neue Klassenlehrperson …
                </Button>
            </div>
            <TablePanel>
                <Table scrollLabel={`Klassenlehrpersonen, ${round.name}`}>
                    <TableCaption>Klassenlehrpersonen</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Kontakt</TableHead>
                            <TableHead>Klassen</TableHead>
                            <TableHead>Aktionen</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {teachers.length === 0 ? (
                            <TableEmpty colSpan={4}>
                                Noch keine Klassenlehrperson erfasst.
                            </TableEmpty>
                        ) : (
                            teachers.map((t) => (
                                <TableRow key={t.id}>
                                    <TableCell>
                                        {t.given_name} {t.family_name}
                                    </TableCell>
                                    <TableCell>
                                        <span className="block">{t.email}</span>
                                        {t.phone !== null ? (
                                            <span className="block text-sm text-muted-foreground">
                                                {t.phone}
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        {t.class_ids.length === 0
                                            ? 'keine'
                                            : t.class_ids.map((id) => (
                                                  <span
                                                      key={id}
                                                      className="block"
                                                  >
                                                      {className(id)}
                                                  </span>
                                              ))}
                                    </TableCell>
                                    <TableCell>
                                        <RowActions
                                            id={t.id}
                                            name={`${t.given_name} ${t.family_name}`}
                                            disabled={archived}
                                            deleteBlocked={t.delete_blocked}
                                            onEdit={() => openTeacher(t)}
                                            onDelete={() =>
                                                setConfirm({
                                                    title: 'Klassenlehrperson löschen?',
                                                    description: `${t.given_name} ${t.family_name} wird gelöscht.`,
                                                    url: `${base}/lehrpersonen/${t.id}`,
                                                })
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>

            <div>
                <Button
                    variant="outline"
                    disabled={archived || schools.length === 0}
                    aria-label={`Neue Schulleitung, ${round.name}`}
                    aria-describedby={
                        schools.length === 0
                            ? `schulleitung-grund-${round.id}`
                            : undefined
                    }
                    onClick={() => openHead('new')}
                >
                    Neue Schulleitung …
                </Button>
                {schools.length === 0 ? (
                    <p
                        id={`schulleitung-grund-${round.id}`}
                        className="mt-1 text-sm text-muted-foreground"
                    >
                        Zuerst ein Schulhaus erfassen.
                    </p>
                ) : null}
            </div>
            <TablePanel>
                <Table scrollLabel={`Schulleitungen, ${round.name}`}>
                    <TableCaption>Schulleitungen (freiwillig)</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>E-Mail</TableHead>
                            <TableHead>Schulhaus</TableHead>
                            <TableHead>Aktionen</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {heads.length === 0 ? (
                            <TableEmpty colSpan={4}>
                                Noch keine Schulleitung erfasst.
                            </TableEmpty>
                        ) : (
                            heads.map((h) => (
                                <TableRow key={h.id}>
                                    <TableCell>
                                        {h.given_name} {h.family_name}
                                    </TableCell>
                                    <TableCell>{h.email}</TableCell>
                                    <TableCell>
                                        {schoolName(h.school_id)}
                                    </TableCell>
                                    <TableCell>
                                        <RowActions
                                            id={h.id}
                                            name={`${h.given_name} ${h.family_name}, ${schoolName(h.school_id)}`}
                                            disabled={archived}
                                            deleteBlocked={null}
                                            onEdit={() => openHead(h)}
                                            onDelete={() =>
                                                setConfirm({
                                                    title: 'Schulleitung löschen?',
                                                    description: `${h.given_name} ${h.family_name} (${schoolName(h.school_id)}) wird gelöscht.`,
                                                    url: `${base}/schulleitungen/${h.id}`,
                                                })
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>

            <Dialog
                open={teacher !== null}
                onOpenChange={(o) => (o ? null : setTeacher(null))}
                title={
                    teacher === 'new'
                        ? 'Neue Klassenlehrperson'
                        : 'Klassenlehrperson bearbeiten'
                }
                description={
                    foreign
                        ? 'Die Angaben pflegt eine andere Schulgemeinde. Hier lassen sich nur die Klassen ändern.'
                        : round.name
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setTeacher(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                {
                                    ...teacherForm.data,
                                    class_ids: [
                                        ...teacherForm.data.class_ids,
                                    ].sort(),
                                },
                                editing === null
                                    ? {}
                                    : {
                                          ...teacherValues(editing),
                                          class_ids: [
                                              ...editing.class_ids,
                                          ].sort(),
                                      },
                            )}
                            loading={teacherForm.processing}
                            onClick={saveTeacher}
                        />
                    </>
                }
            >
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
                    {round.classes.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Noch keine 6. Klasse erfasst. Sie lässt sich später
                            zuordnen.
                        </p>
                    ) : null}
                    {round.classes.map((c) => {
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
                <DialogError errors={teacherErrors} />
            </Dialog>

            <Dialog
                open={head !== null}
                onOpenChange={(o) => (o ? null : setHead(null))}
                title={
                    head === 'new'
                        ? 'Neue Schulleitung'
                        : 'Schulleitung bearbeiten'
                }
                description={`${round.name}. Nur als Kontakt für Einladungen zu Gesprächen. Die Schulleitung erhält damit keinen Zugang.`}
                footer={
                    <>
                        <Button variant="outline" onClick={() => setHead(null)}>
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                headForm.data,
                                head === null || head === 'new'
                                    ? {}
                                    : headValues(head),
                            )}
                            loading={headForm.processing}
                            onClick={saveHead}
                        />
                    </>
                }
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
                <DialogError errors={headErrors} />
            </Dialog>

            <AlertDialog
                open={confirm !== null}
                onOpenChange={(o) => (o ? null : setConfirm(null))}
                title={confirm?.title ?? ''}
                description={confirm?.description ?? ''}
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (confirm !== null) {
                        router.delete(confirm.url, { preserveScroll: true });
                    }
                    setConfirm(null);
                }}
            />
        </>
    );
}

/** Meldung ohne eigenes Feld, z. B. bei inzwischen geänderten Angaben. */
export function DialogError({
    errors,
}: {
    errors: Record<string, string | undefined>;
}) {
    const message = errors.school ?? errors.class ?? errors.person;

    return message !== undefined ? (
        <p role="alert" className="text-sm text-destructive">
            {message}
        </p>
    ) : null;
}
