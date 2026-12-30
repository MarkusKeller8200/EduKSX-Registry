import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Badge, Button } from '@eduksx/ui';
import { useState } from 'react';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { CONTACTS_HIDDEN_SHEET } from '@/lib/dossier-text';
import { formatDate } from '@/types/shared';

export type SignedOriginal = {
    id: string;
    document: string;
    label: string;
    source_label: string;
    version: number;
    /** Code auf dem Blatt; null bei Deepsign */
    code: string | null;
    signed_on: string;
    /** null: gilt */
    superseded_on: string | null;
    delete_after: string;
    /** null: ohne Recht auf die Angaben, die auf dem Blatt stehen */
    url: string | null;
};

/**
 * Unterschriebene Blätter eines Kindes im Original (#833): das geltende und nach einer Korrektur die ersetzten, je mit Fassung und
 * Löschdatum. Ersetzte lassen sich einzeln löschen.
 */
export function SignedOriginals({
    studentId,
    sheets,
    canDelete,
    contactProtected,
    contactsHidden,
}: {
    studentId: string;
    sheets: SignedOriginal[];
    canDelete: boolean;
    contactProtected: boolean;
    /** Kontaktangaben geschützt und für diese Rolle nicht sichtbar (#999) */
    contactsHidden: boolean;
}) {
    const [asked, setAsked] = useState<SignedOriginal | null>(null);
    const [error, setError] = useState<string | null>(null);

    return (
        <>
            {error !== null ? (
                <Alert variant="destructive">{error}</Alert>
            ) : null}
            {contactProtected && sheets.some((s) => s.url !== null) ? (
                <Alert variant="warning">
                    Kontaktangaben geschützt: Ein unterschriebenes Blatt kann
                    Adresse, Telefon und E-Mail beider Eltern zeigen. Bitte
                    nicht weitergeben.
                </Alert>
            ) : null}
            <ul className="flex flex-col divide-y divide-border">
                {sheets.map((sheet) => {
                    const name = `${sheet.label}, Fassung ${sheet.version}`;

                    return (
                        <li
                            key={sheet.id}
                            className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0"
                        >
                            <div className="min-w-0 flex-1 basis-64">
                                <span className="flex flex-wrap items-center gap-2">
                                    {name}
                                    <Badge
                                        variant={
                                            sheet.superseded_on === null
                                                ? 'success'
                                                : 'secondary'
                                        }
                                    >
                                        {sheet.superseded_on === null
                                            ? 'Gilt'
                                            : 'Ersetzt'}
                                    </Badge>
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {sheet.source_label},{' '}
                                    {formatDate(sheet.signed_on)}
                                    {sheet.code !== null
                                        ? `, Code ${sheet.code}`
                                        : ''}
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {sheet.superseded_on !== null
                                        ? `Ersetzt am ${formatDate(sheet.superseded_on)}, wird`
                                        : 'Wird'}{' '}
                                    gelöscht am {formatDate(sheet.delete_after)}
                                </span>
                                {sheet.url === null && contactsHidden ? (
                                    <span className="block text-sm">
                                        {CONTACTS_HIDDEN_SHEET}
                                    </span>
                                ) : null}
                            </div>
                            <div className="grid w-full auto-cols-fr grid-flow-col gap-2 sm:w-auto">
                                {sheet.url !== null ? (
                                    <PdfPreviewLink
                                        href={sheet.url}
                                        subject={name}
                                        label="Ansehen"
                                    />
                                ) : null}
                                {canDelete && sheet.superseded_on !== null ? (
                                    <Button
                                        variant="outline"
                                        onClick={() => setAsked(sheet)}
                                    >
                                        Löschen
                                        <span className="sr-only">
                                            : {name}
                                        </span>
                                    </Button>
                                ) : null}
                            </div>
                        </li>
                    );
                })}
            </ul>
            <AlertDialog
                open={asked !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setAsked(null);
                    }
                }}
                title="Ersetztes Blatt löschen?"
                description={`«${asked?.label ?? ''}, Fassung ${asked?.version ?? ''}» wird endgültig gelöscht. Kopien auf Papier oder im Escola-Dossier löscht die Schule selbst. In Sicherungen bleibt das Blatt, bis sie ablaufen.`}
                tone="destructive"
                confirmLabel="Löschen"
                onConfirm={() => {
                    if (asked === null) {
                        return;
                    }
                    setError(null);
                    router.delete(
                        `/verwaltung/kinder/${studentId}/unterschriebene-blaetter/${asked.id}`,
                        {
                            preserveScroll: true,
                            onError: (errors) =>
                                setError(Object.values(errors)[0] ?? null),
                        },
                    );
                    setAsked(null);
                }}
            />
        </>
    );
}
