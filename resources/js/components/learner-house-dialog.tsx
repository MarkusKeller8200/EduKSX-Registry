import { useForm } from '@inertiajs/react';
import { Alert, Button, Dialog, Field, Input, NativeSelect } from '@eduksx/ui';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

export type HouseChoice = { id: string; name: string };

export type HousePeriod = {
    id: string;
    starts_on: string;
    school_house_name: string;
    class_name: string | null;
    /** nur für die Verwaltung geliefert (#805) */
    house_id?: string | null;
    lock_version?: number;
};

/**
 * Schulhaus einer Person ab einem Datum zuordnen oder korrigieren (#805). Nur die Schulverwaltung; die Seite zeigt den Knopf
 * nur ihr, der Server prüft es selbst. Je Öffnen neu aufbauen (`key`), damit die Felder den Stand der Seite zeigen.
 */
export function LearnerHouseDialog({
    base,
    houses,
    period,
    today,
    onClose,
}: {
    base: string;
    houses: HouseChoice[];
    /** null = neu zuordnen */
    period: HousePeriod | null;
    today: string;
    onClose: () => void;
}) {
    const initial = {
        house_id: period?.house_id ?? '',
        starts_on: period?.starts_on ?? today,
        lock_version: period?.lock_version ?? null,
    };
    const form = useForm(initial);
    const errors = form.errors as Record<string, string>;
    // ein archiviertes oder gelöschtes Schulhaus steht nicht zur Wahl, das bisherige bleibt aber sichtbar
    const current =
        period?.house_id && !houses.some((h) => h.id === period.house_id)
            ? { id: period.house_id, name: period.school_house_name }
            : null;
    const losesClass =
        period?.class_name != null && form.data.house_id !== period.house_id;

    const save = () => {
        const options = { onSuccess: onClose, preserveScroll: true };
        if (period === null) {
            form.post(`${base}/schulhaus`, options);
        } else {
            form.put(`${base}/schulhaus/${period.id}`, options);
        }
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={
                period === null ? 'Schulhaus zuordnen' : 'Schulhaus korrigieren'
            }
            description="Nur die Schulleitung dieses Schulhauses sieht danach die Person, auch ihre sonderpädagogischen Massnahmen."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={hasChanges(form.data, initial)}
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
                <Field label="Schulhaus" error={errors.house_id} required>
                    <NativeSelect
                        value={form.data.house_id}
                        onChange={(e) =>
                            form.setData('house_id', e.target.value)
                        }
                    >
                        <option value="">Bitte wählen</option>
                        {current ? (
                            <option value={current.id}>{current.name}</option>
                        ) : null}
                        {houses.map((house) => (
                            <option key={house.id} value={house.id}>
                                {house.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    label="Beginn"
                    error={errors.starts_on}
                    hint={
                        period === null
                            ? 'Ein früherer Eintrag endet am Tag davor.'
                            : undefined
                    }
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
                {losesClass ? (
                    <Alert variant="info">
                        Die Klasse {period?.class_name} gehört zum bisherigen
                        Schulhaus und wird aus diesem Eintrag entfernt.
                    </Alert>
                ) : null}
            </div>
        </Dialog>
    );
}
