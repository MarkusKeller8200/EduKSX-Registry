import { useForm } from '@inertiajs/react';
import { Field, Input, NativeSelect } from '@eduksx/ui';
import { EditSheet } from '@/components/edit-sheet';

export type TemplateLimits = { label: number; recipients: number };

/**
 * Eigene Korrespondenzvorlage anlegen, kopieren oder umbenennen (#640). Ohne `edit` wird angelegt; `sources` sind die
 * Briefe, deren Text als Ausgangspunkt dient.
 */
export function LetterTemplateSheet({
    onClose,
    edit,
    sources = [],
    source = '',
    max,
}: {
    onClose: () => void;
    edit?: { key: string; label: string; recipients: string };
    sources?: { key: string; label: string; recipients: string }[];
    /** vorgewählter Ausgangspunkt («Kopieren») */
    source?: string;
    max: TemplateLimits;
}) {
    const copied = sources.find((entry) => entry.key === source);
    const form = useForm({
        label:
            edit?.label ??
            (copied ? `${copied.label} (Kopie)`.slice(0, max.label) : ''),
        recipients: edit?.recipients ?? copied?.recipients ?? '',
        source,
    });
    const save = () => {
        const options = { preserveScroll: true, onSuccess: onClose };
        if (edit) {
            form.put(`/admin/mail/dokumente/${edit.key}/angaben`, options);
        } else {
            form.post('/admin/mail/dokumente', options);
        }
    };

    return (
        <EditSheet
            open
            onClose={onClose}
            title={edit ? 'Name und Empfänger' : 'Neue Vorlage'}
            description="Keine Namen von Personen eintragen."
            changed={edit ? form.isDirty : form.data.label.trim() !== ''}
            loading={form.processing}
            onSave={save}
        >
            <Field
                label="Name der Vorlage"
                error={form.errors.label}
                hint="Steht in der Übersicht, in der Fusszeile und im Dateinamen."
                required
            >
                <Input
                    value={form.data.label}
                    maxLength={max.label}
                    onChange={(e) => form.setData('label', e.target.value)}
                />
            </Field>
            <Field
                label="Geht an"
                error={form.errors.recipients}
                hint="Nur zur Übersicht, z. B. «Lehrpersonen der 6. Klassen»."
            >
                <Input
                    value={form.data.recipients}
                    maxLength={max.recipients}
                    onChange={(e) => form.setData('recipients', e.target.value)}
                />
            </Field>
            {edit ? null : (
                <Field label="Beginnen mit" error={form.errors.source}>
                    <NativeSelect
                        value={form.data.source}
                        onChange={(e) => form.setData('source', e.target.value)}
                    >
                        <option value="">Leere Vorlage</option>
                        {sources.map((entry) => (
                            <option key={entry.key} value={entry.key}>
                                Text von «{entry.label}»
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            )}
        </EditSheet>
    );
}
