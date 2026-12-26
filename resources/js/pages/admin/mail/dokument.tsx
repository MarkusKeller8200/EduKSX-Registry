import { Head, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    Field,
    Textarea,
    buttonClasses,
} from '@eduksx/ui';
import MailPlaceholders, {
    insertAt,
    textarea,
    unknownTokens,
} from '@/components/mail-placeholders';
import type { Placeholder } from '@/components/mail-placeholders';
import { StepUpAlert } from '@/components/mail-step-up';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

const BODY_ID = 'dokument-text';

type Template = {
    key: string;
    label: string;
    usage: string;
    body: string;
    default_body: string;
    customized: boolean;
    max_body: number;
    /** offene Punkte der gespeicherten Fassung */
    open: string[];
};

/**
 * Administration › Mail - Kommunikation › Dokumentvorlage (#585): Text mit kleiner Auszeichnung und Platzhaltern
 * bearbeiten; die Vorschau zeigt die gespeicherte Fassung als PDF. Der Server prüft alles noch einmal.
 */
export default function DocumentTemplateEdit({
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
    const form = useForm({ body: template.body });
    const url = `/admin/mail/dokumente/${template.key}`;
    const unknown = unknownTokens(form.data.body, placeholders);
    const draftKey = `dokumentvorlage:${template.key}`;
    const [restored, setRestored] = useState(false);

    // Läuft der zweite Faktor beim Bearbeiten ab, führt «Speichern» zur Bestätigung: Der Text bleibt solange im Browser
    useEffect(() => {
        const draft = sessionStorage.getItem(draftKey);
        sessionStorage.removeItem(draftKey);
        if (draft !== null && draft.trim() !== template.body.trim()) {
            form.setData('body', draft);
            setRestored(true);
        }
        // nur beim Öffnen der Seite
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <AdministrationLayout>
            <Head title={`Vorlage «${template.label}»`} />
            <PageBand
                title={template.label}
                back={{ href: '/admin/mail/dokumente', label: 'Dokumente' }}
                badges={
                    template.customized ? (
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
                            Vorschau als PDF
                            <span className="sr-only">
                                {' '}
                                (öffnet in einem neuen Tab)
                            </span>
                        </a>
                        <Button
                            variant="outline"
                            disabled={!step_up_fresh}
                            onClick={() =>
                                form.setData('body', template.default_body)
                            }
                        >
                            Vorgabe einsetzen
                        </Button>
                        <Button
                            type="submit"
                            form="dokument"
                            loading={form.processing}
                            disabled={unknown.length > 0 || !step_up_fresh}
                        >
                            Vorlage speichern
                        </Button>
                    </>
                }
            >
                {template.usage}
            </PageBand>
            <MailTabs />
            {step_up_fresh ? null : <StepUpAlert url={step_up_url} />}
            {restored ? (
                <Alert variant="info" title="Noch nicht gespeichert">
                    Ihr Text von vorhin ist wieder da. Bitte jetzt speichern.
                </Alert>
            ) : null}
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
                        entsteht nur ein Entwurf, und senden ist gesperrt. Der
                        Vorgabetext ist keine Rechtsauskunft; lassen Sie ihn vor
                        dem ersten Versand von der zuständigen Stelle prüfen.
                    </p>
                </Alert>
            ) : null}
            <form
                id="dokument"
                onSubmit={(event) => {
                    event.preventDefault();
                    sessionStorage.setItem(draftKey, form.data.body);
                    form.put(url, {
                        preserveScroll: true,
                        onError: () => sessionStorage.removeItem(draftKey),
                        onSuccess: (page) => {
                            if (page.component === 'admin/mail/dokument') {
                                sessionStorage.removeItem(draftKey);
                                setRestored(false);
                                form.setDefaults();
                            }
                        },
                    });
                }}
                className="contents"
            >
                <PageSection
                    number={1}
                    title="Text"
                    description="Platzhalter rechts anklicken: Er wird an der Schreibmarke eingefügt. Keine Namen von Personen eintragen."
                    panel={false}
                >
                    <div className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                        <div className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                            <Field
                                label="Text der Vorlage"
                                id={BODY_ID}
                                hint={`${form.data.body.length} von ${template.max_body} Zeichen. «# » Titel, «## » Überschrift, «- » Aufzählung, **fett**, «---» neue Seite, Leerzeile neuer Absatz.${form.isDirty ? ' Die Vorschau zeigt die gespeicherte Fassung.' : ''}`}
                                error={form.errors.body}
                            >
                                <Textarea
                                    rows={56}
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
                    </div>
                </PageSection>
            </form>
        </AdministrationLayout>
    );
}
