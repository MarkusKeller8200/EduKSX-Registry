import { Alert, Button } from '@eduksx/ui';
import { UserRound } from '@eduksx/ui/lucide';
import { SigneeList } from '@/components/signature-status';
import type { TransitionFormProps } from '@/types/transition-form';
import type { SignatureDocument } from '@/types/transition-form';
import { formatDate } from '@/types/shared';

/** Vor Ort fertig und kein digitaler Auftrag: nichts mehr zu versenden */
export const signedOnsite = (doc: SignatureDocument): boolean =>
    doc.onsite_signed_on !== null && !doc.active;

/** Aufzählung «A», «A und B», «A, B und C». */
export function joinLabels(labels: string[]): string {
    if (labels.length < 2) {
        return labels.join('');
    }
    return `${labels.slice(0, -1).join(', ')} und ${labels[labels.length - 1]}`;
}

/**
 * Einleitung zur digitalen Unterschrift je Variante (#124, M6): Formular der Sekundarschule oder Zuteilungsentscheide
 * (ohne Formular bei Nichteinigung ZE1 und ZE2 als zwei Dokumente), mit oder ohne Rückseite.
 */
function signatureIntro(
    schoolForm: boolean,
    specialNeedsPage: boolean,
    secondDecision: boolean,
): string {
    const documents = schoolForm
        ? ['das Formular']
        : secondDecision
          ? ['der Zuteilungsentscheid 1', 'der Zuteilungsentscheid 2']
          : ['der Zuteilungsentscheid 1'];
    if (specialNeedsPage) {
        documents.push('die Beilage «Fördermassnahmen»');
    }
    const verb = documents.length > 1 ? 'werden' : 'wird';
    const separate = documents.length > 1 ? ', je als eigenes Dokument' : '';
    const notes = [
        `Über Deepsign unterschrieben ${verb} ${joinLabels(documents)}${separate}.`,
    ];
    if (!schoolForm && secondDecision) {
        notes.push(
            'Den Zuteilungsentscheid 2 unterschreiben zusätzlich die Lehrperson der Sekundarschule und die Schulleitung.',
        );
    }
    if (specialNeedsPage) {
        notes.push(
            'Die Beilage «Fördermassnahmen» unterschreiben nur Sie und die Eltern.',
        );
    }
    notes.push('Alle erhalten die Einladung per E-Mail von Deepsign.');
    return notes.join(' ');
}

/** Stand der Unterschriften für den Kopf und die Karte, unabhängig vom Stand des Formulars (#919). */
export function signatureStateOf(
    signed: boolean,
    signature: TransitionFormProps['signature'],
    onsite: TransitionFormProps['onsite'],
): { label: string; variant: 'success' | 'info' | 'warning' } {
    if (signed) {
        return { label: 'vollständig', variant: 'success' };
    }
    if (signature.documents.some((d) => d.active)) {
        return { label: 'versendet', variant: 'info' };
    }

    return onsite.documents.some((d) => d.signers.some((s) => s.signed))
        ? { label: 'unvollständig', variant: 'warning' }
        : { label: 'noch offen', variant: 'warning' };
}

