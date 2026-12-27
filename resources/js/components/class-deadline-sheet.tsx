import { useForm } from '@inertiajs/react';
import { Field, Input } from '@eduksx/ui';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import type { AccessClass, AccessRound } from '@/types/class-access';
import { formatDate } from '@/types/shared';

/** Frist der Klasse verlängern (H1, #21); leer = Frist der Einschulung. */
export function ClassDeadlineSheet({
    round,
    klass,
    open,
    onClose,
}: {
    round: AccessRound;
    klass: AccessClass;
    open: boolean;
    onClose: () => void;
}) {
    const form = useForm({
        deadline_extended_until: klass.deadline_extended_until ?? '',
    });

    return (
        <EditSheet
            open={open}
            onClose={onClose}
            title={`Frist der Klasse ${klass.name}`}
            description={`Frist ZE1 der Einschulung: ${formatDate(round.submission_due_on)}. Eine spätere Frist hebt die Sperre für diese Klasse auf.`}
            changed={form.isDirty}
            loading={form.processing}
            onSave={() =>
                form.post(`/verwaltung/klassen/${klass.id}/frist`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <SheetError
                errors={form.errors}
                fields={['deadline_extended_until']}
            />
            <Field
                label="Verlängert bis"
                hint={`Höchstens bis ${formatDate(round.links_valid_until_on)} (Gültigkeit der Links). Leer lassen für die Frist der Einschulung.`}
                error={form.errors.deadline_extended_until}
            >
                <Input
                    type="date"
                    max={round.links_valid_until_on}
                    value={form.data.deadline_extended_until}
                    onChange={(e) =>
                        form.setData('deadline_extended_until', e.target.value)
                    }
                />
            </Field>
        </EditSheet>
    );
}
