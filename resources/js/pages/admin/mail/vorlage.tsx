import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Badge, Button, Field, Input, Textarea, cn } from '@eduksx/ui';
import { useRef, useState } from 'react';

import MailPlaceholders, {
    textarea,
    insertAt,
    unknownTokens,
} from '@/components/mail-placeholders';
import type { Placeholder } from '@/components/mail-placeholders';
import { StepUpAlert } from '@/components/mail-step-up';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
import TemplateBlocks, {
    useTemplatePreview,
} from '@/components/template-preview';
import type { Block } from '@/components/template-preview';
import TemplateTools from '@/components/template-tools';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';

const BODY_ID = 'vorlage-text';

type Variant = { key: string; label: string };

type Template = {
    key: string;
    label: string;
    group: string;
    recipients: string;
    /** wann die Mail verschickt wird */
    trigger: string;
    /** welche Signatur die Mail trägt */
    signature: string;
    variant: Variant;
    variants: Variant[];
    subject: string;
    body: string;
    default_subject: string;
    default_body: string;
    customized: boolean;
    max_subject: number;
    max_body: number;
    sender: string;
};

/**
 * Administration › Mail - Kommunikation › Vorlage (#315): Betreff und Text einer Mail bearbeiten. Die Platzhalter
 * stehen daneben und lassen sich an der Schreibmarke einfügen; die Vorschau zeigt die HTML-Fassung mit Beispielwerten
 * und angefügten Pflichtteilen (#579). Unbekannte Platzhalter sperren das Speichern; der Server prüft alles noch einmal.
 */
