import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Stepper,
    TableCell,
    TableRow,
    cn,
} from '@eduksx/ui';
import {
    ButtonRow,
    StatusBadge,
    useStil,
    type WorkStatus,
} from '@eduksx/ui/experimental';
import { ClipboardCheck, Layers, ListChecks } from '@eduksx/ui/lucide';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ClassicTable } from '@/components/classic-table';
import { useBackGuard } from '@/hooks/use-back-guard';
import EscolaLogin, {
    EscolaCountdown,
    type EscolaSetup,
    type EscolaState,
} from '@/components/escola-login';
import {
    EscolaHero,
    EscolaNotices,
    EscolaProgress,
    EscolaSection,
    SpecialNeedsNotice,
    StudentGroup,
    type RoundProgress,
} from '@/components/escola-parts';
import { RoundPicker } from '@/components/round-picker';
import { TextLink } from '@/components/text-link';
import { useExpired } from '@/hooks/use-expired';
import AdminLayout from '@/layouts/admin-layout';
import { kinder, kindern } from '@/lib/kinder';
import { postJson } from '@/lib/post-json';
import { isStepUpRequest, requestStepUp } from '@/lib/step-up';

const LEAVE_RUNNING =
    'Der Sammellauf läuft noch. Seite verlassen und den Sammellauf abbrechen? Die Escola-Anmeldung wird beendet.';

type StudentRef = { id: string; name: string; class_name: string };

type Props = {
    escola: EscolaState;
    setup: EscolaSetup;
    round: { id: string; name: string; school_year: string };
    rounds: { id: string; school_year: string }[];
    ready: StudentRef[];
    without_link: StudentRef[];
    without_documents: StudentRef[];
    transferred: StudentRef[];
    not_entering_count: number;
    progress: RoundProgress;
    /** Protokoll auf diesen Lauf eingrenzen (Auflage 2581) */
    batch_log: boolean;
    batch: { id: string; phase: string; total: number; done: number } | null;
    /** offener Lauf dieser Sitzung in einer anderen Einschulung */
    other_batch: {
        id: string;
        round_id: string;
        round_name: string | null;
    } | null;
};

type Outcome = 'ok' | 'partial' | 'failed' | 'skipped' | 'already';

/** Antwort je Kind: nur feste Felder (Auflage 273) */
type StepResult = {
    student_id: string;
    name: string | null;
    class_name: string | null;
    outcome: Outcome;
    error_code: string | null;
    error: string | null;
    fatal: boolean;
    finished: boolean;
    expires_at: string | null;
};

/** im Probelauf gescheitert oder übersprungen, darum nicht übertragen */
type Result = StepResult & { rejected?: true };

type StartResult = {
    batch_id: string;
    phase: string;
    planned: string[];
    expires_at: string | null;
};

type Problem = {
    error_code?: string;
    error?: string;
    message?: string;
    round_id?: string;
};

type Phase = 'idle' | 'dry_run' | 'review' | 'transfer' | 'done';

/** Art des Laufs: unabhängig von der Phase (Ergebnis nach abgebrochenem Probelauf bleibt ein Probelauf) */
type Kind = 'probelauf' | 'uebertragen';

type Ending = {
    kind: 'finished' | 'aborted' | 'expired' | 'error';
    text: string;
};

/** Browser startet kein neues Kind mehr, wenn die Escola-Anmeldung in weniger als 60 Sekunden endet. */
const MIN_REMAINING_MS = 60_000;

const ORDER: Record<Outcome, number> = {
    failed: 0,
    partial: 1,
    skipped: 2,
    ok: 3,
    already: 4,
};

function outcomeLabel(outcome: Outcome, dryRun: boolean): string {
    switch (outcome) {
        case 'ok':
            return dryRun ? 'bereit' : 'übertragen';
        case 'partial':
            return 'teilweise übertragen';
        case 'failed':
            return 'fehlgeschlagen';
        case 'skipped':
            return 'übersprungen';
        default:
            return 'schon erledigt';
    }
}

const OUTCOME_STATUS: Record<Outcome, WorkStatus> = {
    ok: 'done',
    partial: 'due',
    failed: 'overdue',
    skipped: 'open',
    already: 'open',
};

