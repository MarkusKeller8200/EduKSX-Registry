import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { useState } from 'react';
import { MailPreview } from '@/components/mail-preview';
import { TablePanel } from '@/components/page-layout';
import {
    LeadInvitations,
    type LeadInvitationProps,
} from '@/components/lead-invitations';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { RuleNote } from '@/components/rule-notes';
import AdminLayout from '@/layouts/admin-layout';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { ensureStepUp } from '@/lib/step-up';
import { formatDate } from '@/types/shared';

type Proposal = {
    id: string;
    class_id: string;
    class: string;
    school: string;
    municipality: string;
    teacher_id: string;
    teacher: string;
    email: string;
    proposed_by: string | null;
    proposed_on: string;
    expires_on: string;
    new: boolean;
    again_on: string | null;
    codes_sent: number;
    without_code: boolean;
    mailed_on: string | null;
    blocked: string | null;
};

/** Austritt, gemeldet von der Schulgemeinde (#1045) */
type Departure = {
    id: string;
    teacher: string;
    municipality: string | null;
    reported_on: string;
    other_rounds: boolean;
};

type Action = 'ablehnen' | 'weiterverfolgen' | 'zurueckziehen' | 'link';

const TEXTS: Record<
    Action,
    { title: string; label: string; text: (p: Proposal) => string }
> = {
    ablehnen: {
        title: 'Vorschlag ablehnen?',
        label: 'Ablehnen',
        text: (p) =>
            `Der Vorschlag für ${p.teacher} wird gelöscht. Die Schulgemeinde sieht nur, dass er nicht mehr offen ist.`,
    },
    link: {
        title: 'Persönlichen Link senden?',
        label: 'Link senden',
        text: (p) =>
            `${p.teacher} erhält für die Klasse ${p.class} einen persönlichen Link an ${p.email}. Der Vorschlag ist damit erledigt.`,
    },
    weiterverfolgen: {
        title: 'Code senden?',
        label: 'Code senden',
        text: (p) =>
            p.codes_sent === 0
                ? `${p.teacher} erhält an ${p.email} einen Code zum Einlösen bei EduKSX-Ident, gültig bis ${formatDate(p.expires_on)}. Einen Zugang gibt es erst, wenn die Rechteverwaltung ihn bestätigt.`
                : `Der bisherige Code gilt danach nicht mehr. ${p.teacher} erhält einen neuen an ${p.email}. Die Frist bis ${formatDate(p.expires_on)} bleibt.`,
    },
    zurueckziehen: {
        title: 'Vorschlag zurückziehen?',
        label: 'Zurückziehen',
        text: (p) =>
            `Der Code von ${p.teacher} gilt danach nicht mehr, und der Vorschlag wird gelöscht. Danach können Sie einen persönlichen Link senden.`,
    },
};

function state(p: Proposal): string {
    if (p.new) {
        return 'zu prüfen';
    }
    if (p.without_code) {
        return 'neuer Code noch nicht gesendet';
    }

    return p.mailed_on === null
        ? 'E-Mail noch nicht gesendet'
        : `Code gesendet am ${formatDate(p.mailed_on)}`;
}

/**
 * «Vorgeschlagene Zugänge» (#510): Vorschläge der Leitungen abgebender Schulgemeinden für Klassenlehrpersonen mit eigenem Konto
 * bei EduKSX-Ident. Je Vorschlag ablehnen, Link senden oder weiterverfolgen; danach neuer Code oder zurückziehen.
 */
