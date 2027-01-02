import { Head, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Field,
    Input,
    NativeSelect,
    Textarea,
    buttonClasses,
} from '@eduksx/ui';
import { StepUpAlert } from '@/components/mail-step-up';
import { PageBand, PageSection } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { TextLink } from '@/components/text-link';
import AdministrationLayout from '@/layouts/administration-layout';
import { afterSave } from '@/lib/after-save';

type CheckField = {
    key: string;
    section: string;
    label: string;
    hint: string;
    type: 'text' | 'lines' | 'function' | 'capture';
    max: number;
    options: { value: string; label: string }[];
};

const BASE = '/admin/vorabkontrolle';

const DESCRIPTIONS: Record<string, string> = {
    functions:
        'Wählen Sie nur, was die Schule wirklich nutzt. Jede spätere Änderung verlangt eine neue Bestätigung des Ergebnisses und der Auflagen.',
    data: 'Besondere Personendaten brauchen eine Aufgabe und eine gesetzliche Grundlage. Die Begründungen sind Vorschläge. Was Sie weglassen, darf auch in keiner Importliste stehen.',
    rules: 'So steht die Regel im Dokument. Schreiben Sie ganze Sätze oder Stichworte, ohne Namen.',
    security: 'Diese Angaben liefert die Firma, welche die Registry betreibt.',
};

/**
 * Administration › Vorabkontrolle (#1070): Angaben zur Datenschutz-Folgenabschätzung. Das Dokument entsteht aus der Dokumentvorlage
 * «Vorabkontrolle»; fehlt etwas, trägt es «Entwurf».
 */
