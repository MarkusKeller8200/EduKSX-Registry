import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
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
} from '@eduksx/ui';
import { useState } from 'react';
import {
    DialogError,
    MunicipalityPeople,
    type People,
} from '@/components/municipality-people';
import { PageSection, TablePanel } from '@/components/page-layout';
import { RowActions } from '@/components/row-actions';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import type { SharedProps } from '@/types/shared';

export type School = {
    id: string;
    name: string;
    postal_street: string;
    postal_locality: string;
    lock_version: number;
    delete_blocked: string | null;
};

type Klass = {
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

type Confirm = { title: string; description: string; url: string };

/**
 * Schulhäuser und 6. Klassen der Schulgemeinde (#596): von Hand erfassen und ändern, unabhängig vom Import. Klassen je
 * Einschulung, die nicht abgeschlossen ist, dazu Klassenlehrpersonen und Schulleitungen. Ohne Kinder.
 */
export function MunicipalityClasses({
    base,
    data: { schools, rounds },
    people,
    archived,
}: {
    base: string;
    data: SchoolClasses;
    /** je Einschulung; null ohne das Recht, Einladungen zu versenden */
    people: Record<string, People> | null;
    archived: boolean;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const [school, setSchool] = useState<School | 'new' | null>(null);
    const [klass, setKlass] = useState<{
        round: Round;
        klass: Klass | null;
    } | null>(null);
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const schoolForm = useForm({
        name: '',
        postal_street: '',
        postal_locality: '',
        lock_version: 0 as number,
    });
    const classForm = useForm({
        name: '',
        school_id: '',
        lock_version: 0 as number,
    });
    const pageError = errors.school ?? errors.class ?? errors.person;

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
    const openSchool = (target: School | 'new') => {
        schoolForm.clearErrors();
        schoolForm.setData(schoolValues(target));
        setSchool(target);
    };
    const saveSchool = () => {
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
    const openClass = (round: Round, target: Klass | null) => {
        classForm.clearErrors();
        classForm.setData({
            name: target?.name ?? '',
            school_id:
                target?.school_id ??
                (schools.length === 1 ? schools[0].id : ''),
            lock_version: target?.lock_version ?? 0,
        });
        setKlass({ round, klass: target });
    };
    const saveClass = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setKlass(null),
        };
        if (klass?.klass === null) {
            classForm.post(
                `${base}/einschulungen/${klass.round.id}/klassen`,
                options,
            );
        } else if (klass !== null) {
            classForm.put(`${base}/klassen/${klass.klass.id}`, options);
        }
    };

    return (
        <PageSection
            id="schulhaeuser"
            title="Schulhäuser und 6. Klassen"
            panel={false}
            description={
                <p>
                    Von Hand erfassen oder mit der Liste importieren. Der Import
                    legt fehlende Schulhäuser und Klassen selbst an. Er erkennt
                    sie am Namen, darum hier gleich schreiben wie in der Liste.
                    {archived
                        ? ' Die Schulgemeinde ist archiviert, die Angaben sind nur lesbar.'
                        : ''}
                </p>
            }
        >
            {pageError !== undefined ? (
                <Alert variant="destructive">{pageError}</Alert>
            ) : null}

            <div>
                <Button
                    variant="outline"
                    disabled={archived}
                    onClick={() => openSchool('new')}
                >
                    Neues Schulhaus …
                </Button>
            </div>
            <TablePanel>
                <Table scrollLabel="Schulhäuser">
                    <TableCaption>Schulhäuser</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Schulhaus</TableHead>
                            <TableHead>Anschrift</TableHead>
                            <TableHead>Aktionen</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {schools.length === 0 ? (
                            <TableEmpty colSpan={3}>
                                Noch kein Schulhaus erfasst.
                            </TableEmpty>
                        ) : (
                            schools.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>{s.name}</TableCell>
                                    <TableCell>
                                        {[s.postal_street, s.postal_locality]
                                            .filter(Boolean)
                                            .join(', ') || '–'}
                                    </TableCell>
                                    <TableCell>
                                        <RowActions
                                            id={s.id}
                                            name={s.name}
                                            disabled={archived}
                                            deleteBlocked={s.delete_blocked}
                                            onEdit={() => openSchool(s)}
                                            onDelete={() =>
                                                setConfirm({
                                                    title: 'Schulhaus löschen?',
                                                    description: `${s.name} wird gelöscht.`,
                                                    url: `${base}/schulhaeuser/${s.id}`,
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

            {rounds.length === 0 ? (
                <p>
                    Klassen gehören zu einer Einschulung. Sie lassen sich
                    erfassen, sobald eine angelegt ist.
                </p>
            ) : null}
            {rounds.map((round) => (
                <div key={round.id} className="flex min-w-0 flex-col gap-4">
                    <h3 className="mt-2 text-base font-semibold">
                        {round.name}
                    </h3>
                    <div>
                        <Button
                            variant="outline"
                            disabled={archived || schools.length === 0}
                            aria-label={`Neue 6. Klasse, ${round.name}`}
                            aria-describedby={
                                schools.length === 0
                                    ? `klasse-grund-${round.id}`
                                    : undefined
                            }
                            onClick={() => openClass(round, null)}
                        >
                            Neue 6. Klasse …
                        </Button>
                        {schools.length === 0 ? (
                            <p
                                id={`klasse-grund-${round.id}`}
                                className="mt-1 text-sm text-muted-foreground"
                            >
                                Zuerst ein Schulhaus erfassen.
                            </p>
                        ) : null}
                    </div>
                    <TablePanel>
                        <Table scrollLabel={`6. Klassen, ${round.name}`}>
                            <TableCaption>6. Klassen</TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Klasse</TableHead>
                                    <TableHead>Schulhaus</TableHead>
                                    <TableHead>Aktionen</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {round.classes.length === 0 ? (
                                    <TableEmpty colSpan={3}>
                                        Noch keine 6. Klasse erfasst.
                                    </TableEmpty>
                                ) : (
                                    round.classes.map((c) => (
                                        <TableRow key={c.id}>
                                            <TableCell>{c.name}</TableCell>
                                            <TableCell>{c.school}</TableCell>
                                            <TableCell>
                                                <RowActions
                                                    id={c.id}
                                                    name={`Klasse ${c.name}, ${c.school}`}
                                                    disabled={archived}
                                                    editBlocked={c.edit_blocked}
                                                    deleteBlocked={
                                                        c.delete_blocked
                                                    }
                                                    onEdit={() =>
                                                        openClass(round, c)
                                                    }
                                                    onDelete={() =>
                                                        setConfirm({
                                                            title: 'Klasse löschen?',
                                                            description: `Die Klasse ${c.name} (${c.school}) wird gelöscht.`,
                                                            url: `${base}/klassen/${c.id}`,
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
                    {people?.[round.id] ? (
                        <MunicipalityPeople
                            base={base}
                            round={round}
                            schools={schools}
                            people={people[round.id]}
                            archived={archived}
                        />
                    ) : null}
                </div>
            ))}

            <Dialog
                open={school !== null}
                onOpenChange={(o) => (o ? null : setSchool(null))}
                title={
                    school === 'new'
                        ? 'Neues Schulhaus'
                        : 'Schulhaus bearbeiten'
                }
                description={
                    school === 'new'
                        ? undefined
                        : 'Der neue Name gilt in allen Einschulungen.'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setSchool(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                schoolForm.data,
                                school === null || school === 'new'
                                    ? {}
                                    : schoolValues(school),
                            )}
                            loading={schoolForm.processing}
                            onClick={saveSchool}
                        />
                    </>
                }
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
                <DialogError errors={schoolForm.errors} />
            </Dialog>

            <Dialog
                open={klass !== null}
                onOpenChange={(o) => (o ? null : setKlass(null))}
                title={
                    klass?.klass === null
                        ? 'Neue 6. Klasse'
                        : '6. Klasse bearbeiten'
                }
                description={klass?.round.name}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setKlass(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                classForm.data,
                                klass?.klass
                                    ? {
                                          name: klass.klass.name,
                                          school_id: klass.klass.school_id,
                                      }
                                    : {},
                            )}
                            loading={classForm.processing}
                            onClick={saveClass}
                        />
                    </>
                }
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
                    hint={klass?.klass?.school_blocked ?? undefined}
                    required
                >
                    <NativeSelect
                        value={classForm.data.school_id}
                        disabled={Boolean(klass?.klass?.school_blocked)}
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
                <DialogError errors={classForm.errors} />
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
        </PageSection>
    );
}
