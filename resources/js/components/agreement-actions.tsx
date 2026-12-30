import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Badge, Button, buttonClasses } from '@eduksx/ui';
import { ButtonRow, TextButton } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    CircleCheck,
    Clock,
    Download,
    FileText,
    Pencil,
    Send,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import type {
    DetailSection,
    Municipality,
} from '@/components/municipality-details';
import { TextLink } from '@/components/text-link';
import { formatDate } from '@/types/shared';

export type Agreement = {
    /** Angaben der Gemeinde oder der Schule, die in der Vorlage vorkommen und leer sind */
    missing: string[];
    /** Platzhalter zu `missing`, gleiche Reihenfolge */
    missing_keys: string[];
    /** offene Punkte der Vorlage («[OFFEN: …]») */
    open: string[];
    /** weshalb sich die Vereinbarung nicht senden lässt; null = senden möglich */
    blocked: string | null;
    sent_at: string | null;
    can_edit_template: boolean;
};

/** Wo sich eine fehlende Angabe ergänzen lässt; ohne Eintrag gehört sie zu den Einstellungen bzw. zur Einschulung. */
const OWN: Record<string, DetailSection> = {
    gemeinde_strasse: 'anschrift',
    gemeinde_plz_ort: 'anschrift',
    gemeinde_email: 'kontakt',
    gemeinde_telefon: 'kontakt',
};

/** Anzahl der Angaben und offenen Punkte, die vor dem Versand fehlen */
const gaps = (agreement: Agreement): number =>
    agreement.missing.length + agreement.open.length;

/**
 * Braucht die Vereinbarung etwas? Ist sie unterzeichnet, ist der Schritt erledigt: Was für einen neuen Versand fehlt,
 * steht dann nur als Hinweis da, nicht als Warnung.
 */
export const agreementNeedsAction = (
    municipality: Municipality,
    agreement: Agreement,
): boolean =>
    !municipality.archived &&
    !municipality.has_agreement &&
    agreement.blocked !== null;

function gapText(count: number): string {
    return count === 1 ? '1 Angabe fehlt.' : `${count} Angaben fehlen.`;
}

function sentText(sentAt: string): string {
    return new Date(sentAt).toLocaleString('de-CH', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Europe/Zurich',
    });
}

function Status({
    municipality,
    agreement,
}: {
    municipality: Municipality;
    agreement: Agreement;
}) {
    const [icon, text] = municipality.has_agreement
        ? [
              <CircleCheck key="i" className="text-success" />,
              municipality.agreement_signed_on === ''
                  ? 'Unterzeichnet'
                  : `Unterzeichnet am ${formatDate(municipality.agreement_signed_on)}`,
          ]
        : [
              <Clock key="i" className="text-muted-foreground" />,
              agreement.sent_at !== null
                  ? `Gesendet am ${sentText(agreement.sent_at)}, noch nicht unterzeichnet`
                  : 'Noch nicht unterzeichnet',
          ];

    return (
        <p className="flex items-start gap-2.5 [&_svg]:mt-0.5 [&_svg]:size-5 [&_svg]:shrink-0">
            <span aria-hidden className="contents">
                {icon}
            </span>
            {text}
        </p>
    );
}

/** Auffälliger Kasten «Versand blockiert» mit dem Weg zur Lösung */
function Blocked({ text, children }: { text: string; children?: ReactNode }) {
    return (
        <div className="flex gap-3 rounded-lg border border-value-amber-border bg-value-amber-soft p-4 text-foreground">
            <TriangleAlert
                className="mt-0.5 size-5 shrink-0 text-value-amber-foreground"
                aria-hidden
            />
            <div className="flex min-w-0 flex-col gap-1">
                <p className="font-semibold">Versand blockiert</p>
                <p className="text-sm">{text}</p>
                {children}
            </div>
        </div>
    );
}

