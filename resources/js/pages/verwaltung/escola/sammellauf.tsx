import { Head, Link, router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
import { useCallback, useEffect, useRef, useState } from 'react';
import EscolaLogin, {
    type EscolaSetup,
    type EscolaState,
} from '@/components/escola-login';
import AdminLayout from '@/layouts/admin-layout';
import { postJson } from '@/lib/post-json';

type StudentRef = { id: string; name: string; class_name: string };

type Progress = {
    total: number;
    transferred: number;
    partial: number;
    without_link: number;
    pending: number;
    without_documents: number;
    not_entering: number;
    label: string;
    complete: boolean;
};

type Props = {
    escola: EscolaState;
    setup: EscolaSetup;
    round: { id: string; name: string; school_year: string };
    ready: StudentRef[];
    without_link: StudentRef[];
    without_documents: StudentRef[];
    transferred: StudentRef[];
    not_entering_count: number;
    progress: Progress;
    batch: { id: string; phase: string; total: number; done: number } | null;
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

type StartResult = {
    batch_id: string;
    phase: string;
    planned: string[];
    expires_at: string | null;
};

type Problem = { error_code?: string; error?: string; message?: string };

type Phase = 'idle' | 'dry_run' | 'review' | 'transfer' | 'done';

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

function haltText(status: number, data: Problem | null): Ending {
    if (status === 423) {
        return {
            kind: 'error',
            text: 'Angehalten: Bitte bestätigen Sie die Aktion mit dem zweiten Faktor (Administration › Bestätigen) und starten Sie den Sammellauf danach neu.',
        };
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
    const [batchId, setBatchId] = useState<string | null>(null);
    const [planned, setPlanned] = useState<string[]>([]);
    const [processed, setProcessed] = useState(0);
    const [results, setResults] = useState<StepResult[]>([]);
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
    const expiresRef = useRef<string | null>(escola.expires_at);
    const progressHeading = useRef<HTMLHeadingElement>(null);
    const resultHeading = useRef<HTMLHeadingElement>(null);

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

    // Warnung beim Verlassen, solange ein Lauf arbeitet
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
            ],
        });
    }, []);

    const finish = useCallback(
        (end: Ending) => {
            setEnding(end);
            setPhase('done');
            setRunning(false);
            setStopping(false);
            setLive(end.text);
            refresh();
            window.setTimeout(() => resultHeading.current?.focus(), 0);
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

    /** Kinder nacheinander; hält bei Abbrechen, Ablauf, schweren Fehlern und Antworten 401/409/423/429. */
    const loop = async (
        id: string,
        ids: string[],
        step: 'probelauf' | 'uebertragen',
    ): Promise<'continue' | 'stopped'> => {
        const dryRun = step === 'probelauf';
        let done = 0;
        let ok = 0;
        for (const studentId of ids) {
            if (stopRef.current) {
                await endBatch(id);
                finish({
                    kind: 'aborted',
                    text: `Der Sammellauf wurde abgebrochen (${done} von ${ids.length} Kindern ${dryRun ? 'geprüft' : 'verarbeitet'}). Die Escola-Anmeldung wurde beendet.`,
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
                if (response.status !== 423) {
                    await endBatch(id);
                }
                finish(haltText(response.status, response.data));

                return 'stopped';
            }
            const result = response.data;
            expiresRef.current = result.expires_at;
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
                setLive(
                    `${done} von ${ids.length} Kindern ${dryRun ? 'geprüft' : 'verarbeitet'}.`,
                );
            }
            if (result.fatal) {
                finish(
                    result.error_code === 'session_expired'
                        ? haltText(401, result)
                        : {
                              kind: 'error',
                              text: `Der Sammellauf wurde abgebrochen: ${result.error ?? 'schwerer Fehler'} Die Escola-Anmeldung wurde beendet.`,
                          },
                );

                return 'stopped';
            }
            if (result.finished) {
                finish({
                    kind: 'finished',
                    text: `Sammellauf abgeschlossen: ${done} von ${ids.length} Kindern verarbeitet. Die Escola-Anmeldung wurde beendet.`,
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
        if (!response.ok || response.data === null) {
            setStartError(haltText(response.status, response.data).text);

            return;
        }
        const start = response.data;
        setBatchId(start.batch_id);
        setPlanned(start.planned);
        expiresRef.current = start.expires_at;
        setPhase('dry_run');
        setRunning(true);
        setLive(
            `Probelauf gestartet für ${start.planned.length} Kinder. Es wird nichts in Escola geschrieben.`,
        );
        window.setTimeout(() => progressHeading.current?.focus(), 0);
        const state = await loop(start.batch_id, start.planned, 'probelauf');
        if (state === 'continue') {
            setRunning(false);
            setPhase('review');
            setLive(
                `Probelauf beendet: ${start.planned.length} von ${start.planned.length} Kindern geprüft.`,
            );
            window.setTimeout(() => resultHeading.current?.focus(), 0);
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
            if (response.status !== 423) {
                await endBatch(batchId);
            }
            finish(haltText(response.status, response.data));

            return;
        }
        const next = response.data;
        setConfirmOpen(false);
        setPlanned(next.planned);
        setResults([]);
        setProcessed(0);
        stopRef.current = false;
        setPhase('transfer');
        setRunning(true);
        setLive(`Übertragung gestartet für ${next.planned.length} Kinder.`);
        window.setTimeout(() => progressHeading.current?.focus(), 0);
        const state = await loop(batchId, next.planned, 'uebertragen');
        if (state === 'continue') {
            // letztes Kind schon erledigt: Server hat nicht abgemeldet → Lauf beenden
            await endBatch(batchId);
            finish({
                kind: 'finished',
                text: `Sammellauf abgeschlossen: ${next.planned.length} von ${next.planned.length} Kindern verarbeitet. Die Escola-Anmeldung wurde beendet.`,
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

    const endOpenBatch = async () => {
        if (props.batch !== null) {
            await endBatch(props.batch.id);
            refresh();
        }
    };

    const dryRun = phase === 'dry_run' || phase === 'review';
    const sorted = [...results].sort(
        (a, b) => ORDER[a.outcome] - ORDER[b.outcome],
    );
    const failedCount = results.filter(
        (r) => r.outcome === 'failed' || r.outcome === 'partial',
    ).length;

    return (
        <AdminLayout>
            <Head title={`Sammellauf: ${round.name}`} />
            <p>
                <Link
                    href="/verwaltung/escola"
                    className="underline underline-offset-4"
                >
                    Zurück zur Übersicht Escola
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Sammellauf für die ganze Einschulung
            </h1>
            <p>
                {round.name} ({round.school_year}). Zuerst prüft ein Probelauf
                alle bereiten Kinder, dann bestätigen Sie die Übertragung für
                alle zusammen. Die Escola-Anmeldung gilt höchstens{' '}
                {setup.session_minutes} Minuten und endet nach dem Lauf.
            </p>

            <span role="status" aria-live="polite" className="sr-only">
                {live}
            </span>

            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt className="font-medium">Stand</dt>
                <dd>{props.progress.label}</dd>
                <dt className="font-medium">Bereit</dt>
                <dd>{props.ready.length}</dd>
                <dt className="font-medium">Ohne bestätigte Zuordnung</dt>
                <dd>{props.without_link.length}</dd>
                <dt className="font-medium">Ohne signierte Dokumente</dt>
                <dd>{props.without_documents.length}</dd>
                <dt className="font-medium">Schon übertragen</dt>
                <dd>{props.transferred.length}</dd>
                <dt className="font-medium">Nicht eintretend</dt>
                <dd>{props.not_entering_count}</dd>
            </dl>

            {props.batch !== null && phase === 'idle' ? (
                <Alert
                    variant="warning"
                    action={
                        <Button variant="outline" onClick={endOpenBatch}>
                            Offenen Sammellauf beenden
                        </Button>
                    }
                >
                    Ein Sammellauf dieser Einschulung ist noch offen (
                    {props.batch.done} von {props.batch.total} Kindern). Bitte
                    beenden und neu starten.
                </Alert>
            ) : null}

            {!setup.folders ? (
                <Alert variant="warning">
                    Die Zielordner in Escola sind nicht eingerichtet. Es ist
                    keine Übertragung möglich.
                </Alert>
            ) : null}

            {phase === 'idle' || phase === 'done' ? (
                <EscolaLogin escola={escola} setup={setup} />
            ) : null}

            {phase === 'idle' || phase === 'done' ? (
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="start-heading"
                >
                    <h2 id="start-heading" className="text-lg font-semibold">
                        Probelauf
                    </h2>
                    {startError ? (
                        <Alert variant="destructive" announce>
                            {startError}
                        </Alert>
                    ) : null}
                    {props.ready.length === 0 ? (
                        <p>Kein Kind ist für den Sammellauf bereit.</p>
                    ) : !escola.authenticated ? (
                        <p className="text-sm text-muted-foreground">
                            Für den Sammellauf zuerst bei Escola anmelden.
                        </p>
                    ) : (
                        <div className="flex flex-col gap-1">
                            <div>
                                <Button
                                    onClick={startDryRun}
                                    disabled={!setup.folders}
                                >
                                    Probelauf für alle ({props.ready.length}{' '}
                                    Kinder)
                                </Button>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Der Probelauf schreibt nichts in Escola.
                            </p>
                        </div>
                    )}
                </section>
            ) : null}

            {phase === 'dry_run' || phase === 'transfer' ? (
                <section
                    className="flex flex-col gap-3"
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
                    <progress
                        className="w-full"
                        max={Math.max(planned.length, 1)}
                        value={processed}
                        aria-labelledby="progress-heading"
                        aria-describedby="progress-text"
                    />
                    <p id="progress-text">
                        {processed} von {planned.length} Kindern{' '}
                        {phase === 'dry_run' ? 'geprüft' : 'verarbeitet'}
                    </p>
                    <div>
                        <Button
                            variant="outline"
                            loading={stopping}
                            onClick={() => {
                                stopRef.current = true;
                                setStopping(true);
                                setLive('Wird angehalten …');
                            }}
                        >
                            {stopping ? 'Wird angehalten …' : 'Abbrechen'}
                        </Button>
                    </div>
                </section>
            ) : null}

            {ending !== null ? (
                <Alert
                    variant={
                        ending.kind === 'finished'
                            ? 'success'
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
            ) : null}

            {phase === 'review' ? (
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="review-heading"
                >
                    <h2 id="review-heading" className="text-lg font-semibold">
                        Probelauf beendet: nichts wurde in Escola geschrieben
                    </h2>
                    {dryRunOk === 0 ? (
                        <Alert variant="warning">
                            Der Probelauf ist für kein Kind gelungen. Es gibt
                            nichts zu übertragen.
                        </Alert>
                    ) : (
                        <p>
                            {dryRunOk} von {planned.length} Kindern sind bereit
                            zur Übertragung
                            {failedCount > 0
                                ? `; ${failedCount} mit Fehler werden nicht übertragen`
                                : ''}
                            .
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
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
                    </div>
                </section>
            ) : null}

            {results.length > 0 ? (
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="result-heading"
                >
                    <h2
                        id="result-heading"
                        ref={resultHeading}
                        tabIndex={-1}
                        className="text-lg font-semibold"
                    >
                        {dryRun ? 'Ergebnis des Probelaufs' : 'Ergebnis'}
                    </h2>
                    {!dryRun ? (
                        <p className="text-sm text-muted-foreground">
                            Rückgängig machen geht auf der Seite des Kindes
                            (Link im Namen). Danach endet die Escola-Anmeldung.
                        </p>
                    ) : null}
                    <Table scrollLabel="Ergebnis je Kind">
                        <TableCaption>
                            Ergebnis je Kind, Fehler zuerst
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Kind</TableHead>
                                <TableHead>Klasse (Primar)</TableHead>
                                <TableHead>Ergebnis</TableHead>
                                <TableHead>Grund</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sorted.length === 0 ? (
                                <TableEmpty colSpan={4}>
                                    Noch kein Kind verarbeitet.
                                </TableEmpty>
                            ) : (
                                sorted.map((r) => (
                                    <TableRow key={r.student_id}>
                                        <TableCell>
                                            <Link
                                                href={`${base}/kinder/${r.student_id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {r.name ??
                                                    names.get(r.student_id)
                                                        ?.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {r.class_name ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            {outcomeLabel(r.outcome, dryRun)}
                                        </TableCell>
                                        <TableCell>{r.error ?? '–'}</TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </section>
            ) : ending !== null ? (
                <h2
                    ref={resultHeading}
                    tabIndex={-1}
                    className="text-lg font-semibold"
                >
                    Ergebnis
                </h2>
            ) : null}

            {phase === 'idle' || phase === 'done' ? (
                <section
                    className="flex flex-col gap-2"
                    aria-labelledby="groups-heading"
                >
                    <h2 id="groups-heading" className="text-lg font-semibold">
                        Kinder dieser Einschulung
                    </h2>
                    <Group title="Bereit" students={props.ready} />
                    <Group
                        title="Ohne bestätigte Zuordnung"
                        hint="Zuordnung auf der Seite des Kindes bestätigen."
                        students={props.without_link}
                    />
                    <Group
                        title="Ohne signierte Dokumente"
                        students={props.without_documents}
                    />
                    <Group
                        title="Schon übertragen"
                        students={props.transferred}
                    />
                </section>
            ) : null}

            <AlertDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="Dokumente übertragen?"
                description="Die signierten Dokumente werden in die Escola-Dossiers übertragen. Kinder mit Fehler im Probelauf werden nicht übertragen."
                confirmLabel={`${dryRunOk} Kinder übertragen`}
                onConfirm={startTransfer}
            >
                <Checkbox
                    label={`Ich habe den Probelauf geprüft und übertrage die Dokumente von ${dryRunOk} Kindern in ihre Escola-Dossiers.`}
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

function Group({
    title,
    hint,
    students,
}: {
    title: string;
    hint?: string;
    students: StudentRef[];
}) {
    return (
        <details className="rounded-md border border-border p-3">
            <summary className="cursor-pointer font-medium">
                {title} ({students.length})
            </summary>
            {hint ? (
                <p className="mt-2 text-sm text-muted-foreground">{hint}</p>
            ) : null}
            {students.length === 0 ? (
                <p className="mt-2 text-sm">Keine.</p>
            ) : (
                <ul className="mt-2 flex flex-col gap-1">
                    {students.map((s) => (
                        <li key={s.id}>
                            <Link
                                href={`/verwaltung/escola/kinder/${s.id}`}
                                className="underline underline-offset-4"
                            >
                                {s.name}
                            </Link>{' '}
                            <span className="text-muted-foreground">
                                ({s.class_name})
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </details>
    );
}
