import { Head, useForm } from '@inertiajs/react';
import { Alert, Badge, Button, Field, Input, Textarea } from '@eduksx/ui';
import { useMemo, useRef, useState } from 'react';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

type Placeholder = {
    /** Name ohne Klammern, z. B. «klasse» */
    name: string;
    label: string;
    /** Beispielwert für die Vorschau (nie echte Personendaten) */
    example: string;
    /** Pflicht: Registry setzt ihn immer ein; fehlt er im Text, folgt er am Schluss */
    required?: boolean;
    /** nur im Text erlaubt, nicht im Betreff (z. B. Links) */
    bodyOnly?: boolean;
};

type Template = {
    key: string;
    label: string;
    group: string;
    recipients: string;
    /** wann die Mail verschickt wird */
    trigger: string;
    variant: { key: string; label: string } | null;
    variants: { key: string; label: string }[];
    subject: string;
    body: string;
    default_subject: string;
    default_body: string;
    customized: boolean;
    max_subject: number;
    max_body: number;
    sender: string;
};

const TOKEN = /\{([a-z_]+)\}/g;

/** Platzhalter durch Beispielwerte ersetzen; fehlende Pflicht-Platzhalter folgen am Schluss (wie beim Versand). */
function render(
    text: string,
    placeholders: Placeholder[],
    appendRequired: boolean,
): string {
    const byName = new Map(placeholders.map((p) => [p.name, p]));
    let out = text.replace(/\r\n?/g, '\n');
    if (appendRequired) {
        for (const p of placeholders) {
            if (p.required && !out.includes(`{${p.name}}`)) {
                out = `${out.trimEnd()}\n\n{${p.name}}`;
            }
        }
    }

    return out.replace(TOKEN, (match, name: string) =>
        byName.has(name) ? byName.get(name)!.example : match,
    );
}

function unknownTokens(text: string, placeholders: Placeholder[]): string[] {
    const known = new Set(placeholders.map((p) => p.name));

    return [...new Set([...text.matchAll(TOKEN)].map((m) => m[1]))].filter(
        (name) => !known.has(name),
    );
}

/**
 * Administration › Mail - Kommunikation › Vorlage: Betreff und Text einer Mail bearbeiten. Die Platzhalter stehen
 * daneben und lassen sich an der Schreibmarke einfügen; die Vorschau zeigt die Mail mit Beispielwerten. Unbekannte
 * Platzhalter prüft der Server beim Speichern; Pflicht-Platzhalter (Link, Code) setzt Registry immer ein.
 */
