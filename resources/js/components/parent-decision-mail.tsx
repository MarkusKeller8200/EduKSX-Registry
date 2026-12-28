import { MailPreview } from '@/components/mail-preview';
import { DOCUMENT_PATH } from '@/lib/document-path';
import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Checkbox } from '@eduksx/ui';
import { useState } from 'react';
import { postJson } from '@/lib/post-json';
import { formatDate } from '@/types/shared';

/** PDF des Zuteilungsentscheids auf Wunsch der Eltern per E-Mail (#205, Z6): Stand je Dokument. */
export type ParentMailDocument = {
    document: 'ze1' | 'ze2';
    label: string;
    requested: boolean;
    requested_on: string | null;
    requested_by: string | null;
    /** Entscheid mit Datum erfasst: Senden möglich */
    decided: boolean;
    last_sent_on: string | null;
};

export type ParentMailProps = {
    documents: ParentMailDocument[];
    /** erfasste Erziehungsberechtigte mit gültiger Adresse (keine freie Eingabe) */
    recipients: { id: string; label: string; email: string }[];
};

type SendResult = {
    password?: string | null;
    sent?: number;
    failed?: number;
    message?: string;
    errors?: Record<string, string[]>;
};

/**
 * Abschnitt «PDF per E-Mail an die Eltern» im Schritt «Abschluss». Das Passwort kommt nur aus der Antwort des Sendens
 * und steht nur im Zustand dieser Komponente (nicht in Sitzung, Historie oder Speicher des Browsers).
 */
export function ParentDecisionMail({
    studentId,
    parentMail,
}: {
    studentId: string;
    parentMail: ParentMailProps;
}) {
    if (parentMail.documents.length === 0) {
        return null;
    }

    return (
        <section
            className="flex flex-col gap-4"
            aria-labelledby="parent-mail-heading"
        >
            <h3 id="parent-mail-heading" className="text-lg font-semibold">
                PDF per E-Mail an die Eltern
            </h3>
            <p className="text-sm">
                Nur wenn die Eltern es im Gespräch ausdrücklich wünschen.
                Vermerken Sie zuerst den Wunsch. Das PDF ist mit einem Passwort
                geschützt; das Passwort erscheint nach dem Senden einmal hier.
                Geben Sie es den Eltern im Gespräch mündlich oder auf Papier,
                nie per E-Mail. Das Zusatzformular wird nie per E-Mail
                versendet.
            </p>
            {parentMail.documents.map((doc) => (
                <DocumentBlock
                    key={doc.document}
                    studentId={studentId}
                    doc={doc}
                    recipients={parentMail.recipients}
                />
            ))}
        </section>
    );
}

