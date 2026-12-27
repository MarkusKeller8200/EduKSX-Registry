import { useForm } from '@inertiajs/react';
import { Alert, Field, FieldRow, Input, NativeSelect } from '@eduksx/ui';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { useLoaded } from '@/hooks/use-loaded';
import type { AccessClass, AccessRound } from '@/types/class-access';

type Choice = {
    id: string;
    given_name: string;
    family_name: string;
    email: string;
};

const EMPTY = { given_name: '', family_name: '', email: '' };

/**
 * Klassenlehrperson direkt zuweisen (#633): eine schon erfasste wählen oder neu erfassen. Eine bekannte Adresse ordnet der
 * Server nur zu. Telefon und Notiz pflegt die Seite der Schulgemeinde.
 */
export function AssignTeacherSheet({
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
    const data = useLoaded<{ teachers: Choice[] }>(
        `/verwaltung/klassen/${klass.id}/lehrpersonen`,
    );
    const form = useForm({ ...EMPTY, class_ids: [klass.id], chosen: '' });
    const choices = data?.teachers ?? [];
    const known = form.data.chosen !== '';
    const set = (values: Partial<typeof EMPTY & { chosen: string }>) =>
        form.setData({ ...form.data, ...values });

    return (
        <EditSheet
            open={open}
            onClose={onClose}
            title={`Lehrperson für Klasse ${klass.name}`}
            description={`${klass.school}, ${round.name}`}
            changed={form.isDirty}
            loading={form.processing}
            onSave={() => {
                form.post(
                    `/verwaltung/schulen/${klass.municipality_id}/einschulungen/${round.id}/lehrpersonen`,
                    { preserveScroll: true, onSuccess: onClose },
                );
            }}
        >
            {data === null ? (
                <Alert variant="warning">
                    Die erfassten Lehrpersonen konnten nicht geladen werden. Neu
                    erfassen ist möglich; eine bekannte Adresse wird nur
                    zugeordnet.
                </Alert>
            ) : null}
            <SheetError
                errors={form.errors}
                fields={['given_name', 'family_name', 'email']}
            />
            {choices.length > 0 ? (
                <Field label="Lehrperson">
                    <NativeSelect
                        value={form.data.chosen}
                        onChange={(e) => {
                            const choice = choices.find(
                                (t) => t.id === e.target.value,
                            );
                            form.clearErrors();
                            set(
                                choice
                                    ? {
                                          chosen: choice.id,
                                          given_name: choice.given_name,
                                          family_name: choice.family_name,
                                          email: choice.email,
                                      }
                                    : { ...EMPTY, chosen: '' },
                            );
                        }}
                    >
                        <option value="">Neu erfassen</option>
                        {choices.map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.given_name} {t.family_name}, {t.email}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
            <FieldRow>
                <Field label="Vorname" error={form.errors.given_name} required>
                    <Input
                        maxLength={100}
                        disabled={known}
                        value={form.data.given_name}
                        onChange={(e) => set({ given_name: e.target.value })}
                    />
                </Field>
                <Field label="Name" error={form.errors.family_name} required>
                    <Input
                        maxLength={100}
                        disabled={known}
                        value={form.data.family_name}
                        onChange={(e) => set({ family_name: e.target.value })}
                    />
                </Field>
            </FieldRow>
            <Field
                label="E-Mail"
                hint="Dienstliche Adresse. Der Zugangslink geht erst mit «Link senden» hinaus."
                error={form.errors.email}
                required
            >
                <Input
                    type="email"
                    maxLength={254}
                    disabled={known}
                    value={form.data.email}
                    onChange={(e) => set({ email: e.target.value })}
                />
            </Field>
        </EditSheet>
    );
}
