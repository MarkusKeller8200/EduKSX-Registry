import { Head, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Field,
    Textarea,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import MailPlaceholders, {
    insertAt,
    textarea,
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
import { TextLink } from '@/components/text-link';
import AdministrationLayout from '@/layouts/administration-layout';
import { LetterTemplateSheet } from '@/components/letter-template-sheet';
import type { TemplateLimits } from '@/components/letter-template-sheet';
import { TemplateVersions } from '@/components/template-versions';
import type { TemplateVersion } from '@/components/template-versions';
import { SaveButton } from '@/components/save-button';
import { afterSave } from '@/lib/after-save';

const BODY_ID = 'dokument-text';

type Template = {
    key: string;
    label: string;
    recipients: string;
    usage: string;
    /** eigene Vorlage der Schule (#640) */
    own: boolean;
    body: string;
    /** Kennzeichen des geladenen Texts; meldet, wenn inzwischen jemand anderes gespeichert hat */
    stamp: string;
    /** mitgelieferter Text; eigene Vorlagen haben keinen */
    default_body: string | null;
    customized: boolean;
    max_body: number;
    /** offene Punkte der gespeicherten Fassung */
    open: string[];
    /** Wortlaut bestätigt (#780); null: braucht keine Bestätigung */
    approved: boolean | null;
    /** Brief (#579), sonst Vereinbarung */
    letter: boolean;
    /** Registry versendet das Dokument selbst (Vereinbarung) */
    sendable: boolean;
};

/**
 * Vorlagen-Designer (#585, #579): Administration › Mail - Kommunikation › Dokumentvorlage. Text mit kleiner Auszeichnung
 * und Platzhaltern bearbeiten; daneben die Vorschau des ungespeicherten Texts, als PDF die gespeicherte Fassung. Der
 * Server prüft alles noch einmal.
 */
export default function DocumentTemplateEdit({
    template,
    versions,
    keep_versions,
    max,
    placeholders,
    step_up_fresh,
    step_up_url,
}: {
    template: Template;
    versions: TemplateVersion[];
    keep_versions: number;
    max: TemplateLimits;
    placeholders: Placeholder[];
    step_up_fresh: boolean;
    step_up_url: string;
}) {
    const form = useForm({ body: template.body });
    // nur nach dem eigenen Speichern erneuert, nicht beim Neuladen der Angaben
    const [stamp, setStamp] = useState(template.stamp);
    const [renaming, setRenaming] = useState(false);
    const url = `/admin/mail/dokumente/${template.key}`;
    const unknown = unknownTokens(form.data.body, placeholders);
    const preview = useTemplatePreview<{ blocks: Block[] }>(`${url}/vorschau`, {
        body: form.data.body,
    });

    return (
        <AdministrationLayout>
            <Head title={`Vorlage «${template.label}»`} />
            <PageBand
                title={template.label}
                back={{ href: '/admin/mail/dokumente', label: 'Dokumente' }}
                badges={
                    template.own ? (
                        <Badge variant="info">eigene</Badge>
                    ) : template.customized ? (
                        <Badge variant="info">angepasst</Badge>
                    ) : (
                        <Badge variant="secondary">Vorgabe</Badge>
                    )
                }
                actions={
                    <>
                        <a
                            href={`${url}/vorschau.pdf`}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Gespeicherte Fassung als PDF
                            <span className="sr-only">
                                {' '}
                                (öffnet in einem neuen Tab)
                            </span>
                        </a>
                        {template.own ? (
                            <Button
                                variant="outline"
                                onClick={() => setRenaming(true)}
                            >
                                Name und Empfänger
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                disabled={!step_up_fresh}
                                onClick={() =>
                                    form.setData(
                                        'body',
                                        template.default_body ?? '',
                                    )
                                }
                            >
                                Vorlage zurücksetzen
                            </Button>
                        )}
                        <SaveButton
                            changed={form.isDirty}
                            type="submit"
                            form="dokument"
                            loading={form.processing}
                            disabled={unknown.length > 0 || !step_up_fresh}
                        >
                            Vorlage speichern
                        </SaveButton>
                    </>
                }
            >
                {template.usage}
            </PageBand>
            <MailTabs />
            {step_up_fresh ? null : <StepUpAlert url={step_up_url} />}
            {template.open.length > 0 ? (
                <Alert
                    variant="warning"
                    title={
                        template.open.length === 1
                            ? '1 Punkt ist noch offen'
                            : `${template.open.length} Punkte sind noch offen`
                    }
                >
                    <ul className="list-disc pl-5">
                        {template.open.map((point) => (
                            <li key={point}>{point}</li>
                        ))}
                    </ul>
                    <p className="mt-2">
                        Ersetzen Sie im Text jede Stelle «[OFFEN: …]». Bis dahin
                        entsteht nur ein Entwurf
                        {template.sendable ? ', und senden ist gesperrt' : ''}.
                        Der Vorgabetext ist keine Rechtsauskunft; lassen Sie ihn
                        vor dem ersten Versand von der zuständigen Stelle
                        prüfen.
                    </p>
                </Alert>
            ) : null}
            {template.approved === false ? (
                <Alert
                    variant="warning"
                    title="Der Wortlaut ist noch nicht bestätigt"
                >
                    Bis dahin trägt der Brief «ENTWURF».{' '}
                    <TextLink href="/admin/einstellungen/bestaetigungen">
                        Bestätigung festhalten
                    </TextLink>
                </Alert>
            ) : null}
            {template.approved === true ? (
                <Alert variant="info">
                    Der Wortlaut ist bestätigt. Wenn Sie ihn ändern, trägt der
                    Brief «ENTWURF», bis die neue Fassung bestätigt ist.
                </Alert>
            ) : null}
            {template.letter ? null : (
                <p className="text-sm text-muted-foreground">
                    Der Vorgabetext ist ein Entwurf und keine Rechtsauskunft.
                    Lassen Sie ihn vor dem ersten Versand von der zuständigen
                    Stelle prüfen.
                </p>
            )}
            <form
                id="dokument"
                onSubmit={(event) => {
                    event.preventDefault();
                    const saved = afterSave(form);
                    form.transform((data) => ({ ...data, stamp }));
                    form.put(url, {
                        preserveScroll: true,
                        onSuccess: (page) => {
                            saved(page);
                            setStamp(
                                (
                                    page.props as unknown as {
                                        template: Template;
                                    }
                                ).template.stamp,
                            );
                        },
                    });
                }}
                className="contents"
            >
                <PageSection
                    number={1}
                    title="Text"
                    description="Platzhalter in der Liste anklicken: Er wird an der Schreibmarke eingefügt. Keine Namen von Personen eintragen."
                    panel={false}
                >
                    <div className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_18rem] 2xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_18rem]">
                        <div className="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:p-5">
                            <TemplateTools
                                fieldId={BODY_ID}
                                value={form.data.body}
                                tools={[
                                    'title',
                                    'heading',
                                    'bold',
                                    'item',
                                    'row',
                                ]}
                                disabled={!step_up_fresh}
                                onChange={(v) => form.setData('body', v)}
                            />
                            <Field
                                label="Text der Vorlage"
                                id={BODY_ID}
                                hint={`${form.data.body.length} von ${template.max_body} Zeichen. «# » Titel, «## » Überschrift, «- » Aufzählung, **fett**, «| Datum | Text |» Terminzeile, «---» neue Seite, Leerzeile neuer Absatz.`}
                                error={form.errors.body}
                            >
                                <Textarea
                                    rows={30}
                                    value={form.data.body}
                                    maxLength={template.max_body}
                                    disabled={!step_up_fresh}
                                    className="font-mono text-sm"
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
                                    gibt es hier nicht.
                                </Alert>
                            ) : null}
                        </div>
                        <MailPlaceholders
                            placeholders={placeholders}
                            target="Text"
                            disabled={!step_up_fresh}
                            onInsert={(name) =>
                                insertAt(
                                    textarea(BODY_ID),
                                    form.data.body,
                                    `{${name}}`,
                                    (v) => form.setData('body', v),
                                )
                            }
                        />
                        <article
                            aria-label="Vorschau mit Beispielwerten"
                            className="min-w-0 rounded-lg border border-border bg-card p-4 sm:p-5 lg:col-span-2 2xl:col-span-1 2xl:col-start-2 2xl:row-start-1 2xl:max-h-[60rem] 2xl:overflow-y-auto"
                            tabIndex={0}
                        >
                            <h3 className="mb-3 text-sm font-semibold">
                                Vorschau
                                <span className="ml-2 font-normal text-muted-foreground">
                                    mit erfundenen Werten
                                </span>
                            </h3>
                            {preview ? (
                                <TemplateBlocks blocks={preview.blocks} />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Wird geladen …
                                </p>
                            )}
                        </article>
                    </div>
                </PageSection>
            </form>
            <TemplateVersions
                url={url}
                versions={versions}
                keep={keep_versions}
                changed={form.isDirty}
                disabled={!step_up_fresh}
                onRestore={(body) => {
                    form.setData('body', body);
                    textarea(BODY_ID)?.focus();
                }}
            />
            {renaming ? (
                <LetterTemplateSheet
                    max={max}
                    edit={template}
                    onClose={() => setRenaming(false)}
                />
            ) : null}
        </AdministrationLayout>
    );
}
