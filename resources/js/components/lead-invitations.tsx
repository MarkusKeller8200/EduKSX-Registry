import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    NativeSelect,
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
import { RuleNote } from '@/components/rule-notes';
import { BUTTON_COLUMNS } from '@/lib/button-columns';
import { ensureStepUp } from '@/lib/step-up';
import { formatDate } from '@/types/shared';

type Invitation = {
    id: string;
    municipality: string;
    email: string;
    invited_on: string;
    expires_on: string;
    codes_sent: number;
    without_code: boolean;
    mailed_on: string | null;
};

export type LeadInvitationProps = {
    choices: { id: string; name: string; free: number }[];
    open: Invitation[];
    max: number;
};

type Action = 'neuer-code' | 'zurueckziehen';

function state(i: Invitation): string {
    if (i.without_code) {
        return 'neuer Code noch nicht gesendet';
    }

    return i.mailed_on === null
        ? 'E-Mail noch nicht gesendet'
        : `Code gesendet am ${formatDate(i.mailed_on)}`;
}

/**
 * Leitungen abgebender Schulgemeinden einladen (#510 Paket 6h): Code an eine Adresse, die die Schule kennt; bestätigen kann erst die
 * Rechteverwaltung unter «Zugänge im Übertritt».
 */
export function LeadInvitations({
    round,
    active,
    maxCodes,
    choices,
    open,
    max,
}: LeadInvitationProps & {
    round: string;
    active: boolean;
    maxCodes: number;
}) {
    const [inviting, setInviting] = useState(false);
    const [question, setQuestion] = useState<{
        invitation: Invitation;
        action: Action;
    } | null>(null);
    const [busy, setBusy] = useState(false);
    const form = useForm({ municipality_id: '', email: '' });

    const proposalError = (form.errors as Record<string, string | undefined>)
        .proposal;

    const send = async () => {
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        form.post(`/verwaltung/einschulungen/${round}/leitungen`, {
            preserveScroll: true,
            onSuccess: () => {
                setInviting(false);
                form.reset();
            },
        });
    };

    const run = async (invitation: Invitation, action: Action) => {
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        router.post(
            `/verwaltung/leitungen/${invitation.id}/${action}`,
            action === 'neuer-code'
                ? { codes_sent: invitation.codes_sent }
                : {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    const texts = (q: { invitation: Invitation; action: Action }) =>
        q.action === 'neuer-code'
            ? {
                  title: 'Neuen Code senden?',
                  label: 'Code senden',
                  text: `Der bisherige Code gilt danach nicht mehr. ${q.invitation.email} erhält einen neuen. Die Frist bis ${formatDate(q.invitation.expires_on)} bleibt.`,
              }
            : {
                  title: 'Einladung zurückziehen?',
                  label: 'Zurückziehen',
                  text: `Der Code von ${q.invitation.email} gilt danach nicht mehr, und die Einladung wird gelöscht.`,
              };
    const current = question === null ? null : texts(question);

    return (
        <section aria-labelledby="leitungen" className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="leitungen" className="text-xl font-semibold">
                    Leitungen der Schulgemeinden
                </h2>
                <Button
                    disabled={!active || choices.length === 0}
                    onClick={() => {
                        form.clearErrors();
                        setInviting(true);
                    }}
                >
                    Leitung einladen …
                </Button>
            </div>
            <TablePanel>
                <Table scrollLabel="Eingeladene Leitungen">
                    <TableCaption className="sr-only">
                        Offene Einladungen
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Schulgemeinde</TableHead>
                            <TableHead>Eingeladen</TableHead>
                            <TableHead>Stand</TableHead>
                            <TableHead>Aktionen</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {open.length === 0 ? (
                            <TableEmpty colSpan={4}>
                                Zurzeit ist keine Einladung offen.
                            </TableEmpty>
                        ) : (
                            open.map((i) => (
                                <TableRow key={i.id}>
                                    <TableHead scope="row">
                                        {i.municipality}
                                    </TableHead>
                                    <TableCell className="min-w-56">
                                        {i.email}
                                        <span className="block text-sm text-muted-foreground">
                                            am {formatDate(i.invited_on)}, offen
                                            bis {formatDate(i.expires_on)}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant="outline">
                                            {state(i)}
                                        </Badge>
                                        <span className="block text-sm text-muted-foreground">
                                            {i.codes_sent} von {maxCodes} Codes
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <ButtonRow
                                            stack={false}
                                            className={BUTTON_COLUMNS[1]}
                                        >
                                            <Button
                                                variant="outline"
                                                disabled={
                                                    busy ||
                                                    !active ||
                                                    i.codes_sent >= maxCodes
                                                }
                                                aria-label={`Neuer Code: ${i.email}`}
                                                onClick={() =>
                                                    setQuestion({
                                                        invitation: i,
                                                        action: 'neuer-code',
                                                    })
                                                }
                                            >
                                                Neuer Code …
                                            </Button>
                                            <Button
                                                variant="outline"
                                                disabled={busy}
                                                aria-label={`Zurückziehen: ${i.email}`}
                                                onClick={() =>
                                                    setQuestion({
                                                        invitation: i,
                                                        action: 'zurueckziehen',
                                                    })
                                                }
                                            >
                                                Zurückziehen …
                                            </Button>
                                        </ButtonRow>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
            <RuleNote
                title="So kommt eine Leitung zu ihrem Zugang"
                rules={[
                    'Laden Sie die Leitung an eine Adresse ein, die Sie schon kennen. Der Code gilt 14 Tage und nur einmal.',
                    'Die Leitung löst ihn mit ihrem eigenen Konto bei EduKSX-Ident ein. Danach vergleicht die Rechteverwaltung das Kennzeichen am Telefon und bestätigt den Zugang unter «Zugänge im Übertritt».',
                    `Je Schulgemeinde gibt es höchstens ${max} Leitungen; offene Einladungen zählen mit.`,
                    'Wer kein Konto bei EduKSX-Ident hat, arbeitet mit dem bisherigen Konto weiter, kann aber keine Zugänge vorschlagen.',
                ]}
            />
            <Dialog
                open={inviting}
                onOpenChange={setInviting}
                title="Leitung einer Schulgemeinde einladen"
                description="Die Person erhält einen Code zum Einlösen bei EduKSX-Ident. Rechte gibt es erst nach der Bestätigung durch die Rechteverwaltung."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setInviting(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={form.processing}
                            onClick={() => void send()}
                        >
                            Einladung senden
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {proposalError ? (
                        <Alert variant="destructive" announce>
                            {proposalError}
                        </Alert>
                    ) : null}
                    <Field
                        label="Schulgemeinde"
                        error={form.errors.municipality_id}
                        required
                    >
                        <NativeSelect
                            value={form.data.municipality_id}
                            onChange={(e) =>
                                form.setData('municipality_id', e.target.value)
                            }
                        >
                            <option value="">Bitte wählen</option>
                            {choices.map((c) => (
                                <option
                                    key={c.id}
                                    value={c.id}
                                    disabled={c.free === 0}
                                >
                                    {c.free === 0
                                        ? `${c.name} (schon ${max})`
                                        : c.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        label="E-Mail"
                        error={form.errors.email}
                        hint="Adresse der Leitung in der Domain der Schulgemeinde, die Sie schon kennen."
                        required
                    >
                        <Input
                            type="email"
                            autoComplete="off"
                            maxLength={254}
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <MailPreview
                        mails={[
                            {
                                template: 'zugang-leitung-ident',
                                values: {
                                    gemeinde: choices.find(
                                        (c) =>
                                            c.id === form.data.municipality_id,
                                    )?.name,
                                },
                            },
                        ]}
                    />
                </div>
            </Dialog>
            <AlertDialog
                open={question !== null}
                onOpenChange={(value) => (value ? null : setQuestion(null))}
                title={current?.title ?? ''}
                description={current?.text ?? ''}
                confirmLabel={current?.label ?? ''}
                onConfirm={() => {
                    if (question !== null) {
                        void run(question.invitation, question.action);
                    }
                    setQuestion(null);
                }}
            >
                {question?.action === 'neuer-code' ? (
                    <MailPreview
                        mails={[
                            {
                                template: 'zugang-leitung-ident',
                                values: {
                                    gemeinde: question.invitation.municipality,
                                },
                            },
                        ]}
                    />
                ) : null}
            </AlertDialog>
        </section>
    );
}
