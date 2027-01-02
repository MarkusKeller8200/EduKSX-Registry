import { useForm } from '@inertiajs/react';
import { Alert, Field, NativeSelect } from '@eduksx/ui';
import { Pencil } from '@eduksx/ui/lucide';
import { TextButton } from '@eduksx/ui/experimental';
import { useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { getJson } from '@/lib/post-json';
import { ensureStepUp } from '@/lib/step-up';

export type IdentOrganizationState = {
    state: 'none' | 'own' | 'chosen';
    /** Abruf der Liste eingerichtet */
    available: boolean;
};

type Answer = {
    organizations?: { id: string; name: string }[];
    current?: string | null;
    error?: string;
};

const STATES: Record<IdentOrganizationState['state'], string> = {
    none: 'Nicht gewählt. Zugänge über EduKSX-Ident gelten höchstens 90 Tage.',
    own: 'Eigene Organisation. Ein Zugang endet, sobald die Person austritt.',
    chosen: 'Gewählt. Ein Zugang endet, sobald die Person bei der Schulgemeinde austritt.',
};

const KEEP = 'keep';

/**
 * Organisation der Schulgemeinde in EduKSX-Ident (#1045): nur aus der Liste von Ident, erst beim Öffnen abgerufen und nirgends
 * gespeichert. Ein Ausfall steht getrennt von «nicht in der Liste»; die bisherige Wahl bleibt dann.
 */
export function IdentOrganizationCard({
    base,
    lockVersion,
    organization,
    archived,
}: {
    base: string;
    lockVersion: number;
    organization: IdentOrganizationState;
    archived: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [answer, setAnswer] = useState<Answer | null>(null);
    // ohne Abruf der Liste steht die bisherige Wahl als «unverändert» da
    const saved = organization.state === 'chosen' ? KEEP : organization.state;
    const form = useForm({ value: saved });
    form.transform(({ value }) => ({
        choice: value === 'none' || value === 'own' ? value : 'listed',
        organization: value === 'none' || value === 'own' ? null : value,
        lock_version: lockVersion,
    }));
    const errors: Record<string, string | undefined> = form.errors;

    const start = () => {
        form.clearErrors();
        form.setData('value', saved);
        setAnswer(organization.available ? null : {});
        setOpen(true);
        if (organization.available) {
            void getJson<Answer>(`${base}/ident-organisationen`).then(
                (result) =>
                    setAnswer(
                        result ?? {
                            error: 'Die Registry hat nicht geantwortet',
                        },
                    ),
            );
        }
    };
    const save = async () => {
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        form.put(`${base}/ident-organisation`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };
    const current = answer?.organizations?.find((o) => o.id === answer.current);

    return (
        <section
            aria-labelledby="ident-organisation-titel"
            className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2
                    id="ident-organisation-titel"
                    className="text-xl font-semibold"
                >
                    Organisation in EduKSX-Ident
                </h2>
                <TextButton
                    icon={<Pencil />}
                    disabled={archived}
                    aria-label="Organisation in EduKSX-Ident wählen"
                    onClick={start}
                >
                    Wählen
                </TextButton>
            </div>
            <p>{STATES[organization.state]}</p>
            <EditSheet
                open={open}
                onClose={() => setOpen(false)}
                title="Organisation in EduKSX-Ident wählen"
                description="Tritt eine Person bei dieser Organisation aus, endet ihr Zugang im Übertritt von selbst. Die Wahl gilt für neue Zugänge."
                changed={form.data.value !== saved}
                loading={form.processing}
                onSave={() => {
                    if (form.data.value === saved) {
                        setOpen(false);
                    } else {
                        void save();
                    }
                }}
            >
                {answer === null ? (
                    <p role="status">Liste wird geladen …</p>
                ) : null}
                {answer?.error !== undefined ? (
                    <Alert variant="warning" announce>
                        Die Liste liess sich nicht abrufen: {answer.error}. Die
                        bisherige Wahl bleibt. Bitte später erneut versuchen.
                    </Alert>
                ) : null}
                {organization.available ? null : (
                    <Alert variant="info">
                        Der Abruf der Liste ist noch nicht eingerichtet. Wählbar
                        ist nur die eigene Organisation.
                    </Alert>
                )}
                <Field
                    label="Organisation"
                    error={errors.organization}
                    hint="Steht die Schulgemeinde nicht in der Liste, hat sie der Aufnahme nicht zugestimmt oder nutzt EduKSX-Ident nicht. Dann bleibt «Nicht gewählt»."
                >
                    <NativeSelect
                        value={form.data.value}
                        disabled={answer === null}
                        onChange={(e) => form.setData('value', e.target.value)}
                    >
                        <option value="none">Nicht gewählt</option>
                        <option value="own">
                            Eigene Organisation (gleiche Schulgemeinde)
                        </option>
                        {organization.state === 'chosen' ? (
                            <option value={KEEP}>
                                {current === undefined
                                    ? 'Bisherige Wahl behalten'
                                    : `${current.name} (bisher)`}
                            </option>
                        ) : null}
                        {(answer?.organizations ?? [])
                            .filter((o) => o.id !== answer?.current)
                            .map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                    </NativeSelect>
                </Field>
                <SheetError
                    errors={errors}
                    fields={['organization', 'value']}
                />
            </EditSheet>
        </section>
    );
}
