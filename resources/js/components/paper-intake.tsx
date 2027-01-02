import { Alert, Button, Field, Input, cn } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import {
    Check,
    ClipboardCheck,
    Info,
    RotateCcw,
    ScanLine,
} from '@eduksx/ui/lucide';
import type { FormEvent, ReactNode } from 'react';
import { INTAKE_STATE, IntakeBadge } from '@/components/intake-badge';
import { IconCard } from '@/components/icon-card';
import { PageSection } from '@/components/page-layout';
import { CameraButton, PaperCamera } from '@/components/paper-camera';
import { TextLink } from '@/components/text-link';
import type { PaperCode } from '@/hooks/use-paper-code';
import type { PaperResult } from '@/types/document-intake';
import { formatDate } from '@/types/shared';

const INTRO =
    'QR-Code am Rand des Blatts mit dem Scanner lesen oder den Dokumentcode eintippen.';

/** Register «Papier zuordnen»: links der Code, rechts das Ergebnis; danach gleich das nächste Blatt */
export function PaperIntake({
    paper,
    classic,
    onScan,
}: {
    paper: PaperCode;
    classic: boolean;
    /** zum Register «Scan einlesen» */
    onScan: () => void;
}) {
    const problem = paper.problem ? (
        <Alert variant="destructive" announce>
            {paper.problem}
        </Alert>
    ) : null;
    const several = (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4 text-card-foreground">
            <p>Mehrere Blätter als Datei? Lesen Sie sie im Stapel ein.</p>
            <Button variant="outline" onClick={onScan}>
                Scan einlesen
            </Button>
        </div>
    );

    if (classic) {
        return (
            <div className="flex flex-col gap-6">
                {problem}
                <PageSection
                    number={1}
                    title="Code prüfen"
                    description={<p>{INTRO}</p>}
                    columns={1}
                >
                    <CodeForm paper={paper} />
                </PageSection>
                <PageSection number={2} title="Zuordnung" columns={1}>
                    <Result paper={paper} />
                </PageSection>
                {paper.count > 0 ? (
                    <PageSection
                        number={3}
                        title="Zuletzt bestätigt"
                        columns={1}
                    >
                        <Recent paper={paper} />
                    </PageSection>
                ) : null}
                {several}
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            {problem}
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <IconCard icon={ScanLine} title="Dokumentcode prüfen">
                    <p>{INTRO}</p>
                    <CodeForm paper={paper} />
                </IconCard>
                <div className="flex min-w-0 flex-col gap-4">
                    <IconCard icon={ClipboardCheck} title="Prüfergebnis">
                        <Result paper={paper} />
                    </IconCard>
                    {paper.count > 0 ? (
                        <IconCard icon={Check} title="Zuletzt bestätigt">
                            <Recent paper={paper} />
                        </IconCard>
                    ) : null}
                </div>
            </div>
            {several}
        </div>
    );
}

function CodeForm({ paper }: { paper: PaperCode }) {
    const { camera } = paper;

    return (
        <form
            className="flex max-w-xl flex-col gap-4"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                paper.check();
            }}
        >
            <Field
                label="Dokumentcode"
                hint="Zum Beispiel 7K4M-Q2PX-R9TB. Leerzeichen, Bindestriche und Grossschreibung spielen keine Rolle."
                error={paper.error}
                required
            >
                <Input
                    ref={paper.input}
                    value={paper.code}
                    onChange={(event) => paper.setCode(event.target.value)}
                    maxLength={64}
                    autoComplete="off"
                    autoCapitalize="characters"
                    spellCheck={false}
                    className="h-12 font-mono text-lg"
                    // mit offener Kamera deckte die Bildschirmtastatur sie zu
                    autoFocus={!camera.open}
                />
            </Field>
            <ButtonRow className="sm:w-fit">
                <Button type="submit" loading={paper.busy === 'check'}>
                    Code prüfen
                </Button>
                {camera.open ? null : <CameraButton />}
            </ButtonRow>
            {camera.open ? (
                <PaperCamera
                    onCode={paper.checkFromCamera}
                    onClose={camera.close}
                />
            ) : null}
        </form>
    );
}