/** Zahlen des Ergebnisprotokolls; «schon erledigt» zählt als übersprungen */
const SUMMARY: { outcomes: Outcome[]; status: WorkStatus; text: string }[] = [
    { outcomes: ['ok'], status: 'done', text: 'übertragen' },
    { outcomes: ['partial'], status: 'due', text: 'teilweise übertragen' },
    { outcomes: ['skipped', 'already'], status: 'open', text: 'übersprungen' },
    { outcomes: ['failed'], status: 'overdue', text: 'fehlgeschlagen' },
];

const ENDING_TITLE: Record<Ending['kind'], string> = {
    finished: 'Sammellauf abgeschlossen',
    aborted: 'Sammellauf abgebrochen',
    expired: 'Sammellauf angehalten',
    error: 'Sammellauf abgebrochen',
};

/** Eigener Text je Code bei 409 (Konflikt mit dem Stand des Laufs) */
const CONFLICT_TEXT: Record<string, string> = {
    login_required: 'Bitte zuerst bei Escola anmelden.',
    batch_running:
        'Für diese Einschulung läuft bereits ein Sammellauf, z. B. in einem anderen Fenster oder von einer anderen Person. Bitte warten, bis er beendet ist.',
    batch_running_other:
        'In einer anderen Einschulung ist noch ein Sammellauf offen. Bitte diesen zuerst beenden (Hinweis oben auf dieser Seite).',
    batch_unknown:
        'Dieser Sammellauf ist beendet oder unbekannt. Bitte die Seite neu laden.',
    wrong_phase:
        'Dieser Schritt passt nicht zum Stand des Sammellaufs. Bitte die Seite neu laden.',
    not_in_plan:
        'Ein Kind gehört nicht zu diesem Sammellauf. Bitte die Seite neu laden und den Sammellauf neu starten.',
    not_finished:
        'Der Probelauf ist noch nicht für alle Kinder abgeschlossen. Bitte den Sammellauf neu starten.',
};

/** Grund ohne Schlusspunkt, damit er in einen Satz passt */
function reason(text: string | null | undefined): string {
    return (text ?? 'Unbekannter Fehler').trim().replace(/\.+$/, '');
}

function fatalText(result: StepResult): Ending {
    return {
        kind: 'error',
        text: `Der Sammellauf wurde wegen eines schweren Fehlers abgebrochen. ${reason(result.error)}. Die Escola-Anmeldung wurde beendet.`,
    };
}

function haltText(status: number, data: Problem | null): Ending {
    if (status === 0) {
        return {
            kind: 'error',
            text: 'Keine Verbindung zum Server. Bitte Verbindung prüfen und den Sammellauf neu starten; erledigte Kinder werden übersprungen.',
        };
    }
    if (status === 403) {
        return {
            kind: 'error',
            text: 'Ihnen fehlt das Recht, Dokumente nach Escola zu übertragen. Bitte an die Administration wenden.',
        };
    }
    if (status === 419) {
        return {
            kind: 'error',
            text: 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.',
        };
    }
    if (status === 423) {
        if (data?.error_code === 'two_factor_short') {
            return {
                kind: 'error',
                text: 'Bitte zuerst den zweiten Faktor neu bestätigen; er muss noch mindestens 2 Minuten gelten.',
            };
        }

        return {
            kind: 'error',
            text: 'Angehalten: Der zweite Faktor muss neu bestätigt werden. Der Sammellauf und die Escola-Anmeldung wurden beendet. Bitte bestätigen (Administration › Bestätigen) und den Sammellauf neu starten; erledigte Kinder werden übersprungen.',
        };
    }
    if (status === 409 && data?.error_code !== undefined) {
        const text = CONFLICT_TEXT[data.error_code];
        if (text !== undefined) {
            return { kind: 'error', text };
        }
    }
    if (status === 401 || data?.error_code === 'session_expired') {
        return {
            kind: 'expired',
            text: 'Die Escola-Anmeldung ist abgelaufen. Bitte neu anmelden und den Sammellauf neu starten. Bereits übertragene Kinder werden übersprungen.',
        };
    }
    if (status === 429) {
        return {
            kind: 'error',
            text: 'Angehalten: zu viele Anfragen. Bitte einen Moment warten und den Sammellauf neu starten.',
        };
    }

    return {
        kind: 'error',
        text:
            data?.error ??
            data?.message ??
            'Angehalten: Es ist ein Fehler aufgetreten.',
    };
}

