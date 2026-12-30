import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    Dialog,
    Field,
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
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Ban, Check, Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { HouseLabel } from '@/components/house-label';
import { SaveButton } from '@/components/save-button';
import { TalkCard } from '@/components/second-talk-parts';
import { StateBadge } from '@/components/state-badge';
import type { ListedTeacher } from '@/types/second-talk';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

/** Erfassen bzw. ändern (mit `teacher`): Name und dienstliche Adresse (#216), Telefon und Erreichbarkeit (#222). */
function TeacherDialog({
    roundId,
    teacher,
    houses,
    divisions,
    allowedDomains,
    onClose,
}: {
    roundId: string;
    teacher: ListedTeacher | null;
    houses: { id: string; name: string }[];
    divisions: string[];
    allowedDomains: string[];
    onClose: () => void;
}) {
    const form = useForm({
        name: teacher?.name ?? '',
        email: teacher?.email ?? '',
        phone: teacher?.phone ?? '',
        availability: teacher?.availability ?? '',
        secondary_school_house_id: teacher?.house_id ?? '',
        divisions: teacher?.divisions ?? [],
        takes_first_class: teacher?.takes_first_class ?? false,
        joins_location_talks: teacher?.joins_location_talks ?? false,
        lock_version: teacher?.lock_version ?? 0,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = () => {
        const options = { onSuccess: onClose, preserveScroll: true };
        if (teacher) {
            form.put(`/verwaltung/ze2-lehrpersonen/${teacher.id}`, options);
        } else {
            form.post(
                `/verwaltung/einschulungen/${roundId}/ze2-lehrpersonen`,
                options,
            );
        }
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={teacher ? 'Lehrperson ändern' : 'Lehrperson erfassen'}
            description="Die Lehrperson erhält beim Erfassen keine Mail. Alle Angaben ausser Name und Adresse sind freiwillig."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={submit}
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.teacher || errors.lock_version ? (
                    <Alert variant="destructive" announce>
                        {errors.teacher ?? errors.lock_version}
                    </Alert>
                ) : null}
                <Field label="Name" error={form.errors.name} required>
                    <Input
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="E-Mail-Adresse"
                    hint={
                        allowedDomains.length > 0
                            ? `Nur Adressen der Schule (${allowedDomains.join(', ')}).`
                            : 'Nur Adressen der Schule.'
                    }
                    error={form.errors.email}
                    required
                >
                    <Input
                        type="email"
                        maxLength={254}
                        autoComplete="off"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Field
                    label="Schulhaus"
                    error={errors.secondary_school_house_id}
                >
                    <NativeSelect
                        value={form.data.secondary_school_house_id}
                        onChange={(e) =>
                            form.setData(
                                'secondary_school_house_id',
                                e.target.value,
                            )
                        }
                    >
                        <option value="">Keine Angabe</option>
                        {houses.map((house) => (
                            <option key={house.id} value={house.id}>
                                {house.name}
                            </option>
                        ))}
                        {teacher?.house_id &&
                        !houses.some((h) => h.id === teacher.house_id) ? (
                            <option value={teacher.house_id}>
                                {teacher.house} (archiviert)
                            </option>
                        ) : null}
                    </NativeSelect>
                </Field>
                <fieldset className="flex flex-col gap-2">
                    <legend className="text-sm font-medium">
                        Unterrichtet in Abteilung
                    </legend>
                    <div className="flex flex-wrap gap-x-6 gap-y-2">
                        {divisions.map((division) => (
                            <Checkbox
                                key={division}
                                label={division}
                                checked={form.data.divisions.includes(division)}
                                onChange={(e) =>
                                    form.setData(
                                        'divisions',
                                        divisions.filter((d) =>
                                            d === division
                                                ? e.target.checked
                                                : form.data.divisions.includes(
                                                      d,
                                                  ),
                                        ),
                                    )
                                }
                            />
                        ))}
                    </div>
                </fieldset>
                <Checkbox
                    label="Übernimmt nach den Sommerferien eine 1. Klasse (für Zweitgespräche nicht wählbar)"
                    checked={form.data.takes_first_class}
                    onChange={(e) =>
                        form.setData('takes_first_class', e.target.checked)
                    }
                />
                <Checkbox
                    label="Nimmt auch an Standortgesprächen teil"
                    hint="Klassenlehrpersonen der Primarschule sehen dann Name und Schulhaus und können das Datum per E-Mail mitteilen, wenn das in den Einstellungen eingeschaltet ist. Bitte die Lehrperson vorher informieren."
                    checked={form.data.joins_location_talks}
                    onChange={(e) =>
                        form.setData('joins_location_talks', e.target.checked)
                    }
                />
                <Field
                    label="Telefon"
                    hint="Dienstliche Nummer, z. B. des Lehrerzimmers. Höchstens 40 Zeichen."
                    error={errors.phone}
                >
                    <Input
                        type="tel"
                        maxLength={40}
                        autoComplete="off"
                        value={form.data.phone}
                        onChange={(e) => form.setData('phone', e.target.value)}
                    />
                </Field>
                <Field
                    label="Verfügbarkeit"
                    hint="Nur Tage und Zeiten, z. B. «Mo und Do ab 15 Uhr». Keine Gründe für Abwesenheiten, keine privaten Angaben. Höchstens 200 Zeichen."
                    error={errors.availability}
                >
                    <Input
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.availability}
                        onChange={(e) =>
                            form.setData('availability', e.target.value)
                        }
                    />
                </Field>
            </div>
        </Dialog>
    );
}

