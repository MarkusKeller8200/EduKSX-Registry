import { router, useForm } from '@inertiajs/react';
import { AlertDialog, Button, Checkbox } from '@eduksx/ui';
import { useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { PageSection, SectionNote } from '@/components/page-layout';
import { formatDate } from '@/types/shared';

/** Eingabe einer Person ohne Brief (App\Transition\Parents\Pending\PendingInbox) */
export type PendingSubmission = {
    id: string;
    label: string;
    student_id: string;
    student: string;
    class_name: string;
    person: string;
    received_on: string;
    deleted_on: string;
    /** was die Person gesendet hat; leer ohne das Recht dazu */
    lines: string[];
    /** Grund, warum «Bestätigen» nicht geht */
    blocked: string | null;
};

/**
 * Eingaben ohne Brief (#1046, RO21 c): gelten erst, wenn die Schule sie mit der Person bestätigt hat. Person und Inhalt stehen erst
 * im Fenster zum Bestätigen. Ohne Eingaben erscheint nichts.
 */
export function PendingSubmissions({
    entries,
    statement,
    base,
}: {
    entries: PendingSubmission[];
    statement: string;
    base: string;
}) {
    const [open, setOpen] = useState<PendingSubmission | null>(null);
    if (entries.length === 0) {
        return null;
    }

    return (
        <PageSection
            title="Ohne Brief gesendet, noch nicht bestätigt"
            columns={1}
            description={
                <SectionNote>
                    Diese Eingaben gelten noch nicht. Fragen Sie die Person
                    persönlich oder über eine bereits bekannte Telefonnummer.
                </SectionNote>
            }
        >
            <ul className="flex flex-col gap-3">
                {entries.map((entry) => (
                    <li
                        key={entry.id}
                        className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3 last:border-b-0 last:pb-0"
                    >
                        <div className="min-w-0">
                            <p className="font-medium wrap-anywhere">
                                {entry.student}: {entry.label}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {entry.class_name} · Eingegangen am{' '}
                                {formatDate(entry.received_on)} · wird am{' '}
                                {formatDate(entry.deleted_on)} gelöscht
                            </p>
                            {entry.blocked ? (
                                <p className="text-sm">{entry.blocked}</p>
                            ) : null}
                        </div>
                        {entry.lines.length > 0 || entry.blocked === null ? (
                            <Button
                                variant="outline"
                                aria-label={`${entry.label} von ${entry.student} prüfen`}
                                onClick={() => setOpen(entry)}
                            >
                                Prüfen
                            </Button>
                        ) : null}
                    </li>
                ))}
            </ul>
            {open ? (
                <ConfirmSheet
                    key={open.id}
                    entry={open}
                    statement={statement}
                    url={`${base}/${open.id}`}
                    onClose={() => setOpen(null)}
                />
            ) : null}
        </PageSection>
    );
}

function ConfirmSheet({
    entry,
    statement,
    url,
    onClose,
}: {
    entry: PendingSubmission;
    statement: string;
    url: string;
    onClose: () => void;
}) {
    const form = useForm({ statement: false });
    const [discarding, setDiscarding] = useState(false);
    const [sending, setSending] = useState(false);

    return (
        <EditSheet
            open
            onClose={onClose}
            title={entry.label}
            description={`${entry.person}, für ${entry.student}`}
            changed={form.data.statement}
            loading={form.processing}
            saveLabel="Bestätigen"
            onSave={() =>
                form.post(`${url}/bestaetigen`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            {entry.lines.length > 0 ? (
                <ul className="flex flex-col gap-1">
                    {entry.lines.map((line) => (
                        <li
                            key={line}
                            className="wrap-anywhere whitespace-pre-wrap"
                        >
                            {line}
                        </li>
                    ))}
                </ul>
            ) : null}
            {entry.blocked ? (
                <p>{entry.blocked}</p>
            ) : (
                <Checkbox
                    label={statement}
                    checked={form.data.statement}
                    error={form.errors.statement}
                    onChange={(e) =>
                        form.setData('statement', e.target.checked)
                    }
                />
            )}
            <SheetError errors={form.errors} fields={['statement']} />
            <div>
                <Button
                    variant="outline"
                    loading={sending}
                    onClick={() => setDiscarding(true)}
                >
                    Verwerfen
                </Button>
            </div>
            <AlertDialog
                open={discarding}
                onOpenChange={setDiscarding}
                title="Eingabe verwerfen?"
                description="Die Eingabe gilt nicht und wird gelöscht. Die Person erfährt es nicht automatisch: Bitte sagen Sie es ihr."
                confirmLabel="Verwerfen"
                tone="destructive"
                onConfirm={() => {
                    setDiscarding(false);
                    router.post(
                        `${url}/verwerfen`,
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setSending(true),
                            onSuccess: onClose,
                            onFinish: () => setSending(false),
                        },
                    );
                }}
            />
        </EditSheet>
    );
}
