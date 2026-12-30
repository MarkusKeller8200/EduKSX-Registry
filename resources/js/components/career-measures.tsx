import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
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
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageSection, TablePanel } from '@/components/page-layout';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

export type CareerMeasure = {
    id: string;
    measure_type: string;
    type_label: string;
    detail: string | null;
    starts_on: string;
    ends_on: string | null;
    lock_version: number;
};

export type CareerMeasuresProps = {
    items: CareerMeasure[];
    types: { value: string; label: string }[];
};

type MeasureForm = {
    measure_type: string;
    detail: string;
    starts_on: string;
    ends_on: string;
    lock_version: number | '';
};

/**
 * Sonderpädagogische Massnahmen einer Person in der Schullaufbahn (#83). Wird nur gezeigt, wenn der Server die Daten
 * liefert (Recht career_measures.read: Schulleitung, SHP); jede Anzeige wird protokolliert.
 */
export function CareerMeasures({
    base,
    measures,
    canWrite,
    today,
    number,
}: {
    base: string;
    measures: CareerMeasuresProps;
    canWrite: boolean;
    today: string;
    /** Nummer des Abschnitts auf der Seite, nur in «Klassisch» */
    number?: number;
}) {
    // null = geschlossen, '' = neue Massnahme, sonst ID
    const [editing, setEditing] = useState<string | null>(null);
    const [deleting, setDeleting] = useState<CareerMeasure | null>(null);
    const form = useForm<MeasureForm>({
        measure_type: measures.types[0]?.value ?? '',
        detail: '',
        starts_on: today,
        ends_on: '',
        lock_version: '',
    });
    const errors = form.errors as Record<string, string>;

    const openNew = () => {
        form.clearErrors();
        form.setData({
            measure_type: measures.types[0]?.value ?? '',
            detail: '',
            starts_on: today,
            ends_on: '',
            lock_version: '',
        });
        setEditing('');
    };
    const openEdit = (m: CareerMeasure) => {
        form.clearErrors();
        form.setData({
            measure_type: m.measure_type,
            detail: m.detail ?? '',
            starts_on: m.starts_on,
            ends_on: m.ends_on ?? '',
            lock_version: m.lock_version,
        });
        setEditing(m.id);
    };
    // Neu: Art und Beginn sind vorbelegt, damit ist schon ein gültiger Eintrag da
    const edited = measures.items.find((m) => m.id === editing);
    const unsaved =
        edited === undefined ||
        hasChanges(form.data, {
            measure_type: edited.measure_type,
            detail: edited.detail,
            starts_on: edited.starts_on,
            ends_on: edited.ends_on,
        });
    const save = () => {
        const options = {
            onSuccess: () => setEditing(null),
            preserveScroll: true,
        };
        if (editing === '') {
            form.post(`${base}/massnahmen`, options);
        } else if (editing) {
            form.put(`${base}/massnahmen/${editing}`, options);
        }
    };

    return (
        <PageSection
            number={number}
            id="massnahmen"
            title="Sonderpädagogische Massnahmen"
            description={
                <>
                    <p>
                        Nur für Schulleitung und Schulische Heilpädagogik
                        sichtbar. Jede Ansicht wird protokolliert.
                    </p>
                    {canWrite ? (
                        <Button
                            variant="outline"
                            onClick={openNew}
                            className="self-start"
                        >
                            Massnahme erfassen
                        </Button>
                    ) : null}
                </>
            }
            panel={false}
        >
            <TablePanel>
                <Table scrollLabel="Sonderpädagogische Massnahmen">
                    <TableCaption>Massnahmen mit Zeitraum</TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Massnahme</TableHead>
                            <TableHead>Beschreibung</TableHead>
                            <TableHead>Beginn</TableHead>
                            <TableHead>Ende</TableHead>
                            {canWrite ? (
                                <TableHead>
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            ) : null}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {measures.items.length === 0 ? (
                            <TableEmpty colSpan={5}>
                                Keine Massnahmen erfasst.
                            </TableEmpty>
                        ) : (
                            measures.items.map((m) => (
                                <TableRow key={m.id}>
                                    <TableCell>{m.type_label}</TableCell>
                                    <TableCell className="whitespace-pre-line">
                                        {m.detail ?? '–'}
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(m.starts_on)}
                                    </TableCell>
                                    <TableCell>
                                        {m.ends_on
                                            ? formatDate(m.ends_on)
                                            : 'laufend'}
                                    </TableCell>
                                    {canWrite ? (
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    variant="outline"
                                                    onClick={() => openEdit(m)}
                                                    aria-label={`${m.type_label} ab ${formatDate(m.starts_on)} bearbeiten`}
                                                >
                                                    Bearbeiten
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    onClick={() =>
                                                        setDeleting(m)
                                                    }
                                                    aria-label={`${m.type_label} ab ${formatDate(m.starts_on)} löschen`}
                                                >
                                                    Löschen
                                                </Button>
                                            </div>
                                        </TableCell>
                                    ) : null}
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
            <Dialog
                open={editing !== null}
                onOpenChange={(value) => (value ? null : setEditing(null))}
                title={
                    editing === ''
                        ? 'Massnahme erfassen'
                        : 'Massnahme bearbeiten'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={unsaved}
                            onClick={save}
                            loading={form.processing}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {errors.lock_version ? (
                        <Alert variant="destructive" announce>
                            {errors.lock_version}
                        </Alert>
                    ) : null}
                    <Field
                        label="Massnahme"
                        error={form.errors.measure_type}
                        required
                    >
                        <NativeSelect
                            value={form.data.measure_type}
                            onChange={(e) =>
                                form.setData('measure_type', e.target.value)
                            }
                        >
                            {measures.types.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="Beschreibung"
                        hint="Höchstens 500 Zeichen. Nur, was für die Schullaufbahn nötig ist."
                        error={form.errors.detail}
                    >
                        <Textarea
                            maxLength={500}
                            value={form.data.detail}
                            onChange={(e) =>
                                form.setData('detail', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Beginn"
                        error={form.errors.starts_on}
                        required
                    >
                        <Input
                            type="date"
                            value={form.data.starts_on}
                            onChange={(e) =>
                                form.setData('starts_on', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Ende"
                        hint="Leer lassen, solange die Massnahme läuft."
                        error={form.errors.ends_on}
                    >
                        <Input
                            type="date"
                            value={form.data.ends_on}
                            onChange={(e) =>
                                form.setData('ends_on', e.target.value)
                            }
                        />
                    </Field>
                </div>
            </Dialog>
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(value) => (value ? null : setDeleting(null))}
                title="Massnahme löschen?"
                description="Die Löschung wird protokolliert, die Werte nicht."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    const m = deleting;
                    setDeleting(null);
                    if (m) {
                        router.delete(`${base}/massnahmen/${m.id}`, {
                            data: { lock_version: m.lock_version },
                            preserveScroll: true,
                        });
                    }
                }}
            />
        </PageSection>
    );
}
