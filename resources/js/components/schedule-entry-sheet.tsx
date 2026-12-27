import { useForm } from '@inertiajs/react';
import { Field, Input } from '@eduksx/ui';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import {
    fieldsOf,
    isRequired,
    orderRule,
    rangeLabel,
} from '@/lib/schedule-dates';
import { hasChanges } from '@/lib/form-changes';

type EntryForm = {
    dates: Record<string, string>;
    notes: Record<string, string>;
    lock_version: number;
};

/**
 * Ein einzelner Termin des Terminplans mit internem Hinweis (#619); ein Zeitraum mit «von» und «bis». Entsteht beim Öffnen
 * neu (`key`), darum genügen die Werte des geladenen Stands als Vorgabe.
 */
export function ScheduleEntrySheet({
    roundId,
    lockVersion,
    entryKey,
    dates,
    notes,
    open,
    onClose,
}: {
    roundId: string;
    lockVersion: number;
    entryKey: string;
    /** alle Termine und Fristen der Einschulung */
    dates: Record<string, string | null>;
    notes: Record<string, string>;
    open: boolean;
    onClose: () => void;
}) {
    const fields = fieldsOf(entryKey);
    const pick = (values: Record<string, string | null>) =>
        Object.fromEntries(fields.map((f) => [f.key, values[f.key] ?? '']));
    const stored = { dates: pick(dates), notes: pick(notes) };
    const form = useForm<EntryForm>({ ...stored, lock_version: lockVersion });
    // Meldungen des Servers heissen «dates.<Feld>» und «notes.<Feld>»
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <EditSheet
            open={open}
            onClose={onClose}
            title={rangeLabel(entryKey) ?? fields[0].label}
            description={orderRule(entryKey)}
            changed={hasChanges(form.data, stored)}
            loading={form.processing}
            onSave={() =>
                form.patch(`/verwaltung/einschulungen/${roundId}/terminplan`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <SheetError
                errors={errors}
                fields={fields.flatMap((f) => [
                    `dates.${f.key}`,
                    `notes.${f.key}`,
                ])}
            />
            {fields.map((field) => (
                <div key={field.key} className="flex flex-col gap-3">
                    <Field
                        label={fields.length === 1 ? 'Datum' : field.label}
                        hint={field.hint}
                        required={isRequired(field.key)}
                        error={errors[`dates.${field.key}`]}
                    >
                        <Input
                            type="date"
                            value={form.data.dates[field.key]}
                            onChange={(e) =>
                                form.setData('dates', {
                                    ...form.data.dates,
                                    [field.key]: e.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field
                        label={
                            fields.length === 1
                                ? 'Interner Hinweis'
                                : `Interner Hinweis: ${field.label}`
                        }
                        hint="Nur für Personen, die Einschulungen bearbeiten dürfen. Keine Namen und keine Angaben zu Personen, auch nicht zu Eltern, Mitarbeitenden oder Gesundheit."
                        error={errors[`notes.${field.key}`]}
                    >
                        <Input
                            maxLength={200}
                            value={form.data.notes[field.key]}
                            onChange={(e) =>
                                form.setData('notes', {
                                    ...form.data.notes,
                                    [field.key]: e.target.value,
                                })
                            }
                        />
                    </Field>
                </div>
            ))}
        </EditSheet>
    );
}
