import { Link, router } from '@inertiajs/react';
import { Alert, AlertDialog, Button, buttonClasses } from '@eduksx/ui';
import { useState } from 'react';

export type Agreement = {
    /** Angaben der Gemeinde oder der Schule, die in der Vorlage vorkommen und leer sind */
    missing: string[];
    /** offene Punkte der Vorlage («[OFFEN: …]») */
    open: string[];
    /** weshalb sich die Vereinbarung nicht senden lässt; null = senden möglich */
    blocked: string | null;
    sent_at: string | null;
    can_edit_template: boolean;
};

/**
 * Vereinbarung mit einer Primarschulgemeinde (#585): PDF oder Word aus der Vorlage herunterladen oder an die
 * Funktions-E-Mail senden. Es gelten die gespeicherten Angaben; mit offenen Punkten entsteht nur ein Entwurf.
 */
export default function AgreementActions({
    base,
    email,
    agreement,
    unsaved,
    error,
}: {
    base: string;
    email: string;
    agreement: Agreement;
    unsaved: boolean;
    error?: string;
}) {
    const [confirm, setConfirm] = useState(false);
    const [sending, setSending] = useState(false);
    // z. B. «Beigezogene Dritte mit Zweck und Ort (Einstellungen)»
    const inSettings = agreement.missing.some((label) =>
        label.includes('(Einstellungen)'),
    );
    const draft = agreement.missing.length > 0 || agreement.open.length > 0;

    return (
        <div className="flex flex-col gap-3">
            {error ? <Alert variant="destructive">{error}</Alert> : null}
            {draft ? (
                <Alert variant="warning" title="Noch ein Entwurf">
                    {agreement.missing.length > 0 ? (
                        <p>
                            Es fehlt: {agreement.missing.join('; ')}.{' '}
                            {!inSettings ? null : agreement.can_edit_template ? (
                                <Link
                                    href="/admin/einstellungen"
                                    className="font-medium underline underline-offset-4"
                                >
                                    Einstellungen öffnen
                                </Link>
                            ) : (
                                'Angaben aus den Einstellungen erfasst die Administration.'
                            )}
                        </p>
                    ) : null}
                    {agreement.open.length > 0 ? (
                        <p>
                            {agreement.open.length === 1
                                ? 'Die Vorlage enthält 1 offenen Punkt. '
                                : `Die Vorlage enthält ${agreement.open.length} offene Punkte. `}
                            {agreement.can_edit_template ? (
                                <Link
                                    href="/admin/mail/dokumente/vereinbarung-primar"
                                    className="font-medium underline underline-offset-4"
                                >
                                    Vorlage bearbeiten
                                </Link>
                            ) : (
                                'Die Administration kann sie in der Vorlage ergänzen.'
                            )}
                        </p>
                    ) : null}
                </Alert>
            ) : null}
            <div className="flex flex-wrap items-center gap-3">
                <a
                    href={`${base}/vereinbarung.pdf`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    {draft ? 'Entwurf als PDF' : 'PDF herunterladen'}
                </a>
                <a
                    href={`${base}/vereinbarung.docx`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    {draft ? 'Entwurf als Word' : 'Word herunterladen'}
                </a>
                <Button
                    type="button"
                    variant="outline"
                    loading={sending}
                    disabled={agreement.blocked !== null || unsaved}
                    aria-describedby="vereinbarung-hinweis"
                    onClick={() => setConfirm(true)}
                >
                    Per E-Mail senden
                </Button>
            </div>
            <p
                id="vereinbarung-hinweis"
                className="text-sm text-muted-foreground"
            >
                {unsaved
                    ? 'Es gibt ungespeicherte Änderungen. Bitte zuerst speichern, die Dateien enthalten nur gespeicherte Angaben.'
                    : (agreement.blocked ?? `Geht an ${email}.`)}
                {agreement.sent_at
                    ? ` Zuletzt gesendet am ${new Date(
                          agreement.sent_at,
                      ).toLocaleString('de-CH', {
                          dateStyle: 'medium',
                          timeStyle: 'short',
                          timeZone: 'Europe/Zurich',
                      })}.`
                    : ''}
            </p>
            <AlertDialog
                open={confirm}
                onOpenChange={setConfirm}
                title="Vereinbarung senden?"
                description={`Die Vereinbarung geht als PDF an ${email}.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    setConfirm(false);
                    router.post(
                        `${base}/vereinbarung/senden`,
                        { email },
                        {
                            preserveScroll: true,
                            onStart: () => setSending(true),
                            onFinish: () => setSending(false),
                        },
                    );
                }}
            />
        </div>
    );
}