export default function MailTemplateEdit({
    template,
    placeholders,
    step_up_fresh,
    step_up_url,
}: {
    template: Template;
    placeholders: Placeholder[];
    step_up_fresh: boolean;
    step_up_url: string;
}) {
    const form = useForm({ subject: template.subject, body: template.body });
    const subjectRef = useRef<HTMLInputElement>(null);
    const [target, setTarget] = useState<'subject' | 'body'>('body');
    const base = `/admin/mail/vorlagen/${template.key}`;

    const insert = (name: string) => {
        if (target === 'subject') {
            insertAt(subjectRef.current, form.data.subject, `{${name}}`, (v) =>
                form.setData('subject', v),
            );
        } else {
            insertAt(textarea(BODY_ID), form.data.body, `{${name}}`, (v) =>
                form.setData('body', v),
            );
        }
    };

    const preview = useTemplatePreview<{ subject: string; blocks: Block[] }>(
        `${base}/${template.variant.key}/vorschau`,
        form.data,
    );
    const unknownSubject = unknownTokens(
        form.data.subject,
        placeholders.filter((p) => !p.bodyOnly),
    );
    const unknownBody = unknownTokens(form.data.body, placeholders);
    const missingRequired = placeholders.filter(
        (p) => p.required && !form.data.body.includes(`{${p.name}}`),
    );
    const blocked = unknownSubject.length > 0 || unknownBody.length > 0;

    return (
        <AdministrationLayout>
            <Head title={`Vorlage «${template.label}»`} />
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
                            disabled={!step_up_fresh}
                            onClick={() =>
                                form.setData({
                                    subject: template.default_subject,
                                    body: template.default_body,
                                })
                            }
                        >
                            Vorlage zurücksetzen
                        </Button>
                        <Button
                            type="submit"
                            form="vorlage"
                            loading={form.processing}
                            disabled={
                                !form.isDirty ||
                                form.processing ||
                                blocked ||
                                !step_up_fresh
                            }
                        >
                            Vorlage speichern
                        </Button>
                    </>
                }
            >
                {template.trigger} {template.signature}.
            </PageBand>
            <MailTabs />
            {step_up_fresh ? null : <StepUpAlert url={step_up_url} />}
            {template.variants.length > 1 ? (
                <nav aria-label="Fassungen dieser Vorlage">
                    <p className="mb-2 text-sm text-muted-foreground">
                        Diese Mail hat {template.variants.length} Fassungen;
                        jede hat ihren eigenen Text.
                    </p>
                    <ul className="flex flex-wrap gap-2 text-sm">
                        {template.variants.map((variant) => {
                            const current =
                                variant.key === template.variant.key;

                            return (
                                <li key={variant.key}>
                                    <Link
                                        href={`${base}/${variant.key}`}
                                        aria-current={
                                            current ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-block rounded-full border px-3 py-1',
                                            current
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border hover:bg-muted',
                                            FOCUS_RING,
                                        )}
                                    >
                                        {variant.label}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>
            ) : null}
            <form
                id="vorlage"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`${base}/${template.variant.key}`, {
                        preserveScroll: true,
                        onSuccess: () => form.setDefaults(),
                    });
                }}
                className="contents"
            >
                <PageSection
                    number={1}
                    title={
                        template.variants.length > 1
                            ? `Betreff und Text: ${template.variant.label}`
                            : 'Betreff und Text'
                    }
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
                                hint={`Eine Zeile, höchstens ${template.max_subject} Zeichen. Links, Codes und Signatur nur im Text.`}
                                error={form.errors.subject}
                            >
                                <Input
                                    ref={subjectRef}
                                    value={form.data.subject}
                                    maxLength={template.max_subject}
                                    disabled={!step_up_fresh}
                                    onFocus={() => setTarget('subject')}
                                    onChange={(e) =>
                                        form.setData('subject', e.target.value)
                                    }
                                />
                            </Field>
                            <TemplateTools
                                fieldId={BODY_ID}
                                value={form.data.body}
                                tools={['bold', 'item']}
                                disabled={!step_up_fresh}
                                onChange={(v) => form.setData('body', v)}
                            />
                            <Field
                                label="Text"
                                id={BODY_ID}
                                hint={`${form.data.body.length} von ${template.max_body} Zeichen. Nur **fett** und «- » Aufzählung; die Textfassung bleibt ohne Sternchen.`}
                                error={form.errors.body}
                            >
                                <Textarea
                                    rows={16}
                                    value={form.data.body}
                                    maxLength={template.max_body}
                                    disabled={!step_up_fresh}
                                    className="font-mono text-sm"
                                    onFocus={() => setTarget('body')}
                                    onChange={(e) =>
                                        form.setData('body', e.target.value)
                                    }
                                />
                            </Field>
                            {blocked ? (
                                <Alert
                                    variant="destructive"
                                    title="Unbekannte Platzhalter"
                                >
                                    {[...unknownSubject, ...unknownBody]
                                        .map((n) => `{${n}}`)
                                        .join(', ')}{' '}
                                    gibt es hier nicht
                                    {unknownSubject.length > 0
                                        ? ' (im Betreff keine Links, Codes oder Signatur)'
                                        : ''}
                                    . Bitte korrigieren oder aus der Liste
                                    einfügen.
                                </Alert>
                            ) : null}
                            {missingRequired.length > 0 ? (
                                <Alert
                                    variant="info"
                                    title="Wird am Schluss angefügt"
                                >
                                    {missingRequired
                                        .map((p) => `{${p.name}}`)
                                        .join(', ')}{' '}
                                    fehlt im Text. Registry setzt es beim
                                    Versand am Schluss ein (siehe Vorschau).
                                </Alert>
                            ) : null}
                        </div>
                        <MailPlaceholders
                            placeholders={placeholders}
                            target={target === 'subject' ? 'Betreff' : 'Text'}
                            onInsert={insert}
                            disabled={!step_up_fresh}
                        />
                    </div>
                </PageSection>
                <PageSection
                    number={2}
                    title="Vorschau"
                    description={
                        <p>
                            So sieht die Mail mit Beispielwerten aus, im
                            Mailprogramm mit dem Logo der Schule. Zusätzlich
                            geht immer die Textfassung mit. Die Vorschau
                            verschickt nichts.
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
                            <dd className="wrap-anywhere">{template.sender}</dd>
                            <dt className="text-muted-foreground">An</dt>
                            <dd>{template.recipients}</dd>
                            <dt className="text-muted-foreground">Betreff</dt>
                            <dd className="font-medium wrap-anywhere">
                                {preview?.subject}
                            </dd>
                        </dl>
                        <div className="px-4 py-4 sm:px-5">
                            {preview ? (
                                <TemplateBlocks blocks={preview.blocks} />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Wird geladen …
                                </p>
                            )}
                        </div>
                    </article>
                </PageSection>
            </form>
        </AdministrationLayout>
    );
}
