import { router } from '@inertiajs/react';
import {
    Alert,
    Button,
    Dialog,
    Spinner,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Mail } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { useLoaded } from '@/hooks/use-loaded';
import { plural } from '@/lib/class-review';
import { kinder } from '@/lib/kinder';
import type { SignatureReminderPreview, Signatures } from '@/types/allocation';

const REASONS: Record<
    SignatureReminderPreview['excluded'][number]['reason'],
    string
> = {
    no_link: 'Kein gültiger Zugang der Klassenlehrperson',
    reminded: 'Heute schon erinnert',
};

/**
 * «Ausstehende Unterschriften erinnern» (#326, #758): Die Erinnerung geht an die Klassenlehrpersonen, nicht an die Eltern. Vor dem
 * Versand stehen Empfängerinnen und Empfänger, Ausgelassene mit Grund und der Text der E-Mail.
 */
export function SignatureReminder({
    roundId,
    signatures,
}: {
    roundId: string;
    signatures: Signatures;
}) {
    const [open, setOpen] = useState(false);

    if (signatures.missing === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <Button
                variant="outline"
                disabled={signatures.blocked !== null}
                aria-describedby={
                    signatures.blocked !== null
                        ? 'erinnerung-gesperrt'
                        : undefined
                }
                onClick={() => setOpen(true)}
            >
                <Mail className="size-4" aria-hidden />
                Ausstehende Unterschriften erinnern
            </Button>
            {signatures.blocked !== null ? (
                <p
                    id="erinnerung-gesperrt"
                    className="min-w-0 flex-1 basis-72 text-sm text-muted-foreground"
                >
                    {signatures.blocked}
                </p>
            ) : null}
            {open ? (
                <ReminderDialog
                    url={`/verwaltung/einschulungen/${roundId}/erinnerungen-unterschriften`}
                    onClose={() => setOpen(false)}
                />
            ) : null}
        </div>
    );
}

function ReminderDialog({
    url,
    onClose,
}: {
    url: string;
    onClose: () => void;
}) {
    const preview = useLoaded<SignatureReminderPreview>(url);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const count = preview?.recipients.length ?? 0;

    return (
        <Dialog
            open
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            size="lg"
            title="Ausstehende Unterschriften erinnern"
            description="Die Klassenlehrpersonen erhalten eine E-Mail mit der Anzahl fehlender Unterschriften, ohne Kindernamen. Eltern erhalten nichts."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={busy}
                        disabled={!preview || count === 0 || error !== null}
                        onClick={() => {
                            setBusy(true);
                            router.post(
                                url,
                                { expected: preview?.key ?? '' },
                                {
                                    preserveScroll: true,
                                    onSuccess: onClose,
                                    onError: (errors) =>
                                        setError(
                                            Object.values(errors)[0] ??
                                                'Der Versand ist nicht gelungen.',
                                        ),
                                    onFinish: () => setBusy(false),
                                },
                            );
                        }}
                    >
                        {count === 0
                            ? 'Erinnerung versenden'
                            : `${plural(count, 'Erinnerung', 'Erinnerungen')} versenden`}
                    </Button>
                </>
            }
        >
            {error !== null ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            {preview === undefined ? (
                <Spinner label="Vorschau wird geladen" />
            ) : preview === null ? (
                <Alert variant="destructive">
                    Die Vorschau ist zurzeit nicht erreichbar. Bitte später
                    erneut öffnen.
                </Alert>
            ) : (
                <PreviewContent preview={preview} />
            )}
        </Dialog>
    );
}

function PreviewContent({ preview }: { preview: SignatureReminderPreview }) {
    return (
        <div className="flex flex-col gap-6">
            <Table scrollLabel="Empfängerinnen und Empfänger">
                <TableCaption>
                    Empfängerinnen und Empfänger ({preview.recipients.length})
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Klasse</TableHead>
                        <TableHead>Lehrperson</TableHead>
                        <TableHead>Offen</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {preview.recipients.length === 0 ? (
                        <TableEmpty colSpan={3}>
                            Zurzeit erhält niemand eine Erinnerung.
                        </TableEmpty>
                    ) : (
                        preview.recipients.map((r) => (
                            <TableRow key={r.key}>
                                <TableCell>
                                    {r.class}, {r.school}
                                </TableCell>
                                <TableCell>
                                    {r.name}
                                    <span className="block text-sm wrap-anywhere text-muted-foreground">
                                        {r.email}
                                    </span>
                                </TableCell>
                                <TableCell>{kinder(r.missing)}</TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            {preview.excluded.length > 0 ? (
                <Table scrollLabel="Ohne Erinnerung">
                    <TableCaption>
                        Ohne Erinnerung ({preview.excluded.length})
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Klasse</TableHead>
                            <TableHead>Lehrperson</TableHead>
                            <TableHead>Grund</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {preview.excluded.map((e) => (
                            <TableRow key={e.key}>
                                <TableCell>
                                    {e.class}, {e.school}
                                </TableCell>
                                <TableCell>{e.name ?? '–'}</TableCell>
                                <TableCell>{REASONS[e.reason]}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            ) : null}
            {preview.mail !== null ? (
                <section aria-labelledby="erinnerung-mail">
                    <h3 id="erinnerung-mail" className="font-semibold">
                        E-Mail am Beispiel der ersten Lehrperson
                    </h3>
                    <div className="mt-2 rounded-lg border border-border bg-muted/40 p-4 text-sm wrap-anywhere">
                        <p className="font-semibold">{preview.mail.subject}</p>
                        <p className="mt-3 whitespace-pre-line">
                            {preview.mail.body}
                        </p>
                    </div>
                </section>
            ) : null}
        </div>
    );
}
