import { Head, Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Field,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    Textarea,
} from '@eduksx/ui';
import MailPlaceholders, {
    textarea,
    insertAt,
    renderExample,
    unknownTokens,
} from '@/components/mail-placeholders';
import type { Placeholder } from '@/components/mail-placeholders';
import { StepUpAlert } from '@/components/mail-step-up';
import { TextLink } from '@/components/text-link';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';
import { SaveButton } from '@/components/save-button';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';

const SIGNATURE_ID = 'signatur-sek';

const SIGNATURE_LABELS: Record<TemplateRow['signature'], string> = {
    secondary: 'Sek',
    municipality: 'Schulgemeinde (sonst Sek)',
};

type TemplateRow = {
    key: string;
    label: string;
    /** an wen die Mail geht, z. B. «Klassenlehrperson» */
    recipients: string;
    /** Anzahl Fassungen (z. B. Rollenantrag: beantragt, bestätigt …) */
    variants: number;
    customized: boolean;
    /** Signatur der Sek oder der Schulverwaltung Primar der Gemeinde */
    signature: 'secondary' | 'municipality';
};

type Group = {
    key: string;
    label: string;
    hint: string;
    templates: TemplateRow[];
};

type Signature = {
    value: string;
    default: string;
    /** gespeicherte Signatur mit den Angaben der Schule */
    preview: string;
    customized: boolean;
    max: number;
    placeholders: Placeholder[];
};

type Municipality = { id: string; name: string; has_signature: boolean };

/**
 * Administration › Mail - Kommunikation › Vorlagen (#315): Signatur der Schulverwaltung Sek, Übersicht der Signaturen
 * der Gemeinden (Inhalt pflegt die Schulverwaltung Primar unter «Gemeinde») und alle Mail-Vorlagen nach Mailart.
 */
