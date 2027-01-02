import { Head, router, useForm } from '@inertiajs/react';
import { Alert, Field, Input, MailConnections } from '@eduksx/ui';
import { StepUpAlert } from '@/components/mail-step-up';
import type { MailProps } from '@/components/mail-step-up';
import { useMemo } from 'react';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection, SectionNote } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { createRegistryMailClient } from '@/lib/mail-client';
import { SaveButton } from '@/components/save-button';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';

type SenderField = {
    key: string;
    label: string;
    type: string;
    hint: string;
    value: string;
    locked: boolean;
};

/**
 * Administration › Mail - Kommunikation › Verbindungen (#315; vorher Einstellungen › E-Mail-Versand, #107, #108):
 * `MailConnections` von `@eduksx/ui` mit eigenen Anfragen (JSON) an die Endpunkte von registry, Absender für die
 * Server-Einstellung (Rückfall) und Hinweis auf die Umleitung im Testmodus (ohne Adresse). Änderungen und Testmail
 * verlangen eine frische Bestätigung; nach jeder Änderung lädt die Seite ihre Angaben nach.
 */
export default function MailConnectionsPage({
    mail,
    sender,
    sign_in,
    test_mode,
}: {
    mail: MailProps;
    sender: SenderField[];
    sign_in: { ok: boolean; text: string } | null;
    test_mode: { mailbox: boolean } | null;
}) {
    const mailClient = useMemo(
        () =>
            createRegistryMailClient(mail.endpoint, {
                onChanged: () => router.reload({ only: ['mail', 'sender'] }),
            }),
        [mail.endpoint],
    );
    const editable = !mail.locked && mail.step_up_fresh;

    return (
        <AdministrationLayout>
            <Head title="Administration – Mail-Verbindungen" />
            <PageBand title="Mail - Kommunikation">
                Verbindungen für den Versand, Testmail und Absender.
            </PageBand>
            <MailTabs />
            {sign_in !== null ? (
                <Alert variant={sign_in.ok ? 'success' : 'warning'} announce>
                    {sign_in.text}
                </Alert>
            ) : null}
            {test_mode !== null ? (
                <Alert
                    variant="info"
                    title="Testmodus: Mails werden umgeleitet"
                >
                    {test_mode.mailbox
                        ? 'Alle Mails gehen an das Test-Postfach (Einstellung REGISTRY_TEST_MODE_MAIL_TO auf dem Server), mit «[Test]» im Betreff.'
                        : 'Alle Mails gehen an eine reservierte Adresse (.example) und kommen nicht an. Ein Test-Postfach setzt der Betrieb mit REGISTRY_TEST_MODE_MAIL_TO.'}{' '}
                    Ausgenommen ist die Testmail einer Verbindung: Sie geht an
                    die eingegebene Adresse.
                </Alert>
            ) : null}
            <PageSection
                id="verbindungen"
                number={1}
                title="Verbindungen"
                description={
                    mail.locked ? undefined : (
                        <ul className="flex list-disc flex-col gap-2 pl-5">
                            <li>
                                Bis eine Standard-Verbindung geprüft ist,
                                verschickt die Registry über die
                                Server-Einstellung (MAIL_*) mit dem Absender aus
                                Abschnitt 2.
                            </li>
                            <li>
                                Erst eine erfolgreiche Testmail schaltet die
                                Standard-Verbindung frei; jede Änderung verlangt
                                eine neue Testmail.
                            </li>
                            <li>
                                Absender und Antwortadresse:{' '}
                                {mail.allowed_domains.length > 0
                                    ? `nur ${mail.allowed_domains.join(', ')}`
                                    : 'alle Domains (keine Einschränkung eingestellt)'}
                                . Die Testmail geht an jede eingegebene Adresse.
                            </li>
                        </ul>
                    )
                }
                panel={false}
            >
                {mail.locked || mail.step_up_fresh ? null : (
                    <StepUpAlert url={mail.step_up_url} />
                )}
                <MailConnections
                    client={mailClient}
                    testRecipient={mail.test_recipient}
                />
            </PageSection>
            <SenderSection sender={sender} editable={editable} />
        </AdministrationLayout>
    );
}

/** Werte des Formulars aus dem gespeicherten Stand */
const storedValues = (sender: SenderField[]) => ({
    values: Object.fromEntries(
        sender.map((field): [string, string] => [field.key, field.value]),
    ),
});

function SenderSection({
    sender,
    editable,
}: {
    sender: SenderField[];
    editable: boolean;
}) {
    const stored = storedValues(sender);
    const form = useForm<{ values: Record<string, string> }>(stored);
    useStoredValues(form, stored);
    const errors = form.errors as Record<string, string | undefined>;
    const allLocked = sender.every((field) => field.locked);

    return (
        <PageSection
            id="absender"
            number={2}
            title="Absender ohne geprüfte Verbindung"
            description={
                <SectionNote>
                    Gilt nur, solange keine geprüfte Standard-Verbindung
                    versendet (Server-Einstellung MAIL_*).
                </SectionNote>
            }
        >
            <form
                id="absender-form"
                className="contents"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put('/admin/mail/absender', {
                        preserveScroll: true,
                        onSuccess: keepTyping(form, (props) =>
                            storedValues(props.sender as SenderField[]),
                        ),
                    });
                }}
            >
                {sender.map((field) => (
                    <Field
                        key={field.key}
                        label={field.label}
                        hint={field.hint}
                        error={errors[`values.${field.key}`]}
                    >
                        <Input
                            type={field.type === 'email' ? 'email' : 'text'}
                            value={form.data.values[field.key] ?? ''}
                            disabled={field.locked || !editable}
                            onChange={(event) =>
                                form.setData('values', {
                                    ...form.data.values,
                                    [field.key]: event.target.value,
                                })
                            }
                        />
                    </Field>
                ))}
                {allLocked ? null : (
                    <div className="sm:col-span-2">
                        <SaveButton
                            changed={form.isDirty}
                            type="submit"
                            disabled={!editable}
                            loading={form.processing}
                        >
                            Absender speichern
                        </SaveButton>
                    </div>
                )}
            </form>
        </PageSection>
    );
}