export default function PriorCheck({
    sections,
    fields,
    values,
    lock_version: lockVersion,
    known,
    problems,
    saved,
    confirmed,
    step_up_fresh: fresh,
    step_up_url: stepUpUrl,
}: {
    sections: Record<string, string>;
    fields: CheckField[];
    values: Record<string, string>;
    lock_version: number;
    known: { label: string; value: string }[];
    problems: { missing: string[]; open: string[] };
    saved: boolean;
    confirmed: boolean;
    step_up_fresh: boolean;
    step_up_url: string;
}) {
    const form = useForm({ details: values, lock_version: lockVersion });
    const errors = form.errors as Record<string, string | undefined>;
    const count = problems.missing.length + problems.open.length;
    const set = (key: string, value: string) =>
        form.setData('details', { ...form.data.details, [key]: value });
    const scopeChanged = fields.some(
        (field) =>
            field.options.length > 0 &&
            form.data.details[field.key] !== values[field.key],
    );

    return (
        <AdministrationLayout>
            <Head title="Administration – Vorabkontrolle" />
            <PageBand
                title="Vorabkontrolle"
                badges={
                    count === 0 && saved ? (
                        <Badge variant="success">Vollständig</Badge>
                    ) : (
                        <Badge variant="warning">Entwurf</Badge>
                    )
                }
                actions={
                    <>
                        <a
                            href={`${BASE}/vorabkontrolle.pdf?vorschau=1`}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-32',
                            })}
                        >
                            Vorschau
                            <span className="sr-only">
                                {' '}
                                (PDF, öffnet in einem neuen Tab)
                            </span>
                        </a>
                        <a
                            href={`${BASE}/vorabkontrolle.pdf`}
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-32',
                            })}
                        >
                            PDF laden
                        </a>
                        <a
                            href={`${BASE}/vorabkontrolle.docx`}
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-32',
                            })}
                        >
                            Word laden
                        </a>
                        <SaveButton
                            form="vorabkontrolle"
                            className="min-w-32"
                            changed={form.isDirty || !saved}
                            loading={form.processing}
                            disabled={!fresh}
                        />
                    </>
                }
            >
                Datenschutz-Folgenabschätzung für die Datenschutzbeauftragte.
                Den Text ändern Sie unter{' '}
                <TextLink href="/admin/mail/dokumente/vorabkontrolle">
                    Dokumente
                </TextLink>
                .
            </PageBand>
            {fresh ? null : <StepUpAlert url={stepUpUrl} />}
            {errors.check ? (
                <Alert variant="destructive" announce>
                    {errors.check}
                </Alert>
            ) : null}
            {confirmed && scopeChanged ? (
                <Alert variant="warning" title="Sperrt die Registry" announce>
                    Sie ändern eine genutzte Funktion oder eine erfasste Angabe.
                    Nach dem Speichern gelten die Bestätigungen zu Ergebnis und
                    Auflagen nicht mehr. Angaben zu Lernenden und Eltern sind
                    gesperrt, bis beide neu festgehalten sind.
                </Alert>
            ) : form.isDirty ? (
                <Alert variant="info">
                    Vorschau, PDF und Word zeigen den gespeicherten Stand.
                    Speichern Sie zuerst Ihre Änderungen.
                </Alert>
            ) : null}
            {count > 0 ? (
                <Alert
                    variant="warning"
                    title={
                        count === 1
                            ? 'Eine Angabe fehlt'
                            : `${count} Angaben fehlen`
                    }
                >
                    <p>Bis dahin trägt das Dokument den Vermerk «Entwurf».</p>
                    <details className="mt-1">
                        <summary className="cursor-pointer underline">
                            Fehlende Angaben zeigen
                        </summary>
                        <ul className="mt-1 list-disc pl-5">
                            {[...problems.missing, ...problems.open].map(
                                (text) => (
                                    <li key={text}>{text}</li>
                                ),
                            )}
                        </ul>
                    </details>
                </Alert>
            ) : null}
            <form
                id="vorabkontrolle"
                noValidate
                className="contents"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(BASE, {
                        preserveScroll: true,
                        onSuccess: afterSave(
                            form,
                            (props) => props.lock_version as number,
                        ),
                    });
                }}
            >
                {Object.keys(sections).map((section, index) => (
                    <PageSection
                        key={section}
                        number={index + 1}
                        title={sections[section]}
                        description={
                            section === 'project' ? (
                                <dl className="flex flex-col gap-1">
                                    {known.map((item) => (
                                        <div key={item.label}>
                                            <dt className="inline font-medium">
                                                {item.label}:
                                            </dt>{' '}
                                            <dd className="inline">
                                                {item.value ||
                                                    'noch nicht erfasst'}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            ) : (
                                DESCRIPTIONS[section]
                            )
                        }
                    >
                        {fields
                            .filter(
                                (field) =>
                                    field.section === section &&
                                    // weggelassen: keine Begründung nötig
                                    !(
                                        field.key.startsWith('vk_g_') &&
                                        form.data.details[
                                            field.key.replace('vk_g_', 'vk_d_')
                                        ] === 'omit'
                                    ),
                            )
                            .map((field) => (
                                <div
                                    key={field.key}
                                    className={
                                        field.type === 'lines'
                                            ? 'sm:col-span-2'
                                            : field.type === 'capture'
                                              ? 'sm:col-start-1 sm:self-end'
                                              : 'sm:self-end'
                                    }
                                >
                                    <Field
                                        label={field.label}
                                        hint={field.hint || undefined}
                                        error={errors[`details.${field.key}`]}
                                    >
                                        {field.options.length > 0 ? (
                                            <NativeSelect
                                                value={
                                                    form.data.details[field.key]
                                                }
                                                disabled={!fresh}
                                                onChange={(e) =>
                                                    set(
                                                        field.key,
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Bitte wählen
                                                </option>
                                                {field.options.map((option) => (
                                                    <option
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        ) : field.type === 'lines' ? (
                                            <Textarea
                                                rows={3}
                                                value={
                                                    form.data.details[field.key]
                                                }
                                                maxLength={field.max}
                                                disabled={!fresh}
                                                onChange={(e) =>
                                                    set(
                                                        field.key,
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        ) : (
                                            <Input
                                                value={
                                                    form.data.details[field.key]
                                                }
                                                maxLength={field.max}
                                                disabled={!fresh}
                                                onChange={(e) =>
                                                    set(
                                                        field.key,
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        )}
                                    </Field>
                                </div>
                            ))}
                    </PageSection>
                ))}
            </form>
        </AdministrationLayout>
    );
}
