import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import { TablePanel } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { RuleNote } from '@/components/rule-notes';
import AdminLayout from '@/layouts/admin-layout';
import { ensureStepUp } from '@/lib/step-up';
import { formatDate } from '@/types/shared';

type Proposal = {
    id: string;
    teacher: string;
    class: string;
    school: string;
    proposed_by: string | null;
    expires_on: string;
    redeemed: boolean | null;
    mark: string | null;
    handed_over: boolean;
};

type Access = {
    id: string;
    name: string | null;
    what: string;
    where: string | null;
    since: string;
    ends_on: string;
    held: boolean;
};

type Round = {
    id: string;
    name: string;
    error: string | null;
    ready: boolean;
    unknown: number;
    proposals: Proposal[];
    accesses: Access[];
};

type Question =
    | { action: 'bestaetigen'; proposal: Proposal }
    | { action: 'beenden' | 'freigeben'; access: Access };

const BASE = '/verwaltung/uebertritt-zugaenge';

function codeState(p: Proposal): string {
    if (p.handed_over) {
        return 'Bestätigung in EduKSX-Ident läuft';
    }
    if (p.redeemed === null) {
        return 'Stand unbekannt';
    }

    return p.redeemed ? 'Code eingelöst' : 'Code offen';
}

function texts(q: Question): { title: string; label: string; text: string } {
    if (q.action === 'bestaetigen') {
        return {
            title: 'Zugang bestätigen?',
            label: 'Weiter zu EduKSX-Ident',
            text: `${q.proposal.teacher} erhält Zugang zur Klasse ${q.proposal.class}, sobald Sie das bei EduKSX-Ident mit Ihrem Passkey bestätigen. Prüfen Sie dort Name und Kennzeichen nochmals.`,
        };
    }
    const name = q.access.name ?? 'diese Person';

    return q.action === 'beenden'
        ? {
              title: 'Zugang beenden?',
              label: 'Beenden',
              text: `Der Zugang (${q.access.what}) für ${name} endet sofort und endgültig. Für einen neuen braucht es einen neuen Vorschlag oder einen persönlichen Link.`,
          }
        : {
              title: 'Zugang wieder freigeben?',
              label: 'Freigeben',
              text: `Der Zugang (${q.access.what}) für ${name} gilt wieder, wenn EduKSX-Ident ihn noch führt. Prüfen Sie vorher, ob er seit der Sicherung beendet wurde.`,
          };
}

/**
 * «Zugänge im Übertritt» (#510): Die Rechteverwaltung bestätigt eingelöste Codes je Person bei EduKSX-Ident, beendet Zugänge und
 * gibt sie nach dem Zurückspielen einer Sicherung einzeln wieder frei.
 */
