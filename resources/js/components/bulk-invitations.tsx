import { router } from '@inertiajs/react';
import {
    Alert,
    Button,
    Dialog,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Send } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { PageSection } from '@/components/page-layout';
import { plural } from '@/lib/class-review';
import type { BulkInvitations, ExclusionReason } from '@/types/class-review';

const REASONS: Record<ExclusionReason, string> = {
    not_reviewed: 'Prüfung der Schulgemeinde fehlt oder ist veraltet',
    no_teacher: 'Lehrperson fehlt',
    departed: 'Austritt gemeldet',
    invalid_email: 'Adresse fehlt oder ist ungültig',
    active_link: 'Hat schon einen gültigen Link',
};

/**
 * Sammelversand der Einladungen (#112, #690): nur an geprüfte Schulgemeinden, mit Vorschau der Empfängerinnen und Empfänger
 * und der ausgeschlossenen Klassen samt Grund.
 */
export function BulkInvitationsPanel({
    base,
    bulk,
    blocked,
}: {
    base: string;
    bulk: BulkInvitations;
    /** warum gerade nichts hinausgeht, oder null */
    blocked: string | null;
}) {
    const classic = useStil() === 'klassisch';
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const first = bulk.recipients.at(0);
    const waiting = bulk.skipped.not_reviewed;
    const text = [
        bulk.count > 0
            ? `${plural(bulk.count, 'Einladung', 'Einladungen')} bereit zum Versand.`
            : waiting === 0
              ? 'Keine Einladung offen.'
              : null,
        waiting > 0
            ? `${plural(waiting, 'Klasse wartet', 'Klassen warten')} auf die Prüfung ihrer Schulgemeinde.`
            : null,
        bulk.skipped.via_ident > 0
            ? `Ohne Link wegen EduKSX-Ident: ${bulk.skipped.via_ident}.`
            : null,
        blocked,
    ]
        .filter(Boolean)
        .join(' ');
    const button = (
        <Button
            disabled={bulk.count === 0 && bulk.excluded.length === 0}
            aria-describedby="sammelversand-stand"
            onClick={() => setOpen(true)}
        >
            Vorschau und Versand
        </Button>
    );

    return (
        <>
            {classic ? (
                <PageSection
                    id="sammelversand"
                    number={2}
                    title="Einladungen gesammelt versenden"
                    panel={false}
                    description={<p id="sammelversand-stand">{text}</p>}
                >
                    <div>{button}</div>
                </PageSection>
            ) : (
                <section
                    id="sammelversand"
                    aria-labelledby="sammelversand-titel"
                    className="flex scroll-mt-20 flex-wrap items-center gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
                >
                    <span
                        aria-hidden
                        className="flex size-14 shrink-0 items-center justify-center rounded-lg bg-secondary text-secondary-foreground"
                    >
                        <Send className="size-7" strokeWidth={1.5} />
                    </span>
                    <div className="min-w-56 flex-1">
                        <h2
                            id="sammelversand-titel"
                            className="text-xl font-semibold"
                        >
                            Einladungen an Lehrpersonen
                        </h2>
                        <p
                            id="sammelversand-stand"
                            className="text-muted-foreground"
                        >
                            {text}
                        </p>
                    </div>
                    {button}
                </section>
            )}
            <Dialog
                open={open}
                onOpenChange={setOpen}
                size="lg"
                title={
                    bulk.count === 0
                        ? 'Keine Einladung zu versenden'
                        : 'Einladungen versenden?'
                }
                description="Jede Lehrperson erhält eine E-Mail mit ihrem persönlichen Link, ohne Kindernamen. Bestehende Links bleiben gültig."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={busy}
                            disabled={blocked !== null || bulk.count === 0}
                            onClick={() => {
                                setBusy(true);
                                router.post(
                                    `${base}/einladungen`,
                                    { expected: bulk.count },
                                    {
                                        preserveScroll: true,
                                        onFinish: () => {
                                            setBusy(false);
                                            setOpen(false);
                                        },
                                    },
                                );
                            }}
                        >
                            {plural(bulk.count, 'Einladung', 'Einladungen')}{' '}
                            versenden
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-6">
                    {blocked ? (
                        <Alert variant="warning">{blocked}</Alert>
                    ) : null}
                    {first ? (
                        <MailPreview
                            mails={[
                                {
                                    template: 'zugang-klp',
                                    label: `Beispiel: ${first.name}, Klasse ${first.class}`,
                                    values: {
                                        name: first.name,
                                        klasse: first.class,
                                        schulhaus: first.school,
                                    },
                                },
                            ]}
                        />
                    ) : null}
                    <Table scrollLabel="Empfängerinnen und Empfänger">
                        <TableCaption>
                            Empfängerinnen und Empfänger ({bulk.count})
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Klasse</TableHead>
                                <TableHead>Lehrperson</TableHead>
                                <TableHead>Adresse</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {bulk.count === 0 ? (
                                <TableEmpty colSpan={3}>Keine.</TableEmpty>
                            ) : null}
                            {bulk.recipients.map((r) => (
                                <TableRow key={r.key}>
                                    <TableCell>
                                        {r.class}, {r.school}
                                        <span className="block text-sm text-muted-foreground">
                                            {r.municipality}
                                        </span>
                                    </TableCell>
                                    <TableCell>{r.name}</TableCell>
                                    <TableCell>{r.email}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <Table scrollLabel="Ausgeschlossene Klassen">
                        <TableCaption>
                            Ausgeschlossen ({bulk.excluded.length})
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Klasse</TableHead>
                                <TableHead>Lehrperson</TableHead>
                                <TableHead>Grund</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {bulk.excluded.length === 0 ? (
                                <TableEmpty colSpan={3}>
                                    Keine, alle Klassen erhalten eine Einladung.
                                </TableEmpty>
                            ) : (
                                bulk.excluded.map((e) => (
                                    <TableRow key={e.key}>
                                        <TableCell>
                                            {e.class}, {e.school}
                                            <span className="block text-sm text-muted-foreground">
                                                {e.municipality}
                                            </span>
                                        </TableCell>
                                        <TableCell>{e.name ?? '–'}</TableCell>
                                        <TableCell>
                                            {REASONS[e.reason]}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>
            </Dialog>
        </>
    );
}
