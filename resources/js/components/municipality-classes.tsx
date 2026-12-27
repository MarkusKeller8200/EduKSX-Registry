import { useForm } from '@inertiajs/react';
import { Field, FieldRow, Input, NativeSelect } from '@eduksx/ui';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { hasChanges } from '@/lib/form-changes';

export type School = {
    id: string;
    name: string;
    postal_street: string;
    postal_locality: string;
    lock_version: number;
    delete_blocked: string | null;
};

export type Klass = {
    id: string;
    name: string;
    school_id: string;
    school: string;
    lock_version: number;
    edit_blocked: string | null;
    school_blocked: string | null;
    delete_blocked: string | null;
};

export type Round = { id: string; name: string; classes: Klass[] };

export type SchoolClasses = { schools: School[]; rounds: Round[] };

/** Detailansicht eines Schulhauses (#596): Name und Anschrift, unabhängig vom Import. */
export function useSchoolSheet(base: string): {
    open: (target: School | 'new') => void;
    sheet: ReactNode;
} {
    const [school, setSchool] = useState<School | 'new' | null>(null);
    const schoolForm = useForm({
        name: '',
        postal_street: '',
        postal_locality: '',
        lock_version: 0 as number,
    });
    const schoolValues = (target: School | 'new') =>
        target === 'new'
            ? {
                  name: '',
                  postal_street: '',
                  postal_locality: '',
                  lock_version: 0,
              }
            : {
                  name: target.name,
                  postal_street: target.postal_street,
                  postal_locality: target.postal_locality,
                  lock_version: target.lock_version,
              };
    const save = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setSchool(null),
        };
        if (school === 'new') {
            schoolForm.post(`${base}/schulhaeuser`, options);
        } else if (school !== null) {
            schoolForm.put(`${base}/schulhaeuser/${school.id}`, options);
        }
    };

    return {
        open: (target) => {
            schoolForm.clearErrors();
            schoolForm.setData(schoolValues(target));
            setSchool(target);
        },
        sheet: (
            <EditSheet
                open={school !== null}
                onClose={() => setSchool(null)}
                title={
                    school === 'new'
                        ? 'Neues Schulhaus'
                        : 'Schulhaus bearbeiten'
                }
                description={
                    school === 'new'
                        ? 'Der Import erkennt Schulhäuser am Namen, darum gleich schreiben wie in der Liste.'
                        : 'Der neue Name gilt in allen Einschulungen.'
                }
                changed={hasChanges(
                    schoolForm.data,
                    schoolValues(school ?? 'new'),
                )}
                loading={schoolForm.processing}
                onSave={save}
            >
                <Field
                    label="Name des Schulhauses"
                    error={schoolForm.errors.name}
                    required
                >
                    <Input
                        maxLength={120}
                        value={schoolForm.data.name}
                        onChange={(e) =>
                            schoolForm.setData('name', e.target.value)
                        }
                    />
                </Field>
                <FieldRow>
                    <Field
                        label="Strasse und Nummer"
                        error={schoolForm.errors.postal_street}
                        hint="Keine Namen von Personen."
                    >
                        <Input
                            maxLength={100}
                            value={schoolForm.data.postal_street}
                            onChange={(e) =>
                                schoolForm.setData(
                                    'postal_street',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="PLZ und Ort"
                        hint="Keine Namen von Personen."
                        error={schoolForm.errors.postal_locality}
                    >
                        <Input
                            maxLength={100}
                            value={schoolForm.data.postal_locality}
                            onChange={(e) =>
                                schoolForm.setData(
                                    'postal_locality',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                </FieldRow>
                <SheetError
                    errors={schoolForm.errors}
                    fields={['name', 'postal_street', 'postal_locality']}
                />
            </EditSheet>
        ),
    };
}

/** Detailansicht einer 6. Klasse in einer Einschulung (#596), ohne Kinder. */
export function useClassSheet({
    base,
    round,
    schools,
}: {
    base: string;
    round: Round | null;
    schools: School[];
}): {
    open: (target: Klass | null, schoolId?: string) => void;
    sheet: ReactNode;
} {
    const [open, setOpen] = useState(false);
    const [klass, setKlass] = useState<Klass | null>(null);
    /** Schulhaus, unter dem «Klasse hinzufügen» gewählt wurde */
    const [presetSchool, setPresetSchool] = useState('');
    const classForm = useForm({
        name: '',
        school_id: '',
        lock_version: 0 as number,
    });
    const save = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        };
        if (klass !== null) {
            classForm.put(`${base}/klassen/${klass.id}`, options);
        } else if (round !== null) {
            classForm.post(
                `${base}/einschulungen/${round.id}/klassen`,
                options,
            );
        }
    };

    return {
        open: (target, schoolId = '') => {
            classForm.clearErrors();
            classForm.setData({
                name: target?.name ?? '',
                school_id: target?.school_id ?? schoolId,
                lock_version: target?.lock_version ?? 0,
            });
            setPresetSchool(schoolId);
            setKlass(target);
            setOpen(true);
        },
        sheet: (
            <EditSheet
                open={open}
                onClose={() => setOpen(false)}
                title={
                    klass === null ? 'Neue 6. Klasse' : '6. Klasse bearbeiten'
                }
                description={round?.name}
                changed={hasChanges(
                    classForm.data,
                    klass === null
                        ? { name: '', school_id: presetSchool }
                        : { name: klass.name, school_id: klass.school_id },
                )}
                loading={classForm.processing}
                onSave={save}
            >
                <Field
                    label="Bezeichnung"
                    error={classForm.errors.name}
                    hint="Z. B. 6a. Keine Namen von Personen."
                    required
                >
                    <Input
                        maxLength={40}
                        value={classForm.data.name}
                        onChange={(e) =>
                            classForm.setData('name', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Schulhaus"
                    error={classForm.errors.school_id}
                    hint={klass?.school_blocked ?? undefined}
                    required
                >
                    <NativeSelect
                        value={classForm.data.school_id}
                        disabled={Boolean(klass?.school_blocked)}
                        onChange={(e) =>
                            classForm.setData('school_id', e.target.value)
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
                    errors={classForm.errors}
                    fields={['name', 'school_id']}
                />
            </EditSheet>
        ),
    };
}
