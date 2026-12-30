import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    DatePicker,
    Field,
    FieldError,
    Input,
    Textarea,
} from '@eduksx/ui';
import { Plus, Trash2 } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { InputWindow } from '@/components/input-window';
import { SaveButton } from '@/components/save-button';
import type { LegalContent, LegalVersion } from '@/types/legal-bases';
import { formatDate } from '@/types/shared';

export const LEGAL_URL = '/verwaltung/rechtsgrundlagen';

/** Wortlaut, wie er unten auf Seite 2 der Zuteilungsentscheide steht */
export function LegalText({ content }: { content: LegalContent }) {
    return (
        <div className="flex max-w-prose flex-col gap-4 text-sm">
            {content.laws.map((law) => (
                <section key={law.heading} className="flex flex-col gap-1.5">
                    <h3 className="font-semibold">{law.heading}</h3>
                    {law.paragraphs.map((paragraph) => (
                        <p key={paragraph}>{paragraph}</p>
                    ))}
                </section>
            ))}
            <dl className="grid gap-x-4 gap-y-1 border-t border-border pt-3 sm:grid-cols-[max-content_1fr] [&_dd]:wrap-anywhere [&_dt]:text-muted-foreground">
                {(
                    [
                        ['Ergänzend', content.supplement],
                        ['Gesetzessammlung', content.collection],
                        ['Vorlagen', content.vsa_templates],
                        ['Formular', content.form_version],
                    ] as const
                ).map(([label, value]) =>
                    value === '' ? null : (
                        <div key={label} className="contents">
                            <dt>{label}</dt>
                            <dd>{value}</dd>
                        </div>
                    ),
                )}
            </dl>
        </div>
    );
}

export function LegalTextWindow({
    title,
    checkedOn,
    content,
    onClose,
}: {
    title: string;
    checkedOn: string;
    content: LegalContent;
    onClose: () => void;
}) {
    return (
        <InputWindow
            open
            onOpenChange={(open) => (open ? undefined : onClose())}
            title={title}
            description={`Fachlich geprüft am ${formatDate(checkedOn)}`}
            footer={
                <Button variant="outline" onClick={onClose}>
                    Schliessen
                </Button>
            }
        >
            <LegalText content={content} />
        </InputWindow>
    );
}