export default function MailTemplateEdit({
    template,
    placeholders,
}: {
    template: Template;
    placeholders: Placeholder[];
}) {
    const form = useForm({ subject: template.subject, body: template.body });
    const bodyRef = useRef<HTMLTextAreaElement>(null);
    const subjectRef = useRef<HTMLInputElement>(null);
    const [target, setTarget] = useState<'subject' | 'body'>('body');

    const insert = (name: string) => {
        const field = target === 'subject' ? subjectRef.current : bodyRef.current;
        const key = target;
        const value = form.data[key];
        const token = `{${name}}`;
        const start = field?.selectionStart ?? value.length;
        const end = field?.selectionEnd ?? value.length;
        form.setData(key, value.slice(0, start) + token + value.slice(end));
        requestAnimationFrame(() => {
            field?.focus();
            field?.setSelectionRange(start + token.length, start + token.length);
        });
    };

    const preview = useMemo(
        () => ({
            subject: render(form.data.subject, placeholders, false),
            body: render(form.data.body, placeholders, true),
        }),
        [form.data, placeholders],
    );
    const unknown = unknownTokens(
        form.data.subject + '\n' + form.data.body,
        placeholders,
    );
    const missingRequired = placeholders.filter(
        (p) => p.required && !form.data.body.includes(`{${p.name}}`),
    );

    return (
        <AdministrationLayout>
            <Head title={`Administration – Vorlage ${template.label}`} />
            <PageBand
                title={template.label}
                back={{ href: '/admin/mail/vorlagen', label: 'Vorlagen' }}
                badges={
                    <>
                        <Badge variant="outline">{template.group}</Badge>
                        <Badge variant="outline">
                            Geht an: {template.recipients}
                        </Badge>
                        {template.customized ? (
                            <Badge variant="info">angepasst</Badge>
                        ) : (
                            <Badge variant="secondary">Vorgabe</Badge>
                        )}
                    </>
                }
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() =>
                                form.setData({
                                    subject: template.default_subject,
                                    body: template.default_body,
                                })
                            }
                        >
                            Vorgabe einsetzen
                        </Button>
                        <Button
                            type="submit"
                            form="vorlage"
                            loading={form.processing}
                            disabled={unknown.length > 0}
                        >
                            Vorlage speichern
                        </Button>
                    </>
                }
            >
                {template.trigger}
            </PageBand>
            <MailTabs />
            {template.variants.length > 1 ? (
                <nav aria-label="Fassungen dieser Vorlage">
                    <ul className="flex flex-wrap gap-2 text-sm">
                        {template.variants.map((variant) => (
                            <li key={variant.key}>
                                <Badge
                                    variant={
                                        variant.key === template.variant?.key
                                            ? 'default'
                                            : 'outline'
                                    }
                                >
                                    {variant.label}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                </nav>
            ) : null}
            <form
                id="vorlage"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`/admin/mail/vorlagen/${template.key}`);
                }}
                className="contents"
            >
                <PageSection
                    number={1}
                    title="Betreff und Text"
                    description={
                        <p>
                            Platzhalter rechts anklicken: Er wird an der
                            Schreibmarke im zuletzt gewählten Feld eingefügt.
                            Keine Angaben zu Kindern oder weiteren Personen von
                            Hand eintragen.
                        </p>
                    }
                    panel={false}
                >
                    <div className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                        <div className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                            <Field
                                label="Betreff"
                                hint={`Eine Zeile, höchstens ${template.max_subject} Zeichen.`}
                                error={form.errors.subject}
                            >
                                <Input
                                    ref={subjectRef}
                                    value={form.data.subject}
                                    maxLength={template.max_subject}
                                    onFocus={() => setTarget('subject')}
                                    onChange={(e) =>
                                        form.setData('subject', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Text"
                                hint={`${form.data.body.length} von ${template.max_body} Zeichen. Nur Text, keine Formatierung.`}
                                error={form.errors.body}
                            >
                                <Textarea
                                    ref={bodyRef}
                                    rows={16}
                                    value={form.data.body}
                                    maxLength={template.max_body}
                                    className="font-mono text-sm"
                                    onFocus={() => setTarget('body')}
                                    onChange={(e) =>
                                        form.setData('body', e.target.value)
                                    }
                                />
                            </Field>
                            {unknown.length > 0 ? (
                                <Alert
                                    variant="destructive"
                                    title="Unbekannte Platzhalter"
                                >
                                    {unknown.map((n) => `{${n}}`).join(', ')}{' '}
                                    gibt es in dieser Vorlage nicht. Bitte
                                    korrigieren oder aus der Liste einfügen.
                                </Alert>
                            ) : null}
                            {missingRequired.length > 0 ? (
                                <Alert variant="info" title="Wird am Schluss angefügt">
                                    {missingRequired
                                        .map((p) => `{${p.name}}`)
                                        .join(', ')}{' '}
                                    fehlt im Text. Registry setzt ihn beim
                                    Versand am Schluss ein (siehe Vorschau).
                                </Alert>
                            ) : null}
                        </div>
                        <aside
                            aria-label="Platzhalter"
                            className="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-card p-4"
                        >
                            <h3 className="text-sm font-semibold">
                                Platzhalter
                                <span className="ml-2 font-normal text-muted-foreground">
                                    einfügen in{' '}
                                    {target === 'subject' ? 'Betreff' : 'Text'}
                                </span>
                            </h3>
                            <ul className="flex flex-col gap-2">
                                {placeholders.map((p) => {
                                    const disabled =
                                        target === 'subject' && p.bodyOnly;

                                    return (
                                        <li key={p.name}>
                                            <button
                                                type="button"
                                                disabled={disabled}
                                                onMouseDown={(e) =>
                                                    e.preventDefault()
                                                }
                                                onClick={() => insert(p.name)}
                                                className="flex w-full flex-col items-start gap-0.5 rounded-md border border-border px-2.5 py-1.5 text-left text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50"
                                            >
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <code className="rounded bg-muted px-1 font-mono text-xs">
                                                        {`{${p.name}}`}
                                                    </code>
                                                    {p.required ? (
                                                        <Badge variant="warning">
                                                            Pflicht
                                                        </Badge>
                                                    ) : null}
                                                </span>
                                                <span>{p.label}</span>
                                                <span className="text-xs text-muted-foreground">
                                                    z. B. {p.example.split('\n')[0]}
                                                </span>
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        </aside>
                    </div>
                </PageSection>
                <PageSection
                    number={2}
                    title="Vorschau"
                    description={
                        <p>
                            So sieht die Mail mit Beispielwerten aus. Die
                            Vorschau verschickt nichts.
                        </p>
                    }
                    panel={false}
                >
                    <article
                        aria-label="Vorschau der Mail"
                        className="min-w-0 rounded-lg border border-border bg-card"
                    >
                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 border-b border-border px-4 py-3 text-sm sm:px-5">
                            <dt className="text-muted-foreground">Von</dt>
                            <dd>{template.sender}</dd>
                            <dt className="text-muted-foreground">An</dt>
                            <dd>{template.recipients}</dd>
                            <dt className="text-muted-foreground">Betreff</dt>
                            <dd className="font-medium">{preview.subject}</dd>
                        </dl>
                        <div className="px-4 py-4 text-sm leading-relaxed whitespace-pre-wrap sm:px-5">
                            {preview.body}
                        </div>
                    </article>
                </PageSection>
            </form>
        </AdministrationLayout>
    );
}