export default function MailTemplatesIndex({
    groups,
    signature,
    municipalities,
    step_up_fresh,
    step_up_url,
}: {
    groups: Group[];
    signature: Signature;
    municipalities: Municipality[];
    step_up_fresh: boolean;
    step_up_url: string;
}) {
    const total = groups.reduce((sum, g) => sum + g.templates.length, 0);
    const customized = groups.reduce(
        (sum, g) => sum + g.templates.filter((t) => t.customized).length,
        0,
    );

    return (
        <AdministrationLayout>
            <Head title="Administration – Mail-Vorlagen" />
            <PageBand
                title="Mail - Kommunikation"
                badges={
                    <>
                        <Badge variant="outline">{total} Vorlagen</Badge>
                        <Badge variant="secondary">
                            {customized} angepasst
                        </Badge>
                    </>
                }
            >
                Betreff und Text jeder Mail mit Platzhaltern. Links, Codes, die
                Hinweise zu Gültigkeit und «nicht weiterleiten» und die Signatur
                setzt Registry immer selbst ein. Namen stehen nie im Betreff.
            </PageBand>
            <MailTabs />
            {step_up_fresh ? null : <StepUpAlert url={step_up_url} />}
            <SignatureSection
                signature={signature}
                municipalities={municipalities}
                editable={step_up_fresh}
            />
            {groups.map((group, index) => (
                <PageSection
                    key={group.key}
                    id={`mailart-${group.key}`}
                    number={index + 2}
                    title={group.label}
                    description={<p>{group.hint}</p>}
                    panel={false}
                >
                    <TablePanel>
                        <Table scrollLabel={`Vorlagen ${group.label}`}>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Vorlage</TableHead>
                                    <TableHead>Geht an</TableHead>
                                    <TableHead>Signatur</TableHead>
                                    <TableHead>Fassungen</TableHead>
                                    <TableHead>Stand</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {group.templates.map((template) => (
                                    <TableRow key={template.key}>
                                        <TableHead scope="row">
                                            <Link
                                                href={`/admin/mail/vorlagen/${template.key}`}
                                                className={`font-medium underline underline-offset-4 ${FOCUS_RING}`}
                                            >
                                                {template.label}
                                            </Link>
                                        </TableHead>
                                        <TableCell>
                                            {template.recipients}
                                        </TableCell>
                                        <TableCell>
                                            {
                                                SIGNATURE_LABELS[
                                                    template.signature
                                                ]
                                            }
                                        </TableCell>
                                        <TableCell>
                                            {template.variants}
                                        </TableCell>
                                        <TableCell>
                                            {template.customized ? (
                                                <Badge variant="info">
                                                    angepasst
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    Vorgabe
                                                </Badge>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ))}
        </AdministrationLayout>
    );
}

function SignatureSection({
    signature,
    municipalities,
    editable,
}: {
    signature: Signature;
    municipalities: Municipality[];
    editable: boolean;
}) {
    const stored = { signature: signature.value };
    const form = useForm(stored);
    useStoredValues(form, stored);
    const unknown = unknownTokens(form.data.signature, signature.placeholders);
    // Vorschau wie beim Versand: leere Zeilen (fehlende Angaben) entfallen
    const preview = renderExample(
        form.data.signature,
        signature.placeholders,
        false,
    )
        .split('\n')
        .filter((line) => line.trim() !== '')
        .join('\n');

    return (
        <PageSection
            id="signatur"
            number={1}
            title="Signaturen"
            description={
                <>
                    <p>
                        Die Schulverwaltung der Sekundarschule signiert ihre
                        Einladungen an die Schulverwaltungen Primar und alle
                        Mails ohne Schulgemeinde. Mails zu einer Schulgemeinde
                        (an Klassenlehrpersonen und Eltern) tragen die Signatur
                        der Schulverwaltung Primar dieser Schulgemeinde; fehlt
                        sie, gilt die Signatur der Sekundarschule.
                    </p>
                    <p>
                        Platzhalter mit den Angaben aus «Kontakt und Anschrift
                        Sekundarschule»; leere Zeilen entfallen. Das Logo unter
                        der Signatur steht in den{' '}
                        <TextLink href="/admin/einstellungen#logos">
                            Einstellungen
                        </TextLink>
                        .
                    </p>
                </>
            }
            panel={false}
        >
            <form
                id="signatur-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/admin/mail/signatur', {
                        preserveScroll: true,
                        onSuccess: keepTyping(form, (props) => ({
                            signature: (props.signature as Signature).value,
                        })),
                    });
                }}
                className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]"
            >
                <div className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                    <Field
                        label="Signatur der Schulverwaltung Sekundarschule"
                        id={SIGNATURE_ID}
                        hint={`${form.data.signature.length} von ${signature.max} Zeichen. Nur Funktionsangaben, keine Namen von Personen.`}
                        error={form.errors.signature}
                    >
                        <Textarea
                            rows={7}
                            value={form.data.signature}
                            maxLength={signature.max}
                            disabled={!editable}
                            className="font-mono text-sm"
                            onChange={(e) =>
                                form.setData('signature', e.target.value)
                            }
                        />
                    </Field>
                    {unknown.length > 0 ? (
                        <Alert
                            variant="destructive"
                            title="Unbekannte Platzhalter"
                        >
                            {unknown.map((n) => `{${n}}`).join(', ')} gibt es in
                            der Signatur nicht.
                        </Alert>
                    ) : null}
                    <div>
                        <p className="mb-1 text-sm font-medium">Vorschau</p>
                        <div className="rounded-md bg-muted px-3 py-2 text-sm wrap-anywhere whitespace-pre-wrap">
                            {preview}
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <SaveButton
                            changed={form.isDirty}
                            type="submit"
                            disabled={!editable || unknown.length > 0}
                            loading={form.processing}
                        >
                            Signatur speichern
                        </SaveButton>
                        <Button
                            variant="outline"
                            disabled={!editable}
                            onClick={() =>
                                form.setData('signature', signature.default)
                            }
                        >
                            Vorgabe einsetzen
                        </Button>
                    </div>
                </div>
                <MailPlaceholders
                    placeholders={signature.placeholders}
                    target="Signatur"
                    disabled={!editable}
                    onInsert={(name) =>
                        insertAt(
                            textarea(SIGNATURE_ID),
                            form.data.signature,
                            `{${name}}`,
                            (v) => form.setData('signature', v),
                        )
                    }
                />
            </form>
            <TablePanel>
                <Table scrollLabel="Signaturen der Schulgemeinden">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Primarschulgemeinde</TableHead>
                            <TableHead>Eigene Signatur</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {municipalities.length === 0 ? (
                            <TableEmpty colSpan={2}>
                                Noch keine Primarschulgemeinden.
                            </TableEmpty>
                        ) : (
                            municipalities.map((m) => (
                                <TableRow key={m.id}>
                                    <TableHead scope="row">{m.name}</TableHead>
                                    <TableCell>
                                        {m.has_signature ? (
                                            <Badge variant="success">
                                                erfasst
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                fehlt, Signatur der Sek
                                            </Badge>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
        </PageSection>
    );
}