export default function TransitionAccesses({
    active,
    via_ident: viaIdent,
    rounds,
}: {
    active: boolean;
    via_ident: boolean;
    rounds: Round[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [question, setQuestion] = useState<Question | null>(null);
    const [compared, setCompared] = useState(false);
    const [missing, setMissing] = useState(false);
    const [busy, setBusy] = useState(false);
    const error = errors.access ?? errors.compared ?? errors.mark;

    const ask = (next: Question) => {
        setCompared(false);
        setMissing(false);
        setQuestion(next);
    };

    const run = async (q: Question) => {
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        const url =
            q.action === 'bestaetigen'
                ? `${BASE}/vorschlaege/${q.proposal.id}/bestaetigen`
                : `${BASE}/${q.access.id}/${q.action}`;
        router.post(
            url,
            q.action === 'bestaetigen'
                ? { mark: q.proposal.mark, compared }
                : {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    const current = question === null ? null : texts(question);

    return (
        <AdminLayout>
            <Head title="Zugänge im Übertritt" />
            <PictureHero title="Zugänge im Übertritt" picture="school" />
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            {busy ? <Alert announce>Verbindung zu EduKSX-Ident …</Alert> : null}
            {viaIdent ? null : (
                <Alert variant="warning">
                    Zugänge vergeben Sie nur, wenn Sie über EduKSX-Ident
                    angemeldet sind. Beenden geht auch so.
                </Alert>
            )}
            {active ? null : (
                <Alert variant="warning">
                    Zugänge über EduKSX-Ident sind zurzeit nicht bereit. Neue
                    lassen sich nicht bestätigen; beenden geht weiter.
                </Alert>
            )}
            {rounds.length === 0 ? (
                <Alert>
                    Zurzeit ist kein Übertritt an EduKSX-Ident gemeldet.
                </Alert>
            ) : null}
            {rounds.map((round) => (
                <section
                    key={round.id}
                    aria-labelledby={`runde-${round.id}`}
                    className="space-y-4"
                >
                    <h2
                        id={`runde-${round.id}`}
                        className="text-xl font-semibold"
                    >
                        {round.name}
                    </h2>
                    {round.error === null ? null : (
                        <Alert variant="warning">
                            Der Stand liess sich nicht lesen: {round.error}. Was
                            in EduKSX-Ident geändert wurde, fehlt hier
                            vielleicht.
                        </Alert>
                    )}
                    {round.ready ? null : (
                        <Alert variant="warning">
                            EduKSX-Ident hat den aktuellen Stand der Klassen
                            noch nicht bestätigt, oder die Einschulung ist
                            gesperrt. Zugänge lassen sich danach bestätigen.
                        </Alert>
                    )}
                    {round.unknown > 0 ? (
                        <Alert variant="warning">
                            Zugänge, die nur EduKSX-Ident kennt: {round.unknown}
                            . In der Registry gelten sie nicht. Bitte beenden
                            Sie sie in EduKSX-Ident.
                        </Alert>
                    ) : null}
                    <h3 className="text-lg font-semibold">Zu bestätigen</h3>
                    <TablePanel>
                        <Table scrollLabel={`Zu bestätigen, ${round.name}`}>
                            <TableCaption className="sr-only">
                                Zu bestätigen
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Lehrperson</TableHead>
                                    <TableHead>Klasse</TableHead>
                                    <TableHead>Stand</TableHead>
                                    <TableHead>Kennzeichen</TableHead>
                                    <TableHead>Aktion</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {round.proposals.length === 0 ? (
                                    <TableEmpty colSpan={5}>
                                        Zurzeit ist kein Code unterwegs.
                                    </TableEmpty>
                                ) : (
                                    round.proposals.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableHead scope="row">
                                                {p.teacher}
                                                <span className="block text-sm font-normal text-muted-foreground">
                                                    vorgeschlagen von{' '}
                                                    {p.proposed_by ??
                                                        'der Leitung der Schulverwaltung'}
                                                </span>
                                            </TableHead>
                                            <TableCell>
                                                {p.class}
                                                <span className="block text-sm text-muted-foreground">
                                                    {p.school}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {codeState(p)}
                                                </Badge>
                                                <span className="block text-sm text-muted-foreground">
                                                    bis{' '}
                                                    {formatDate(p.expires_on)}
                                                </span>
                                            </TableCell>
                                            <TableCell className="font-mono whitespace-nowrap">
                                                {p.mark ?? '–'}
                                            </TableCell>
                                            <TableCell>
                                                <ButtonRow columns={1}>
                                                    <Button
                                                        disabled={
                                                            busy ||
                                                            !active ||
                                                            !viaIdent ||
                                                            !round.ready ||
                                                            p.mark === null
                                                        }
                                                        aria-label={`Bestätigen: ${p.teacher}, Klasse ${p.class}`}
                                                        onClick={() =>
                                                            ask({
                                                                action: 'bestaetigen',
                                                                proposal: p,
                                                            })
                                                        }
                                                    >
                                                        Bestätigen …
                                                    </Button>
                                                </ButtonRow>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </TablePanel>
                    <h3 className="text-lg font-semibold">
                        Bestehende Zugänge
                    </h3>
                    <TablePanel>
                        <Table scrollLabel={`Bestehende, ${round.name}`}>
                            <TableCaption className="sr-only">
                                Bestehende Zugänge
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Person</TableHead>
                                    <TableHead>Zugang</TableHead>
                                    <TableHead>Dauer</TableHead>
                                    <TableHead>Aktionen</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {round.accesses.length === 0 ? (
                                    <TableEmpty colSpan={4}>
                                        Zurzeit besteht kein Zugang.
                                    </TableEmpty>
                                ) : (
                                    round.accesses.map((a) => (
                                        <TableRow key={a.id}>
                                            <TableHead scope="row">
                                                {a.name ??
                                                    'noch nicht angemeldet'}
                                            </TableHead>
                                            <TableCell>
                                                {a.what}
                                                <span className="block text-sm text-muted-foreground">
                                                    {a.where}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                {formatDate(a.since)} bis{' '}
                                                {formatDate(a.ends_on)}
                                                {a.held ? (
                                                    <span className="block text-sm">
                                                        gesperrt seit dem
                                                        Zurückspielen einer
                                                        Sicherung, Kennung{' '}
                                                        <span className="font-mono wrap-anywhere">
                                                            {a.id}
                                                        </span>
                                                    </span>
                                                ) : null}
                                            </TableCell>
                                            <TableCell>
                                                <ButtonRow columns={1}>
                                                    {a.held ? (
                                                        <Button
                                                            variant="outline"
                                                            disabled={
                                                                busy ||
                                                                !active ||
                                                                !viaIdent ||
                                                                !round.ready
                                                            }
                                                            aria-label={`Freigeben: ${a.name ?? 'ohne Namen'}, ${a.what}`}
                                                            onClick={() =>
                                                                ask({
                                                                    action: 'freigeben',
                                                                    access: a,
                                                                })
                                                            }
                                                        >
                                                            Freigeben …
                                                        </Button>
                                                    ) : null}
                                                    <Button
                                                        variant="outline"
                                                        disabled={busy}
                                                        aria-label={`Beenden: ${a.name ?? 'ohne Namen'}, ${a.what}`}
                                                        onClick={() =>
                                                            ask({
                                                                action: 'beenden',
                                                                access: a,
                                                            })
                                                        }
                                                    >
                                                        Beenden …
                                                    </Button>
                                                </ButtonRow>
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </section>
            ))}
            <RuleNote
                title="So bestätigen Sie einen Zugang"
                rules={[
                    'Die Lehrperson löst ihren Code bei EduKSX-Ident ein und sieht dort unter «Übertritt» ein Kennzeichen.',
                    'Rufen Sie sie über eine Nummer an, die Sie unabhängig vom Vorschlag kennen, zum Beispiel über das Schulhaus. Lassen Sie sich das Kennzeichen vorlesen, nennen Sie es nie selbst.',
                    'Bestätigen Sie danach bei EduKSX-Ident mit Ihrem Passkey. Dafür haben Sie zehn Minuten. Je Übertritt läuft immer nur eine Bestätigung; eine neue ersetzt die vorherige.',
                    'Verlässt eine Person die Schulgemeinde, endet ihr Zugang nicht von selbst. Bitte beenden Sie ihn hier.',
                    'Wird ein Zugang in EduKSX-Ident ausgesetzt oder beendet, endet er hier endgültig. Er lebt nicht wieder auf.',
                    'Den eigenen Zugang bestätigt immer eine andere Person.',
                ]}
            />
            <AlertDialog
                open={question !== null}
                onOpenChange={(value) => (value ? null : setQuestion(null))}
                title={current?.title ?? ''}
                description={current?.text ?? ''}
                confirmLabel={current?.label ?? ''}
                tone={
                    question?.action === 'beenden' ? 'destructive' : 'default'
                }
                onConfirm={async () => {
                    if (question?.action === 'bestaetigen' && !compared) {
                        setMissing(true);
                        throw new Error('not_compared'); // Dialog bleibt offen
                    }
                    if (question !== null) {
                        void run(question);
                    }
                    setQuestion(null);
                }}
            >
                {question?.action === 'bestaetigen' ? (
                    <div className="flex flex-col gap-2">
                        <Checkbox
                            checked={compared}
                            aria-invalid={missing || undefined}
                            aria-describedby={
                                missing ? 'kennzeichen-fehlt' : undefined
                            }
                            onChange={(e) => {
                                setCompared(e.target.checked);
                                setMissing(false);
                            }}
                            label={`Die Person hat mir das Kennzeichen ${question.proposal.mark ?? ''} über einen anderen Weg vorgelesen.`}
                        />
                        {missing ? (
                            <p
                                id="kennzeichen-fehlt"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                Bitte zuerst das Kennzeichen vorlesen lassen und
                                das hier bestätigen.
                            </p>
                        ) : null}
                    </div>
                ) : null}
            </AlertDialog>
        </AdminLayout>
    );
}