/** Freigabe für eine Einschulung mit Gültigkeitsdatum und fachlicher Bestätigung */
export function LegalReleaseWindow({
    round,
    version,
    today,
    onClose,
}: {
    round: { id: string; school_year: string };
    version: LegalVersion;
    today: string;
    onClose: () => void;
}) {
    const [from, setFrom] = useState(today);
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const general = Object.entries(errors).find(
        ([key]) => key !== 'valid_from',
    )?.[1];

    return (
        <InputWindow
            open
            onOpenChange={(open) => (open || busy ? undefined : onClose())}
            title={`Für ${round.school_year} freigeben`}
            description={version.label}
            footer={
                <>
                    <Button variant="outline" onClick={onClose} disabled={busy}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={busy}
                        disabled={!confirm || from === ''}
                        onClick={() =>
                            router.post(
                                `${LEGAL_URL}/einschulungen/${round.id}/freigeben`,
                                {
                                    source: version.source,
                                    key: version.key,
                                    lock_version: version.lock_version,
                                    valid_from: from,
                                    confirm,
                                },
                                {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                    onSuccess: onClose,
                                    onError: setErrors,
                                },
                            )
                        }
                    >
                        Freigeben
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-5">
                <Field
                    label="Gilt ab"
                    hint="Heute oder ein späterer Tag"
                    error={errors.valid_from}
                >
                    <DatePicker
                        value={from || null}
                        min={today}
                        onChange={(value) => setFrom(value ?? '')}
                    />
                </Field>
                <Alert variant="info">
                    Bereits gedruckte oder unterschriebene Zuteilungsentscheide
                    behalten ihre bisherige Fassung. Erst wenn sich ihre Angaben
                    ändern, erhalten sie die neue.
                </Alert>
                <Checkbox
                    label="Ich habe den Wortlaut fachlich geprüft."
                    checked={confirm}
                    onChange={(event) => setConfirm(event.target.checked)}
                />
                {general ? (
                    <div role="alert">
                        <FieldError>{general}</FieldError>
                    </div>
                ) : null}
            </div>
        </InputWindow>
    );
}

const MAX_LAWS = 4;
const EMPTY_LAW = { heading: '', text: '' };

/** Eigene Fassung anlegen (`from` als Vorlage) oder ändern */
export function LegalVersionWindow({
    version,
    from,
    today,
    onClose,
}: {
    version: LegalVersion | null;
    from: LegalVersion | null;
    today: string;
    onClose: () => void;
}) {
    const base = version ?? from;
    const [removing, setRemoving] = useState(false);
    const form = useForm({
        label: version?.label ?? '',
        // Kopie: Der Tag der eigenen Prüfung wird nie übernommen
        checked_on: version?.checked_on ?? '',
        laws: base
            ? base.content.laws.map((law) => ({
                  heading: law.heading,
                  text: law.paragraphs.join('\n'),
              }))
            : [EMPTY_LAW],
        supplement: base?.content.supplement ?? '',
        collection: base?.content.collection ?? '',
        vsa_templates: base?.content.vsa_templates ?? '',
        form_version: base?.content.form_version ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const lawError = (index: number) =>
        Object.entries(errors).find(([key]) =>
            key.startsWith(`laws.${index}.paragraphs`),
        )?.[1];
    const setLaw = (
        index: number,
        change: Partial<{ heading: string; text: string }>,
    ) =>
        form.setData(
            'laws',
            form.data.laws.map((law, i) =>
                i === index ? { ...law, ...change } : law,
            ),
        );
    const save = () => {
        form.transform((data) => ({
            ...data,
            lock_version: version?.lock_version ?? null,
            laws: data.laws.map((law) => ({
                heading: law.heading,
                paragraphs: law.text
                    .split('\n')
                    .map((line) => line.trim())
                    .filter((line) => line !== ''),
            })),
        }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (version) {
            form.put(`${LEGAL_URL}/fassungen/${version.key}`, options);
        } else {
            form.post(`${LEGAL_URL}/fassungen`, options);
        }
    };

    return (
        <InputWindow
            open
            size="lg"
            onOpenChange={(open) =>
                open || form.processing ? undefined : onClose()
            }
            title={
                version ? 'Eigene Fassung bearbeiten' : 'Eigene Fassung anlegen'
            }
            description="Sie gilt erst, wenn sie für eine Einschulung freigegeben ist."
            footer={
                <>
                    {version ? (
                        <Button
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setRemoving(true)}
                        >
                            <Trash2 className="size-4" aria-hidden />
                            Löschen
                        </Button>
                    ) : null}
                    <Button
                        variant="outline"
                        onClick={onClose}
                        disabled={form.processing}
                    >
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={save}
                    />
                </>
            }
        >
            <div className="flex flex-col gap-5">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Name"
                        required
                        hint="Steht nicht auf dem Formular, keine Namen von Personen."
                        error={errors.label}
                    >
                        <Input
                            value={form.data.label}
                            maxLength={120}
                            onChange={(e) =>
                                form.setData('label', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Fachlich geprüft am"
                        required
                        hint="Dieser Tag steht auf dem Formular."
                        error={errors.checked_on}
                    >
                        <DatePicker
                            value={form.data.checked_on || null}
                            max={today}
                            onChange={(value) =>
                                form.setData('checked_on', value ?? '')
                            }
                        />
                    </Field>
                </div>
                {form.data.laws.map((law, index) => (
                    <fieldset
                        // Reihenfolge ist fest, Einträge haben keine eigene Kennung
                        key={index}
                        className="flex flex-col gap-3 rounded-lg border border-border p-4"
                    >
                        <legend className="px-1 font-semibold">
                            {`Erlass ${index + 1}`}
                        </legend>
                        <Field
                            label="Erlass, LS-Nummer und Paragraf"
                            required
                            error={errors[`laws.${index}.heading`]}
                        >
                            <Input
                                value={law.heading}
                                maxLength={200}
                                onChange={(e) =>
                                    setLaw(index, { heading: e.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label="Wortlaut"
                            required
                            hint="Je Absatz eine Zeile, mit der Absatznummer am Anfang, zum Beispiel «3 Kann auch so …». Keine Namen von Personen."
                            error={lawError(index)}
                        >
                            <Textarea
                                rows={7}
                                value={law.text}
                                onChange={(e) =>
                                    setLaw(index, { text: e.target.value })
                                }
                            />
                        </Field>
                        {form.data.laws.length > 1 ? (
                            <Button
                                variant="outline"
                                size="sm"
                                className="self-start"
                                onClick={() =>
                                    form.setData(
                                        'laws',
                                        form.data.laws.filter(
                                            (_, i) => i !== index,
                                        ),
                                    )
                                }
                            >
                                <Trash2 className="size-4" aria-hidden />
                                Erlass entfernen
                                <span className="sr-only">{`: Erlass ${index + 1}`}</span>
                            </Button>
                        ) : null}
                    </fieldset>
                ))}
                {errors.laws ? (
                    <div role="alert">
                        <FieldError>{errors.laws}</FieldError>
                    </div>
                ) : null}
                {form.data.laws.length < MAX_LAWS ? (
                    <Button
                        variant="outline"
                        className="self-start"
                        onClick={() =>
                            form.setData('laws', [...form.data.laws, EMPTY_LAW])
                        }
                    >
                        <Plus className="size-4" aria-hidden />
                        Erlass hinzufügen
                    </Button>
                ) : null}
                <div className="grid gap-4 sm:grid-cols-2">
                    {(
                        [
                            [
                                'collection',
                                'Nachträge der Gesetzessammlung',
                                true,
                            ],
                            ['supplement', 'Ergänzende Paragrafen', false],
                            [
                                'vsa_templates',
                                'Vorlagen des Volksschulamts',
                                false,
                            ],
                            ['form_version', 'Fassung des Formulars', false],
                        ] as const
                    ).map(([key, label, required]) => (
                        <Field
                            key={key}
                            label={label}
                            required={required}
                            hint={
                                key === 'form_version'
                                    ? 'Nur als Vermerk hier, nicht auf dem Blatt'
                                    : key === 'vsa_templates'
                                      ? 'Mit Ausgabe, zum Beispiel Frühjahr 2017'
                                      : undefined
                            }
                            error={errors[key]}
                        >
                            <Input
                                value={form.data[key]}
                                maxLength={key === 'form_version' ? 60 : 200}
                                onChange={(e) =>
                                    form.setData(key, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                </div>
            </div>
            {version ? (
                <AlertDialog
                    open={removing}
                    onOpenChange={setRemoving}
                    title="Eigene Fassung löschen?"
                    description={`«${version.label}» wird gelöscht. Freigaben mit diesem Wortlaut bleiben bestehen.`}
                    confirmLabel="Löschen"
                    tone="destructive"
                    onConfirm={() =>
                        router.delete(`${LEGAL_URL}/fassungen/${version.key}`, {
                            preserveScroll: true,
                            onSuccess: onClose,
                        })
                    }
                />
            ) : null}
        </InputWindow>
    );
}