export default function TransitionProposals({
    round,
    rounds,
    active,
    can_invite: canInvite,
    max_codes: maxCodes,
    leads,
    departures,
    proposals,
}: {
    round: { id: string; name: string };
    rounds: { id: string; school_year: string }[];
    active: boolean;
    can_invite: boolean;
    max_codes: number;
    leads: LeadInvitationProps | null;
    departures: Departure[];
    proposals: Proposal[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [open, setOpen] = useState<{
        proposal: Proposal;
        action: Action;
    } | null>(null);
    const [lifting, setLifting] = useState<Departure | null>(null);
    const [busy, setBusy] = useState(false);
    const error = errors.proposal ?? errors.teacher_id ?? errors.teacher;

    const run = async (proposal: Proposal, action: Action) => {
        if (action !== 'link' && (await ensureStepUp()) === 'cancelled') {
            return;
        }
        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        };
        if (action === 'link') {
            router.post(
                `/verwaltung/klassen/${proposal.class_id}/einladungen`,
                { teacher_id: proposal.teacher_id },
                options,
            );

            return;
        }
        router.post(
            `/verwaltung/vorschlaege/${proposal.id}/${action}`,
            action === 'weiterverfolgen'
                ? { codes_sent: proposal.codes_sent }
                : {},
            options,
        );
    };

    const lift = async (departure: Departure) => {
        if ((await ensureStepUp()) !== 'cancelled') {
            router.delete(`/verwaltung/austritte/${departure.id}`, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            });
        }
    };

    const button = (
        p: Proposal,
        action: Action,
        label: string,
        disabled = false,
    ) => (
        <Button
            variant="outline"
            disabled={busy || disabled}
            aria-label={`${label}: ${p.teacher}, Klasse ${p.class}`}
            onClick={() => setOpen({ proposal: p, action })}
        >
            {label} …
        </Button>
    );

    return (
        <AdminLayout>
            <Head title={`Vorgeschlagene Zugänge – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Vorgeschlagene Zugänge"
                page="proposals"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}/klassen`,
                    label: 'Klassen und Zugänge',
                }}
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/vorschlaege`
                        }
                    />
                }
            />
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            {active ? null : (
                <Alert variant="warning">
                    Zugänge über EduKSX-Ident sind zurzeit nicht bereit. Codes
                    gehen nicht hinaus; ablehnen und zurückziehen geht weiter.
                </Alert>
            )}
            {leads === null ? null : (
                <LeadInvitations
                    round={round.id}
                    active={active}
                    maxCodes={maxCodes}
                    {...leads}
                />
            )}
            {leads === null ? null : (
                <h2 className="text-xl font-semibold">
                    Vorgeschlagene Klassenlehrpersonen
                </h2>
            )}
            <TablePanel>
                <Table scrollLabel="Vorgeschlagene Zugänge">
                    <TableCaption className="sr-only">
                        Offene Vorschläge
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Lehrperson</TableHead>
                            <TableHead>Klasse</TableHead>
                            <TableHead>Vorgeschlagen</TableHead>
                            <TableHead>Stand</TableHead>
                            <TableHead>Aktionen</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {proposals.length === 0 ? (
                            <TableEmpty colSpan={5}>
                                Zurzeit ist kein Vorschlag offen.
                            </TableEmpty>
                        ) : (
                            proposals.map((p) => (
                                <TableRow key={p.id}>
                                    <TableHead scope="row">
                                        {p.teacher}
                                        <span className="block text-sm font-normal wrap-anywhere text-muted-foreground">
                                            {p.email}
                                        </span>
                                    </TableHead>
                                    <TableCell>
                                        <Link
                                            className="underline underline-offset-4"
                                            href={`/verwaltung/klassen/${p.class_id}`}
                                        >
                                            {p.class}
                                        </Link>
                                        <span className="block text-sm text-muted-foreground">
                                            {p.school}, {p.municipality}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(p.proposed_on)}
                                        <span className="block text-sm text-muted-foreground">
                                            {p.proposed_by ??
                                                'Leitung der Schulverwaltung'}
                                            , offen bis{' '}
                                            {formatDate(p.expires_on)}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant="outline">
                                            {state(p)}
                                        </Badge>
                                        {p.codes_sent > 0 ? (
                                            <span className="block text-sm text-muted-foreground">
                                                {p.codes_sent} von {maxCodes}{' '}
                                                Codes
                                            </span>
                                        ) : null}
                                        {p.again_on !== null ? (
                                            <span className="block text-sm">
                                                am {formatDate(p.again_on)}{' '}
                                                erneut vorgeschlagen
                                            </span>
                                        ) : null}
                                        {p.blocked !== null ? (
                                            <span className="block text-sm">
                                                {p.blocked}
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        <ButtonRow
                                            stack={false}
                                            className={BUTTON_COLUMNS[1]}
                                        >
                                            {button(
                                                p,
                                                'weiterverfolgen',
                                                p.new
                                                    ? 'Weiterverfolgen'
                                                    : 'Neuer Code',
                                                !active ||
                                                    p.blocked !== null ||
                                                    p.codes_sent >= maxCodes,
                                            )}
                                            {p.new && canInvite
                                                ? button(
                                                      p,
                                                      'link',
                                                      'Link senden',
                                                      p.blocked !== null,
                                                  )
                                                : null}
                                            {p.new || p.again_on !== null
                                                ? button(
                                                      p,
                                                      'ablehnen',
                                                      p.new
                                                          ? 'Ablehnen'
                                                          : 'Erneuten ablehnen',
                                                  )
                                                : null}
                                            {p.new
                                                ? null
                                                : button(
                                                      p,
                                                      'zurueckziehen',
                                                      'Zurückziehen',
                                                  )}
                                        </ButtonRow>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
            {departures.length > 0 ? (
                <>
                    <h2 className="text-xl font-semibold">
                        Gemeldete Austritte
                    </h2>
                    <TablePanel>
                        <Table scrollLabel="Gemeldete Austritte">
                            <TableCaption className="sr-only">
                                Von den Schulgemeinden gemeldete Austritte
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Lehrperson</TableHead>
                                    <TableHead>Gemeldet</TableHead>
                                    <TableHead>Aktionen</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {departures.map((d) => (
                                    <TableRow key={d.id}>
                                        <TableHead scope="row">
                                            {d.teacher}
                                            <span className="block text-sm font-normal text-muted-foreground">
                                                {d.municipality}
                                            </span>
                                        </TableHead>
                                        <TableCell>
                                            {formatDate(d.reported_on)}
                                            {d.other_rounds ? (
                                                <span className="block text-sm">
                                                    Auch in einer anderen
                                                    offenen Einschulung erfasst;
                                                    dort gilt die Meldung nicht.
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="outline"
                                                disabled={busy}
                                                aria-label={`Austritt aufheben: ${d.teacher}`}
                                                onClick={() => setLifting(d)}
                                            >
                                                Aufheben …
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </>
            ) : null}
            <RuleNote
                title="So läuft ein Vorschlag"
                rules={[
                    'Ein Vorschlag wird 14 Tage nach dem Eingang gelöscht, auch ohne Entscheid. Ein neuer Code verlängert die Frist nicht.',
                    'Steht «E-Mail noch nicht gesendet» länger als eine Stunde, senden Sie einen neuen Code oder ziehen Sie den Vorschlag zurück.',
                    'Die Schulgemeinde sieht nur, ob ein Vorschlag offen ist, nie den Entscheid.',
                    'Prüfen Sie den Namen: Dieselbe Person soll für eine Klasse nie einen Link und einen Zugang über EduKSX-Ident haben.',
                    'Wünscht eine Lehrperson lieber einen Link, senden Sie ihn ohne Rückfrage nach dem Grund.',
                ]}
            />
            <AlertDialog
                open={lifting !== null}
                onOpenChange={(value) => (value ? null : setLifting(null))}
                title="Austritt aufheben?"
                description={`Für ${lifting?.teacher ?? ''} sind danach wieder Vorschläge und Links möglich. Beendete Zugänge bleiben beendet.`}
                confirmLabel="Aufheben"
                onConfirm={() => {
                    if (lifting !== null) {
                        void lift(lifting);
                    }
                    setLifting(null);
                }}
            />
            <AlertDialog
                open={open !== null}
                onOpenChange={(value) => (value ? null : setOpen(null))}
                title={open ? TEXTS[open.action].title : ''}
                description={open ? TEXTS[open.action].text(open.proposal) : ''}
                confirmLabel={open ? TEXTS[open.action].label : ''}
                onConfirm={() => {
                    if (open !== null) {
                        void run(open.proposal, open.action);
                    }
                    setOpen(null);
                }}
            >
                {open !== null &&
                (open.action === 'link' ||
                    open.action === 'weiterverfolgen') ? (
                    <MailPreview
                        mails={[
                            {
                                template:
                                    open.action === 'link'
                                        ? 'zugang-klp'
                                        : 'zugang-klp-ident',
                                values: {
                                    name: open.proposal.teacher,
                                    klasse: open.proposal.class,
                                    schulhaus: open.proposal.school,
                                    gemeinde: open.proposal.municipality,
                                },
                            },
                        ]}
                    />
                ) : null}
            </AlertDialog>
        </AdminLayout>
    );
}