/** Wer die Einladung erhält: Name, Funktion und Adresse zur Kontrolle vor dem Versand. */
function Recipients({
    recipients,
}: {
    recipients: SignatureDocument['recipients'];
}) {
    return (
        <ul
            aria-label="Empfänger:innen"
            className="flex flex-col divide-y divide-border text-sm"
        >
            {recipients.map((r, i) => (
                <li
                    key={i}
                    className="grid grid-cols-[1.25rem_1fr] items-center gap-x-3 py-2 sm:grid-cols-[1.25rem_1fr_1fr_1.5fr]"
                >
                    <UserRound
                        aria-hidden
                        className="size-5 text-muted-foreground"
                    />
                    <span className="min-w-0 font-medium wrap-anywhere">
                        {r.name}
                    </span>
                    <span className="max-sm:col-start-2">{r.role_label}</span>
                    <span className="min-w-0 wrap-anywhere text-muted-foreground max-sm:col-start-2">
                        {r.email}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** Digitale Unterschrift mit DeepSign im Schritt «Abschluss» (Inhalt ohne Titel). */
export function DigitalSignatures({
    signature,
    combinedForm,
    specialNeedsRequired,
    locked,
    errors,
    onSend,
    onSendAgain,
}: {
    signature: TransitionFormProps['signature'];
    /** gemeinsames Dokument «Formular» (Blätter vor V8) */
    combinedForm: boolean;
    specialNeedsRequired: boolean;
    locked: boolean;
    errors: Record<string, string | undefined>;
    /** null: der Knopf steht in der Leiste am unteren Rand oder es gibt nichts zu senden */
    onSend: (() => void) | null;
    /** schon vor Ort unterschrieben, zusätzlich digital */
    onSendAgain: (() => void) | null;
}) {
    const ready = signature.documents.filter(
        (d) => !d.active && d.problems.length === 0,
    );

    return (
        <>
            <p className="text-sm">
                {signatureIntro(
                    combinedForm,
                    specialNeedsRequired,
                    signature.documents.some((d) => d.kind === 'ze2'),
                )}
            </p>
            {signature.test_mode ? (
                <Alert variant="info">
                    Testbetrieb: Alle Einladungen gehen an die Test-Empfängerin
                    der Schule, nicht an die unten genannten Adressen.
                </Alert>
            ) : null}
            {errors.signature ? (
                <Alert variant="destructive" announce>
                    {errors.signature}
                </Alert>
            ) : null}
            {signature.documents.map((doc) => (
                <div
                    key={doc.kind}
                    className="flex flex-col gap-2 rounded-md border border-border p-4"
                >
                    <h4 className="font-medium">
                        {doc.label}
                        {doc.kind === 'form' && doc.includes_second_stage
                            ? ' (mit Zuteilungsentscheid 2)'
                            : ''}
                    </h4>
                    <p className="text-sm">
                        Stand:{' '}
                        {signedOnsite(doc)
                            ? `Bereits vor Ort unterschrieben am ${formatDate(doc.onsite_signed_on)}`
                            : doc.status_label}
                    </p>
                    {doc.failure ? (
                        <p className="text-sm">{doc.failure}</p>
                    ) : null}
                    {errors[`signature.${doc.kind}`] ? (
                        <Alert variant="destructive" announce>
                            {errors[`signature.${doc.kind}`]}
                        </Alert>
                    ) : null}
                    {doc.active ? (
                        <SigneeList signees={doc.signees} />
                    ) : signedOnsite(doc) &&
                      doc.problems.length === 0 ? null : (
                        <>
                            <Recipients recipients={doc.recipients} />
                            {doc.problems.length > 0 ? (
                                <Alert
                                    variant="warning"
                                    title={
                                        signedOnsite(doc)
                                            ? 'Nicht zusätzlich digital versendbar'
                                            : 'Nicht versendbar'
                                    }
                                >
                                    <ul className="list-disc pl-5">
                                        {doc.problems.map((p) => (
                                            <li key={p}>{p}</li>
                                        ))}
                                    </ul>
                                </Alert>
                            ) : null}
                        </>
                    )}
                </div>
            ))}
            {ready.length > 0 && locked ? (
                <p className="text-sm">
                    Die Frist ist abgelaufen. Den Versand zur Unterschrift
                    übernimmt die Verwaltung.
                </p>
            ) : null}

            {!locked && (onSend || onSendAgain) ? (
                <div className="flex flex-wrap gap-2">
                    {onSend ? (
                        <Button onClick={onSend}>
                            Zur Unterschrift senden
                        </Button>
                    ) : null}
                    {onSendAgain ? (
                        <Button variant="outline" onClick={onSendAgain}>
                            Zusätzlich digital unterschreiben lassen
                        </Button>
                    ) : null}
                </div>
            ) : null}
        </>
    );
}