function Downloads({ base, draft }: { base: string; draft: boolean }) {
    return (
        <ButtonRow className="*:gap-1.5 *:px-1 sm:w-full">
            <PdfPreviewLink
                href={`${base}/vereinbarung.pdf?vorschau=1`}
                subject="Vereinbarung"
            />
            {(['PDF', 'Word'] as const).map((format) => (
                <a
                    key={format}
                    href={`${base}/vereinbarung.${format === 'PDF' ? 'pdf' : 'docx'}`}
                    aria-label={`Vereinbarung als ${format} herunterladen${draft ? ' (Entwurf)' : ''}`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    <Download aria-hidden />
                    {format}
                </a>
            ))}
        </ButtonRow>
    );
}

/** Statuskarte neben den Schulhäusern: Stand, Handlungsbedarf, Dokumente (#585). */
export function AgreementCard({
    base,
    municipality,
    agreement,
    onDetails,
}: {
    base: string;
    municipality: Municipality;
    agreement: Agreement;
    /** Reiter «Vereinbarung» öffnen */
    onDetails: () => void;
}) {
    const count = gaps(agreement);
    const action = agreementNeedsAction(municipality, agreement);
    const link = (
        <TextButton className="w-fit" onClick={onDetails}>
            {count > 0 ? 'Angaben ergänzen' : 'Vereinbarung öffnen'}
        </TextButton>
    );

    return (
        <section
            aria-labelledby="vereinbarung-karte"
            className="flex flex-col gap-5 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6"
        >
            <h2
                id="vereinbarung-karte"
                className="flex items-center gap-3 text-xl font-semibold"
            >
                <FileText className="size-6 text-primary-mark" aria-hidden />
                Vereinbarung
            </h2>
            <Status municipality={municipality} agreement={agreement} />
            {action ? (
                <Blocked
                    text={
                        count > 0 ? gapText(count) : (agreement.blocked ?? '')
                    }
                >
                    <span className="flex items-center gap-1.5">
                        {link}
                        <ArrowRight className="size-4 text-link" aria-hidden />
                    </span>
                </Blocked>
            ) : count > 0 && !municipality.archived ? (
                <div className="text-sm text-muted-foreground">
                    <p>Für einen neuen Versand: {gapText(count)}</p>
                    {link}
                </div>
            ) : (
                link
            )}
            <Downloads base={base} draft={count > 0} />
        </section>
    );
}

/** Rückfrage und Versand der Vereinbarung an die Funktions-E-Mail */
function useAgreementSend(base: string, email: string, name: string) {
    const [confirm, setConfirm] = useState(false);
    const [sending, setSending] = useState(false);

    return {
        ask: () => setConfirm(true),
        sending,
        dialog: (
            <AlertDialog
                open={confirm}
                onOpenChange={setConfirm}
                title="Vereinbarung senden?"
                description={`Das PDF geht an ${email}.`}
                confirmLabel="Senden"
                onConfirm={() => {
                    setConfirm(false);
                    router.post(
                        `${base}/vereinbarung/senden`,
                        // Der Server sendet nur, wenn die Adresse noch dieselbe ist
                        { email },
                        {
                            preserveScroll: true,
                            onStart: () => setSending(true),
                            onFinish: () => setSending(false),
                        },
                    );
                }}
            >
                <div className="flex flex-wrap items-start gap-3">
                    <MailPreview
                        mails={[
                            {
                                template: 'vereinbarung-primar',
                                values: { gemeinde: name },
                            },
                        ]}
                    />
                    <PdfPreviewLink
                        href={`${base}/vereinbarung.pdf?vorschau=1`}
                        subject="Vereinbarung, Beilage der E-Mail"
                    />
                </div>
            </AlertDialog>
        ),
    };
}

/** Was in der Vereinbarung noch fehlt, mit dem Weg zur Stelle */
function AgreementGaps({
    municipality,
    agreement,
    onEdit,
}: {
    municipality: Municipality;
    agreement: Agreement;
    onEdit: (section: DetailSection) => void;
}) {
    return (
        <div className="flex flex-col gap-2">
            <h3 className="font-medium">Das fehlt noch</h3>
            <ul className="flex flex-col divide-y divide-border rounded-lg border border-border">
                {agreement.missing.map((label, index) => {
                    const key = agreement.missing_keys[index];
                    const section = OWN[key];

                    return (
                        <li
                            key={key}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 text-sm"
                        >
                            <span className="min-w-0 flex-1 basis-48">
                                {label}
                            </span>
                            {section !== undefined ? (
                                <TextButton
                                    className="w-fit"
                                    disabled={municipality.archived}
                                    aria-label={`Ergänzen: ${label}`}
                                    onClick={() => onEdit(section)}
                                >
                                    Ergänzen
                                </TextButton>
                            ) : key === 'schuljahr' ? (
                                <span className="text-muted-foreground">
                                    aus der Einschulung
                                </span>
                            ) : agreement.can_edit_template ? (
                                <TextLink
                                    href="/admin/einstellungen"
                                    aria-label={`Einstellungen öffnen: ${label}`}
                                >
                                    Einstellungen
                                </TextLink>
                            ) : (
                                <span className="text-muted-foreground">
                                    durch die Administration
                                </span>
                            )}
                        </li>
                    );
                })}
                {agreement.open.length > 0 ? (
                    <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 text-sm">
                        <span className="min-w-0 flex-1 basis-48">
                            {agreement.open.length === 1
                                ? '1 offener Punkt in der Vorlage'
                                : `${agreement.open.length} offene Punkte in der Vorlage`}
                        </span>
                        {agreement.can_edit_template ? (
                            <TextLink href="/admin/mail/dokumente/vereinbarung-primar">
                                Vorlage bearbeiten
                            </TextLink>
                        ) : (
                            <span className="text-muted-foreground">
                                durch die Administration
                            </span>
                        )}
                    </li>
                ) : null}
            </ul>
        </div>
    );
}

/**
 * Reiter «Vereinbarung» (#585): PDF oder Word aus der Vorlage herunterladen oder an die Funktions-E-Mail senden, dazu
 * Datum und Ablageort der unterzeichneten Fassung. Mit offenen Punkten entsteht nur ein Entwurf.
 */
export function AgreementPanel({
    base,
    municipality,
    agreement,
    error,
    onEdit,
}: {
    base: string;
    municipality: Municipality;
    agreement: Agreement;
    error?: string;
    onEdit: (section: DetailSection) => void;
}) {
    const { ask, sending, dialog } = useAgreementSend(
        base,
        municipality.contact_email,
        municipality.name,
    );
    const draft = gaps(agreement) > 0;

    return (
        <div className="grid items-start gap-6 lg:grid-cols-2">
            <section
                aria-labelledby="vereinbarung-dokument"
                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6"
            >
                <h2
                    id="vereinbarung-dokument"
                    className="flex flex-wrap items-center gap-3 text-xl font-semibold"
                >
                    Dokument
                    {draft ? <Badge variant="warning">Entwurf</Badge> : null}
                </h2>
                {error ? <Alert variant="destructive">{error}</Alert> : null}
                {draft ? (
                    <AgreementGaps
                        municipality={municipality}
                        agreement={agreement}
                        onEdit={onEdit}
                    />
                ) : null}
                <Downloads base={base} draft={draft} />
                <div className="flex flex-col items-start gap-2 border-t border-border pt-4">
                    <Button
                        variant="outline"
                        loading={sending}
                        disabled={agreement.blocked !== null}
                        aria-describedby="vereinbarung-hinweis"
                        onClick={ask}
                    >
                        <Send aria-hidden />
                        Per E-Mail senden …
                    </Button>
                    <p
                        id="vereinbarung-hinweis"
                        className="text-sm text-muted-foreground"
                    >
                        {agreement.blocked ??
                            `Geht an ${municipality.contact_email}.`}
                        {agreement.sent_at !== null
                            ? ` Zuletzt gesendet am ${sentText(agreement.sent_at)}.`
                            : ''}
                    </p>
                    {agreement.blocked !== null &&
                    !draft &&
                    !municipality.archived ? (
                        <TextButton onClick={() => onEdit('kontakt')}>
                            Kontakt bearbeiten
                        </TextButton>
                    ) : null}
                </div>
            </section>
            <section
                aria-labelledby="vereinbarung-unterzeichnung"
                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6"
            >
                <h2
                    id="vereinbarung-unterzeichnung"
                    className="text-xl font-semibold"
                >
                    Unterzeichnung
                </h2>
                <Status municipality={municipality} agreement={agreement} />
                {municipality.has_agreement ? (
                    <dl className="text-sm">
                        <dt className="text-muted-foreground">Ablageort</dt>
                        <dd className="wrap-anywhere">
                            {municipality.agreement_location ||
                                'nicht angegeben'}
                        </dd>
                    </dl>
                ) : null}
                <TextButton
                    className="w-fit"
                    icon={<Pencil />}
                    onClick={() => onEdit('vereinbarung')}
                >
                    {municipality.has_agreement
                        ? 'Unterzeichnung bearbeiten'
                        : 'Unterzeichnung erfassen'}
                </TextButton>
            </section>
            {dialog}
        </div>
    );
}

/**
 * Abschnitt «Vereinbarung» im Stil «Klassisch»: dieselben Schritte wie `AgreementPanel`, ohne Karten. Datum und Ablageort
 * stehen darunter als Felder auf der Seite.
 */
export function AgreementClassic({
    base,
    municipality,
    agreement,
    unsaved,
    error,
    onEdit,
}: {
    base: string;
    municipality: Municipality;
    agreement: Agreement;
    /** ungespeicherte Eingaben auf der Seite: Die Dateien enthielten sie nicht */
    unsaved: boolean;
    error?: string;
    onEdit: (section: DetailSection) => void;
}) {
    const { ask, sending, dialog } = useAgreementSend(
        base,
        municipality.contact_email,
        municipality.name,
    );
    const draft = gaps(agreement) > 0;

    return (
        <div className="flex flex-col gap-4">
            {error ? <Alert variant="destructive">{error}</Alert> : null}
            <Status municipality={municipality} agreement={agreement} />
            {draft ? (
                <AgreementGaps
                    municipality={municipality}
                    agreement={agreement}
                    onEdit={onEdit}
                />
            ) : null}
            <ButtonRow className="sm:w-fit">
                <PdfPreviewLink
                    href={`${base}/vereinbarung.pdf?vorschau=1`}
                    subject="Vereinbarung"
                />
                {(['PDF', 'Word'] as const).map((format) => (
                    <a
                        key={format}
                        href={`${base}/vereinbarung.${format === 'PDF' ? 'pdf' : 'docx'}`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        <Download aria-hidden />
                        {draft
                            ? `Entwurf als ${format}`
                            : `${format} herunterladen`}
                    </a>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    loading={sending}
                    disabled={agreement.blocked !== null || unsaved}
                    aria-describedby="vereinbarung-hinweis"
                    onClick={ask}
                >
                    <Send aria-hidden />
                    Per E-Mail senden …
                </Button>
            </ButtonRow>
            <p
                id="vereinbarung-hinweis"
                className="text-sm text-muted-foreground"
            >
                {unsaved
                    ? 'Es gibt ungespeicherte Änderungen. Bitte zuerst speichern, die Dateien enthalten nur gespeicherte Angaben.'
                    : (agreement.blocked ??
                      `Geht an ${municipality.contact_email}.`)}
                {agreement.sent_at !== null
                    ? ` Zuletzt gesendet am ${sentText(agreement.sent_at)}.`
                    : ''}
            </p>
            {dialog}
        </div>
    );
}