function Result({ paper }: { paper: PaperCode }) {
    const { result } = paper;
    if (result === null) {
        return (
            <p role="status" className="text-muted-foreground">
                {paper.error
                    ? 'Keine Zuordnung. Bitte den Code prüfen.'
                    : paper.count > 0
                      ? 'Bestätigt. Bereit für das nächste Blatt.'
                      : 'Hier erscheinen Kind und Formular, sobald ein Code geprüft ist.'}
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <div role="status" className="flex flex-col gap-4">
                <div>
                    <IntakeBadge state={result.state} />
                </div>
                <Details result={result} />
                {result.state === 'recognized' ? (
                    <Note>
                        Bitte mit dem Papier abgleichen: Kind und Formular.
                        Bestätigen Sie nur, wenn alle nötigen Unterschriften auf
                        dem Blatt sind; im Zweifel bei der Klassenlehrperson
                        nachfragen. Die Bestätigung wird mit Ihrem Namen
                        protokolliert.
                    </Note>
                ) : (
                    <p>
                        {result.note ??
                            (result.state === 'existing'
                                ? 'Die Unterschrift auf Papier ist bereits bestätigt.'
                                : INTAKE_STATE[result.state].meaning)}
                    </p>
                )}
                {result.state === 'recognized' && result.note ? (
                    <Alert variant="warning">{result.note}</Alert>
                ) : null}
                {result.signature_running ? (
                    <Alert variant="warning">
                        Für dieses Dokument läuft eine digitale Unterschrift.
                        Mit «Papier bestätigen» wird sie zurückgezogen.
                    </Alert>
                ) : null}
                {result.signature_hidden ? (
                    <p className="text-sm text-muted-foreground">
                        Eine allfällige digitale Unterschrift dieses Dokuments
                        wird mit dem Bestätigen zurückgezogen.
                    </p>
                ) : null}
            </div>
            <ButtonRow className="max-sm:flex-col sm:w-fit">
                {result.state === 'recognized' ? (
                    <Button
                        icon={<Check className="size-4" />}
                        loading={paper.busy === 'confirm'}
                        disabled={paper.busy === 'check'}
                        onClick={paper.confirm}
                    >
                        Papier bestätigen
                    </Button>
                ) : null}
                <Button
                    variant="outline"
                    icon={<RotateCcw className="size-4" />}
                    onClick={paper.reset}
                >
                    Anderen Code prüfen
                </Button>
            </ButtonRow>
        </div>
    );
}

function Details({ result }: { result: PaperResult }) {
    const { student } = result;
    const rows: [string, ReactNode][] = [
        [
            'Kind',
            <TextLink key="kind" href={`/verwaltung/kinder/${student.id}`}>
                {student.name}
            </TextLink>,
        ],
        ['Klasse', student.class ?? '–'],
        ['Schulhaus', student.school],
        ['Einschulung', student.round],
        ['Formular', result.document_label],
        [
            'Formularversion',
            `${result.current ? 'Aktuell' : 'Älterer Stand'}, gedruckt am ${formatDate(result.printed_on)}`,
        ],
    ];

    return (
        <dl className="divide-y divide-border border-y border-border">
            {rows.map(([label, value]) => (
                <div
                    key={label}
                    className="grid gap-x-4 py-2 sm:grid-cols-[9rem_1fr]"
                >
                    <dt className="font-semibold">{label}</dt>
                    <dd className="wrap-anywhere">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function Note({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <p
            className={cn(
                'flex items-start gap-3 rounded-lg bg-warning-soft px-4 py-3 text-foreground',
                className,
            )}
        >
            <Info className="mt-0.5 size-5 shrink-0 text-warning" aria-hidden />
            <span>{children}</span>
        </p>
    );
}

function Recent({ paper }: { paper: PaperCode }) {
    return (
        <>
            <p>
                {paper.count === 1
                    ? '1 Blatt bestätigt'
                    : `${paper.count} Blätter bestätigt`}
                , seit die Seite offen ist.
            </p>
            <ul className="flex flex-col divide-y divide-border">
                {paper.recent.map((item) => (
                    <li key={item.key} className="py-2">
                        <span className="font-semibold">{item.name}</span>
                        <span className="block text-sm text-muted-foreground">
                            {item.document}
                        </span>
                    </li>
                ))}
            </ul>
        </>
    );
}