function DocumentBlock({
    studentId,
    doc,
    recipients,
}: {
    studentId: string;
    doc: ParentMailDocument;
    recipients: ParentMailProps['recipients'];
}) {
    const url = `/uebertritt/kinder/${studentId}/eltern-mail/${DOCUMENT_PATH[doc.document]}`;
    const headingId = `parent-mail-${doc.document}`;
    const [selected, setSelected] = useState<string[]>(
        recipients.map((r) => r.id),
    );
    const [confirming, setConfirming] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [busy, setBusy] = useState(false);
    const [password, setPassword] = useState<string | null>(null);
    const [result, setResult] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    const send = async () => {
        setBusy(true);
        setError(null);
        setResult(null);
        setPassword(null);
        try {
            const response = await postJson<SendResult>(`${url}/senden`, {
                recipients: selected,
            });
            const data = response.data;
            if (response.ok && data?.password) {
                setPassword(data.password);
                setResult(
                    `Gesendet an ${data.sent ?? 0} Person${(data.sent ?? 0) === 1 ? '' : 'en'}` +
                        ((data.failed ?? 0) > 0
                            ? `; an ${data.failed} Person${data.failed === 1 ? '' : 'en'} fehlgeschlagen.`
                            : '.'),
                );
                router.reload({ only: ['parent_mail'] });
            } else if (response.status === 422 && data?.errors) {
                setError(
                    Object.values(data.errors).flat()[0] ??
                        'Ungültige Angaben.',
                );
            } else if (response.status === 429) {
                setError('Zu viele Versuche. Bitte in einer Minute erneut.');
            } else {
                setError(
                    'Der Versand ist fehlgeschlagen. Bitte später erneut versuchen.',
                );
            }
        } catch {
            setError(
                'Der Versand ist fehlgeschlagen. Bitte später erneut versuchen.',
            );
        } finally {
            setBusy(false);
        }
    };

    return (
        <div
            className="flex flex-col gap-3 rounded-md border border-border p-4"
            aria-labelledby={headingId}
            role="group"
        >
            <h4 id={headingId} className="font-medium">
                {doc.label}
            </h4>
            {!doc.requested ? (
                <div>
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post(url, {}, { preserveScroll: true })
                        }
                    >
                        Wunsch der Eltern vermerken
                    </Button>
                </div>
            ) : (
                <>
                    <p className="text-sm">
                        Wunsch vermerkt
                        {doc.requested_on
                            ? ` am ${formatDate(doc.requested_on)}`
                            : ''}
                        {doc.requested_by ? ` von ${doc.requested_by}` : ''}.
                        {doc.last_sent_on
                            ? ` Zuletzt gesendet am ${formatDate(doc.last_sent_on)}.`
                            : ''}
                    </p>
                    {!doc.decided ? (
                        <p className="text-sm">
                            Senden ist möglich, sobald der Entscheid mit Datum
                            erfasst ist.
                        </p>
                    ) : recipients.length === 0 ? (
                        <p className="text-sm">
                            Für die Erziehungsberechtigten ist keine
                            E-Mail-Adresse erfasst.
                        </p>
                    ) : (
                        <fieldset className="flex flex-col gap-2">
                            <legend className="text-sm font-medium">
                                Empfänger:innen
                            </legend>
                            {recipients.map((r) => (
                                <Checkbox
                                    key={r.id}
                                    label={`${r.label} (${r.email})`}
                                    checked={selected.includes(r.id)}
                                    onChange={(e) =>
                                        setSelected((current) =>
                                            e.target.checked
                                                ? [...current, r.id]
                                                : current.filter(
                                                      (id) => id !== r.id,
                                                  ),
                                        )
                                    }
                                />
                            ))}
                        </fieldset>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {doc.decided && recipients.length > 0 ? (
                            <Button
                                disabled={busy || selected.length === 0}
                                onClick={() => setConfirming(true)}
                            >
                                {busy
                                    ? 'Wird gesendet …'
                                    : 'PDF mit Passwort senden'}
                            </Button>
                        ) : null}
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={() => setDeleting(true)}
                        >
                            Vermerk löschen
                        </Button>
                    </div>
                    {error ? (
                        <Alert variant="destructive" announce>
                            {error}
                        </Alert>
                    ) : null}
                    {password ? (
                        <Alert variant="info" title="Passwort für die Eltern">
                            <p>{result}</p>
                            <p className="mt-2">
                                Passwort:{' '}
                                <span className="font-mono text-lg font-semibold tracking-wider">
                                    {password.match(/.{1,4}/g)?.join(' ')}
                                </span>
                            </p>
                            <p className="mt-2 text-sm">
                                Ohne Leerzeichen eingeben. Geben Sie das
                                Passwort den Eltern jetzt mündlich oder auf
                                Papier. Es wird nicht gespeichert und ist nach
                                dem Verlassen der Seite nicht mehr sichtbar.
                                Geht es verloren, senden Sie das PDF erneut (mit
                                neuem Passwort).
                            </p>
                        </Alert>
                    ) : null}
                </>
            )}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="PDF an die Eltern senden?"
                description="Das PDF geht mit Passwort an die gewählten Personen. Das Passwort erscheint danach einmal hier."
                confirmLabel="Senden"
                onConfirm={() => void send()}
            >
                <MailPreview mails={[{ template: 'entscheid-pdf' }]} />
            </AlertDialog>
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="Vermerk löschen?"
                description="Ohne Vermerk lässt sich das PDF nicht per E-Mail senden."
                confirmLabel="Vermerk löschen"
                onConfirm={() => router.delete(url, { preserveScroll: true })}
            />
        </div>
    );
}