/**
 * Escola-Sammellauf für eine ganze Einschulung (#116): Probelauf für alle bereiten Kinder, Sammelbestätigung,
 * Übertragung – mit einer Escola-Anmeldung. Der Browser ruft je Kind einen Schritt auf; der Server prüft je Kind neu
 * und meldet nach dem letzten Kind, beim Abbrechen und bei schweren Fehlern bei Escola ab. Rückgängig je Kind auf der
 * Seite des Kindes.
 */
export default function EscolaBatch(props: Props) {
    const { round, escola, setup } = props;
    const [phase, setPhase] = useState<Phase>('idle');
    const [kind, setKind] = useState<Kind | null>(null);
    const [batchId, setBatchId] = useState<string | null>(null);
    const [planned, setPlanned] = useState<string[]>([]);
    const [processed, setProcessed] = useState(0);
    const [results, setResults] = useState<Result[]>([]);
    const [dryRunOk, setDryRunOk] = useState(0);
    const [ending, setEnding] = useState<Ending | null>(null);
    const [stopping, setStopping] = useState(false);
    const [running, setRunning] = useState(false);
    const [startError, setStartError] = useState<string | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [checked, setChecked] = useState(false);
    const [confirmError, setConfirmError] = useState<string | null>(null);
    const [live, setLive] = useState('');
    const stopRef = useRef(false);
    const runningRef = useRef(false);
    const batchRef = useRef<string | null>(null);
    const expiresRef = useRef<string | null>(escola.expires_at);
    // Ende des Laufs laut Server: die kürzere Frist von Escola-Anmeldung und zweitem Faktor
    const [deadline, setDeadline] = useState<string | null>(null);
    const progressHeading = useRef<HTMLHeadingElement>(null);
    const reviewHeading = useRef<HTMLHeadingElement>(null);
    const endingHeading = useRef<HTMLHeadingElement>(null);

    const base = '/verwaltung/escola';
    const names = new Map(
        [
            ...props.ready,
            ...props.without_link,
            ...props.without_documents,
            ...props.transferred,
        ].map((s) => [s.id, s]),
    );

    useEffect(() => {
        expiresRef.current = escola.expires_at;
    }, [escola.expires_at]);

    const until = (value: string | null) => {
        expiresRef.current = value;
        setDeadline(value);
    };

    const markRunning = (value: boolean) => {
        runningRef.current = value;
        setRunning(value);
    };

    // Warnung beim Verlassen (Browser), solange ein Lauf arbeitet
    useEffect(() => {
        if (!running) {
            return undefined;
        }
        const warn = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [running]);

    // Navigation innerhalb der Anwendung (Inertia) während des Laufs: nachfragen, dann anhalten und beenden;
    // beim Verlassen der Seite (Unmount) mit offenem Lauf ebenso beenden
    useEffect(() => {
        const stopAndEnd = () => {
            stopRef.current = true;
            runningRef.current = false;
            const id = batchRef.current;
            batchRef.current = null;
            if (id !== null) {
                void postJson(`${base}/sammellauf/${id}/beenden`).catch(
                    () => null,
                );
            }
        };
        const off = router.on('before', (event) => {
            if (!runningRef.current) {
                return;
            }
            const leave = window.confirm(LEAVE_RUNNING);
            if (!leave) {
                event.preventDefault();

                return;
            }
            stopAndEnd();
        });

        return () => {
            off();
            // Seite verlassen mit offenem Lauf (auch nach dem Probelauf): beenden und bei Escola abmelden
            if (batchRef.current !== null) {
                stopAndEnd();
            }
        };
    }, []);

    // auch bei der Zurück-Taste (#929); beenden übernimmt das Verlassen der Seite
    useBackGuard(runningRef, (go) => {
        if (window.confirm(LEAVE_RUNNING)) {
            go();
        }
    });

    const refresh = useCallback(() => {
        router.reload({
            only: [
                'escola',
                'ready',
                'without_link',
                'without_documents',
                'transferred',
                'not_entering_count',
                'progress',
                'batch',
                'other_batch',
            ],
        });
    }, []);

    /** Ende des Laufs: Meldung unter einer Überschrift, Fokus darauf; die Meldung sagt das Alert an (nur einmal). */
    const finish = useCallback(
        (end: Ending) => {
            runningRef.current = false;
            batchRef.current = null;
            setEnding(end);
            setPhase('done');
            setRunning(false);
            setStopping(false);
            refresh();
            window.setTimeout(() => endingHeading.current?.focus(), 0);
        },
        [refresh],
    );

    const endBatch = async (id: string | null) => {
        if (id !== null) {
            await postJson(`${base}/sammellauf/${id}/beenden`).catch(
                () => null,
            );
        }
    };

    /** Kinder nacheinander; hält bei Abbrechen, Ablauf, schweren Fehlern und Antworten 401/403/409/419/423/429. */
    const loop = async (
        id: string,
        ids: string[],
        step: Kind,
    ): Promise<'continue' | 'stopped'> => {
        const dryRun = step === 'probelauf';
        const verb = dryRun ? 'geprüft' : 'verarbeitet';
        let done = 0;
        let ok = 0;
        for (const studentId of ids) {
            if (stopRef.current) {
                await endBatch(id);
                finish({
                    kind: 'aborted',
                    text: `Der Sammellauf wurde abgebrochen (${done} von ${kindern(ids.length)} ${verb}). Die Escola-Anmeldung wurde beendet.`,
                });

                return 'stopped';
            }
            const expires = expiresRef.current
                ? Date.parse(expiresRef.current)
                : 0;
            if (expires - Date.now() < MIN_REMAINING_MS) {
                await endBatch(id);
                finish({
                    kind: 'expired',
                    text: 'Die Escola-Anmeldung läuft ab. Der Sammellauf wurde angehalten und die Anmeldung beendet. Bitte neu anmelden und den Sammellauf neu starten; erledigte Kinder werden übersprungen.',
                });

                return 'stopped';
            }
            const response = await postJson<StepResult & Problem>(
                `${base}/sammellauf/${id}/kinder/${studentId}/${step}`,
            ).catch(() => ({ status: 0, ok: false, data: null }));
            if (!response.ok || response.data === null) {
                // auch bei 423 (zweiter Faktor): Beenden braucht keinen frischen zweiten Faktor (Auflage 278)
                await endBatch(id);
                finish(haltText(response.status, response.data));

                return 'stopped';
            }
            const result = response.data;
            until(result.expires_at);
            done += 1;
            if (result.outcome === 'ok') {
                ok += 1;
            }
            setProcessed(done);
            // still übersprungen («nicht eintretend»): ohne Namen, nicht in der Ergebnistabelle
            if (result.name !== null) {
                setResults((list) => [...list, result]);
            }
            if (done % 5 === 0 && done < ids.length) {
                setLive(`${done} von ${kindern(ids.length)} ${verb}.`);
            }
            if (result.fatal) {
                finish(
                    result.error_code === 'session_expired'
                        ? haltText(401, result)
                        : fatalText(result),
                );

                return 'stopped';
            }
            if (result.finished) {
                finish({
                    kind: 'finished',
                    text: `Sammellauf abgeschlossen: ${done} von ${kindern(ids.length)} verarbeitet. Die Escola-Anmeldung wurde beendet.`,
                });

                return 'stopped';
            }
        }
        if (dryRun) {
            setDryRunOk(ok);
        }

        return 'continue';
    };

    const startDryRun = async () => {
        setStartError(null);
        setEnding(null);
        setResults([]);
        setProcessed(0);
        stopRef.current = false;
        setStopping(false);
        const response = await postJson<StartResult & Problem>(
            `${base}/einschulungen/${round.id}/sammellauf`,
        ).catch(() => ({ status: 0, ok: false, data: null }));
        // zweiter Faktor nicht mehr frisch: im Fenster bestätigen, danach nochmals starten (#584)
        if (response.status === 423 && isStepUpRequest(response.data)) {
            await requestStepUp(response.data);

            return;
        }
        if (!response.ok || response.data === null) {
            setStartError(haltText(response.status, response.data).text);
            if (response.data?.error_code === 'batch_running_other') {
                refresh();
            }

            return;
        }
        const start = response.data;
        setBatchId(start.batch_id);
        batchRef.current = start.batch_id;
        setPlanned(start.planned);
        until(start.expires_at);
        setKind('probelauf');
        setPhase('dry_run');
        markRunning(true);
        setLive(
            `Probelauf gestartet für ${kinder(start.planned.length)}. Es wird nichts in Escola geschrieben.`,
        );
        window.setTimeout(() => progressHeading.current?.focus(), 0);
        const state = await loop(start.batch_id, start.planned, 'probelauf');
        if (state === 'continue') {
            markRunning(false);
            setPhase('review');
            window.setTimeout(() => reviewHeading.current?.focus(), 0);
        }
    };

    const startTransfer = async (): Promise<void> => {
        if (!checked) {
            setConfirmError(
                'Bitte bestätigen, dass Sie den Probelauf geprüft haben.',
            );

            return Promise.reject(new Error('nicht bestätigt'));
        }
        if (batchId === null) {
            return;
        }
        const response = await postJson<StartResult & Problem>(
            `${base}/sammellauf/${batchId}/freigeben`,
            { confirm: true },
        ).catch(() => ({ status: 0, ok: false, data: null }));
        if (!response.ok || response.data === null) {
            setConfirmOpen(false);
            await endBatch(batchId);
            finish(haltText(response.status, response.data));

            return;
        }
        const next = response.data;
        setConfirmOpen(false);
        setPlanned(next.planned);
        until(next.expires_at);
        // wer den Probelauf nicht bestanden hat, bleibt mit Grund im Ergebnisprotokoll
        setResults((list) =>
            list
                .filter((r) => r.outcome !== 'ok')
                .map((r) => ({ ...r, rejected: true })),
        );
        setProcessed(0);
        stopRef.current = false;
        setKind('uebertragen');
        setPhase('transfer');
        markRunning(true);
        setLive(`Übertragung gestartet für ${kinder(next.planned.length)}.`);
        window.setTimeout(() => progressHeading.current?.focus(), 0);
        const state = await loop(batchId, next.planned, 'uebertragen');
        if (state === 'continue') {
            // letztes Kind schon erledigt: Server hat nicht abgemeldet → Lauf beenden
            await endBatch(batchId);
            finish({
                kind: 'finished',
                text: `Sammellauf abgeschlossen: ${next.planned.length} von ${kindern(next.planned.length)} verarbeitet. Die Escola-Anmeldung wurde beendet.`,
            });
        }
    };

    const endWithoutTransfer = async () => {
        await endBatch(batchId);
        finish({
            kind: 'aborted',
            text: 'Der Sammellauf wurde ohne Übertragung beendet. Die Escola-Anmeldung wurde beendet.',
        });
    };

    const endOpenBatch = async (id: string) => {
        await endBatch(id);
        setStartError(null);
        refresh();
    };

    const dryRun = kind === 'probelauf';
    const sorted = [...results].sort(
        (a, b) => ORDER[a.outcome] - ORDER[b.outcome],
    );
    const failedCount = results.filter(
        (r) => r.outcome === 'failed' || r.outcome === 'partial',
    ).length;

    // nach einem vorzeitigen Ende: so viele kamen nicht mehr an die Reihe
    const unprocessed =
        phase === 'done' ? Math.max(0, planned.length - processed) : 0;

    const classic = useStil() === 'klassisch';
    const expired = useExpired(escola.expires_at);
    const runExpired = useExpired(deadline);
    const loggedIn = escola.authenticated && !expired;
    const resting = phase === 'idle' || phase === 'done';
    const blocked = setup.problems.length > 0;
    const count = props.ready.length;
    const canStart = count > 0 && loggedIn && !blocked;
    // Schritt der Anzeige: 0 Anmeldung, 1 Probelauf, 2 Übertragung bestätigen, 3 alles erledigt
    const step =
        phase === 'done' && ending?.kind === 'finished'
            ? 3
            : phase === 'review' || phase === 'transfer'
              ? 2
              : phase === 'dry_run' || loggedIn
                ? 1
                : 0;

    // Frist nach dem Probelauf abgelaufen, bevor jemand bestätigt hat: beenden und den Grund nennen
    const timedOut = phase === 'review' && runExpired;
    useEffect(() => {
        if (!timedOut) {
            return;
        }
        void endBatch(batchRef.current).then(() => {
            setConfirmOpen(false);
            finish({
                kind: 'expired',
                text: 'Die Zeit ist abgelaufen, es wurde nichts übertragen. Der Sammellauf und die Escola-Anmeldung wurden beendet. Bitte neu anmelden und den Sammellauf neu starten.',
            });
        });
    }, [timedOut, finish]);

    const groups = (
        <EscolaSection
            icon={Layers}
            tone="violet"
            title="Lernende dieser Einschulung"
        >
            <EscolaProgress
                label="Übertragen"
                done={props.progress.transferred}
                total={props.progress.total}
            />
            <div className="flex flex-col gap-2">
                <StudentGroup title="Bereit" students={props.ready} />
                <StudentGroup
                    title="Ohne bestätigte Zuordnung"
                    hint="Zuordnung auf der Seite der Person bestätigen."
                    students={props.without_link}
                    attention
                />
                <StudentGroup
                    title="Ohne signierte Dokumente"
                    hint="Übertragbar, sobald die signierten Dokumente abgelegt sind."
                    students={props.without_documents}
                    attention
                />
                <StudentGroup
                    title="Schon übertragen"
                    students={props.transferred}
                />
            </div>
            <p className="flex items-center justify-between gap-3 border-t border-border pt-3 text-muted-foreground">
                Nicht eintretend
                <Badge variant="secondary">{props.not_entering_count}</Badge>
            </p>
        </EscolaSection>
    );

    return (
        <AdminLayout>
            <Head title={`Sammellauf: ${round.name}`} />
            <EscolaHero
                eyebrow={round.name}
                title="Sammellauf"
                back={{
                    href: '/verwaltung/escola',
                    label: 'Zur Escola-Übersicht',
                }}
                tools={
                    <RoundPicker
                        rounds={props.rounds}
                        current={round.id}
                        href={(id) => `${base}/einschulungen/${id}/sammellauf`}
                    />
                }
            />

            <span role="status" aria-live="polite" className="sr-only">
                {live}
            </span>

            <EscolaNotices setup={setup} />

            {props.batch !== null && phase === 'idle' ? (
                <Alert
                    variant="warning"
                    action={
                        <Button
                            variant="outline"
                            onClick={() =>
                                props.batch !== null &&
                                endOpenBatch(props.batch.id)
                            }
                        >
                            Offenen Sammellauf beenden
                        </Button>
                    }
                >
                    Ein Sammellauf dieser Einschulung ist noch offen (
                    {props.batch.done} von {kindern(props.batch.total)}). Bitte
                    beenden und neu starten.
                </Alert>
            ) : null}

            {props.other_batch !== null &&
            phase !== 'dry_run' &&
            phase !== 'transfer' ? (
                <Alert
                    variant="warning"
                    action={
                        <Button
                            variant="outline"
                            onClick={() =>
                                props.other_batch !== null &&
                                endOpenBatch(props.other_batch.id)
                            }
                        >
                            Offenen Sammellauf beenden
                        </Button>
                    }
                >
                    In einer anderen Einschulung ist noch ein Sammellauf offen:{' '}
                    <Link
                        href={`${base}/einschulungen/${props.other_batch.round_id}/sammellauf`}
                        className="underline underline-offset-4"
                    >
                        {props.other_batch.round_name ?? 'andere Einschulung'}
                    </Link>
                    . Bitte zuerst beenden, dann hier neu starten.
                </Alert>
            ) : null}

            <Stepper
                label="Schritte des Sammellaufs"
                current={step}
                steps={[
                    { id: 'anmeldung', title: 'Anmeldung' },
                    { id: 'probelauf', title: 'Probelauf' },
                    {
                        id: 'uebertragung',
                        title: 'Übertragung bestätigen',
                        description:
                            step < 2 ? 'Gesperrt bis zum Probelauf' : undefined,
                    },
                ]}
            />

            {!resting && deadline !== null ? (
                <EscolaCountdown
                    until={deadline}
                    label="Der Sammellauf muss enden in"
                />
            ) : null}

            {phase === 'dry_run' || phase === 'transfer' ? (
                <section
                    className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="progress-heading"
                >
                    <h2
                        id="progress-heading"
                        ref={progressHeading}
                        tabIndex={-1}
                        className="text-lg font-semibold"
                    >
                        {phase === 'dry_run'
                            ? 'Probelauf läuft'
                            : 'Übertragung läuft'}
                    </h2>
                    <EscolaProgress
                        label={phase === 'dry_run' ? 'Geprüft' : 'Verarbeitet'}
                        done={processed}
                        total={planned.length}
                    />
                    <ButtonRow className="sm:w-fit">
                        <Button
                            variant="outline"
                            loading={stopping}
                            onClick={() => {
                                stopRef.current = true;
                                setStopping(true);
                                setLive('Wird angehalten …');
                            }}
                        >
                            {stopping
                                ? 'Wird angehalten …'
                                : 'Sammellauf abbrechen'}
                        </Button>
                    </ButtonRow>
                </section>
            ) : null}

            {ending !== null ? (
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="ending-heading"
                >
                    <h2
                        id="ending-heading"
                        ref={endingHeading}
                        tabIndex={-1}
                        className="text-lg font-semibold"
                    >
                        {ENDING_TITLE[ending.kind]}
                    </h2>
                    <Alert
                        variant={
                            ending.kind === 'finished'
                                ? failedCount > 0
                                    ? 'warning'
                                    : 'success'
                                : ending.kind === 'aborted'
                                  ? 'info'
                                  : ending.kind === 'expired'
                                    ? 'warning'
                                    : 'destructive'
                        }
                        announce
                    >
                        {ending.text}
                    </Alert>
                </section>
            ) : null}

            {phase === 'review' ? (
                <section
                    className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="review-heading"
                >
                    <h2
                        id="review-heading"
                        ref={reviewHeading}
                        tabIndex={-1}
                        className="text-lg font-semibold"
                    >
                        Probelauf beendet: nichts wurde in Escola geschrieben
                    </h2>
                    {dryRunOk === 0 ? (
                        <Alert variant="warning">
                            Der Probelauf ist für kein Kind gelungen. Es gibt
                            nichts zu übertragen.
                        </Alert>
                    ) : (
                        <p>
                            {dryRunOk} von {kindern(planned.length)}{' '}
                            {dryRunOk === 1 ? 'ist' : 'sind'} bereit zur
                            Übertragung
                            {failedCount > 0
                                ? `; ${kinder(failedCount)} mit Fehler ${failedCount === 1 ? 'wird' : 'werden'} nicht übertragen`
                                : ''}
                            .
                        </p>
                    )}
                    <ButtonRow className="sm:w-fit">
                        {dryRunOk > 0 ? (
                            <Button
                                onClick={() => {
                                    setChecked(false);
                                    setConfirmError(null);
                                    setConfirmOpen(true);
                                }}
                            >
                                Dokumente übertragen …
                            </Button>
                        ) : null}
                        <Button variant="outline" onClick={endWithoutTransfer}>
                            Sammellauf beenden
                        </Button>
                    </ButtonRow>
                </section>
            ) : null}

            {results.length > 0 ? (
                <EscolaSection
                    icon={ListChecks}
                    tone="teal"
                    title={
                        dryRun ? 'Ergebnis des Probelaufs' : 'Ergebnisprotokoll'
                    }
                    description={
                        dryRun
                            ? 'Je Kind, Fehler zuerst.'
                            : 'Je Kind, Fehler zuerst. Rückgängig machen geht auf der Seite des Kindes (Link im Namen).'
                    }
                    panel={false}
                >
                    <ul className="flex flex-wrap gap-2">
                        {SUMMARY.map(({ outcomes, status, text }) => {
                            const number = results.filter((r) =>
                                outcomes.includes(r.outcome),
                            ).length;

                            return outcomes[0] === 'partial' &&
                                number === 0 ? null : (
                                <li key={text}>
                                    <StatusBadge
                                        status={number > 0 ? status : 'open'}
                                    >
                                        {`${number} ${dryRun && status === 'done' ? 'bereit' : text}`}
                                    </StatusBadge>
                                </li>
                            );
                        })}
                        {unprocessed > 0 ? (
                            <li>
                                <StatusBadge status="due">
                                    {`${unprocessed} nicht verarbeitet`}
                                </StatusBadge>
                            </li>
                        ) : null}
                    </ul>
                    <ClassicTable
                        title="Ergebnis je Kind"
                        note={results.length}
                        empty="Noch kein Kind verarbeitet."
                        minWidth="min-w-[44rem]"
                        columns={[
                            { label: 'Kind', width: 'w-56' },
                            { label: 'Klasse (Primar)', width: 'w-36' },
                            { label: 'Ergebnis', width: 'w-52' },
                            { label: 'Grund' },
                        ]}
                    >
                        {sorted.map((r) => (
                            <TableRow key={r.student_id}>
                                <TableCell className="font-medium">
                                    <TextLink
                                        href={`${base}/kinder/${r.student_id}`}
                                    >
                                        {r.name ??
                                            names.get(r.student_id)?.name}
                                    </TextLink>
                                </TableCell>
                                <TableCell>{r.class_name ?? '–'}</TableCell>
                                <TableCell>
                                    <StatusBadge
                                        status={OUTCOME_STATUS[r.outcome]}
                                    >
                                        {outcomeLabel(r.outcome, dryRun)}
                                    </StatusBadge>
                                    {r.rejected ? (
                                        <span className="mt-1 block text-muted-foreground">
                                            schon im Probelauf
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>{r.error ?? '–'}</TableCell>
                            </TableRow>
                        ))}
                    </ClassicTable>
                    {phase === 'done' && batchId !== null ? (
                        <TextLink
                            href={
                                props.batch_log
                                    ? `${base}/protokoll?lauf=${batchId}`
                                    : `${base}/protokoll`
                            }
                        >
                            Im Übertragungsprotokoll ansehen
                        </TextLink>
                    ) : null}
                </EscolaSection>
            ) : null}

            {resting ? (
                <div
                    className={cn(
                        'grid gap-6',
                        !classic && 'items-start lg:grid-cols-2',
                    )}
                >
                    {classic ? null : groups}
                    <EscolaLogin escola={escola} setup={setup} number={1} />
                </div>
            ) : null}

            {resting ? (
                <EscolaSection
                    icon={ClipboardCheck}
                    title="Probelauf"
                    number={2}
                    description="Der Probelauf schreibt keine Daten in Escola."
                    action={
                        <StatusBadge status={canStart ? 'active' : 'open'}>
                            {canStart ? 'Bereit' : 'Nicht verfügbar'}
                        </StatusBadge>
                    }
                >
                    {startError ? (
                        <Alert variant="destructive" announce>
                            {startError}
                        </Alert>
                    ) : null}
                    {count === 0 ? (
                        <p>
                            Noch niemand ist bereit. Für den Probelauf braucht
                            es eine bestätigte Zuordnung und signierte
                            Dokumente.
                        </p>
                    ) : blocked ? (
                        <p>
                            Die Übertragung ist gesperrt, bis die Einrichtung
                            vollständig ist.
                        </p>
                    ) : !loggedIn ? (
                        <p>Zuerst bei Escola anmelden.</p>
                    ) : (
                        <ButtonRow className="sm:w-fit">
                            <Button onClick={startDryRun}>
                                Probelauf für alle ({kinder(count)})
                            </Button>
                        </ButtonRow>
                    )}
                </EscolaSection>
            ) : null}

            {resting && classic ? groups : null}
            <SpecialNeedsNotice />

            <AlertDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="Dokumente übertragen?"
                description="Die signierten Dokumente werden in die Escola-Dossiers übertragen. Kinder mit Fehler im Probelauf werden nicht übertragen."
                confirmLabel={`${kinder(dryRunOk)} übertragen`}
                onConfirm={startTransfer}
            >
                <Checkbox
                    label={`Ich habe den Probelauf geprüft und übertrage die Dokumente von ${kindern(dryRunOk)} in ihre Escola-Dossiers.`}
                    checked={checked}
                    error={confirmError ?? undefined}
                    onChange={(e) => {
                        setChecked(e.target.checked);
                        setConfirmError(null);
                    }}
                />
            </AlertDialog>
        </AdminLayout>
    );
}