const TITLE = 'Lehrpersonen für Zweitgespräche';
const EMPTY = 'Noch keine Lehrperson gemeldet.';
const NOTE =
    'Wer am Zweitgespräch teilnimmt, unterrichtet das Kind später nicht. Darum ist nicht wählbar, wer nach den Sommerferien eine 1. Klasse übernimmt.';

/** Register «Lehrpersonen» (#216, #702): meldet die Schulleitung je Einschulung, die Gesprächsplanung wählt daraus. */
export function TalkTeachers({
    roundId,
    teachers,
    houses,
    divisions,
    allowedDomains,
    editable,
}: {
    roundId: string;
    teachers: ListedTeacher[];
    houses: { id: string; name: string }[];
    divisions: string[];
    allowedDomains: string[];
    editable: boolean;
}) {
    const classic = useStil() === 'klassisch';
    const [editing, setEditing] = useState<ListedTeacher | 'new' | null>(null);
    const [removing, setRemoving] = useState<ListedTeacher | null>(null);
    const add = editable ? (
        <Button className="max-sm:w-full" onClick={() => setEditing('new')}>
            <Plus className="size-4" aria-hidden />
            Lehrperson erfassen
        </Button>
    ) : null;
    const columns = [
        { label: 'Name' },
        { label: 'Schulhaus' },
        { label: 'Abteilung', width: 'w-28' },
        { label: 'Verfügbarkeit' },
        { label: 'Kontakt' },
        { label: 'Einsatz', width: 'w-52' },
        { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
    ];
    const lines = teachers.map((teacher) => (
        <TableRow key={teacher.id}>
            <TableCell>{teacher.name}</TableCell>
            <TableCell>
                {teacher.house ? <HouseLabel name={teacher.house} /> : '–'}
            </TableCell>
            <TableCell>{teacher.divisions.join(', ') || '–'}</TableCell>
            <TableCell>{teacher.availability ?? '–'}</TableCell>
            <TableCell>
                {teacher.email}
                {teacher.phone ? (
                    <span className="block text-sm text-muted-foreground">
                        {teacher.phone}
                    </span>
                ) : null}
            </TableCell>
            <TableCell>
                {teacher.takes_first_class ? (
                    <StateBadge tone="gray" icon={<Ban />}>
                        Übernimmt 1. Klasse
                    </StateBadge>
                ) : (
                    <StateBadge tone="green" icon={<Check />}>
                        Wählbar
                    </StateBadge>
                )}
                {teacher.joins_location_talks ? (
                    <span className="mt-1 block text-sm text-muted-foreground">
                        Auch für Standortgespräche
                    </span>
                ) : null}
            </TableCell>
            <TableCell>
                {editable ? (
                    <ButtonRow
                        stack={false}
                        className={BUTTON_COLUMNS[classic ? 1 : 2]}
                    >
                        <Button
                            variant="outline"
                            aria-label={`${teacher.name} ändern`}
                            onClick={() => setEditing(teacher)}
                        >
                            Ändern
                        </Button>
                        <Button
                            variant="outline"
                            aria-label={`${teacher.name} entfernen`}
                            onClick={() => setRemoving(teacher)}
                        >
                            Entfernen
                        </Button>
                    </ButtonRow>
                ) : null}
            </TableCell>
        </TableRow>
    ));

    return (
        <>
            {classic ? (
                <ClassicTable
                    title={TITLE}
                    note={`${teachers.length} gemeldet`}
                    actions={add}
                    empty={EMPTY}
                    columns={columns}
                >
                    {lines}
                </ClassicTable>
            ) : (
                <TalkCard
                    title={TITLE}
                    id="lehrpersonen-titel"
                    note={NOTE}
                    actions={add}
                >
                    <Table scrollLabel={TITLE}>
                        <TableCaption className="sr-only">{TITLE}</TableCaption>
                        <TableHeader>
                            <TableRow>
                                {columns.map(({ label }) => (
                                    <TableHead key={label} scope="col">
                                        {label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {lines.length === 0 ? (
                                <TableEmpty colSpan={columns.length}>
                                    {EMPTY}
                                </TableEmpty>
                            ) : (
                                lines
                            )}
                        </TableBody>
                    </Table>
                </TalkCard>
            )}
            {editing !== null ? (
                <TeacherDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    roundId={roundId}
                    teacher={editing === 'new' ? null : editing}
                    houses={houses}
                    divisions={divisions}
                    allowedDomains={allowedDomains}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => (open ? null : setRemoving(null))}
                title="Lehrperson entfernen?"
                description={`${removing?.name ?? ''} steht danach nicht mehr zur Auswahl. Bereits geplante Gespräche bleiben unverändert.`}
                confirmLabel="Entfernen"
                onConfirm={() => {
                    if (removing) {
                        router.delete(
                            `/verwaltung/ze2-lehrpersonen/${removing.id}`,
                            {
                                data: { lock_version: removing.lock_version },
                                preserveScroll: true,
                            },
                        );
                    }
                    setRemoving(null);
                }}
            />
        </>
    );
}
