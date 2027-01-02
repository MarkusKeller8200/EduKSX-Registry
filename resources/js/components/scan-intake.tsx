import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    FileDrop,
    NativeSelect,
    Progress,
    TableCell,
    TableRow,
    cn,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { Check, CircleCheck, Files, Trash2 } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ClassicTable } from '@/components/classic-table';
import { INTAKE_STATE, IntakeBadge } from '@/components/intake-badge';
import { PageSection } from '@/components/page-layout';
import { ScanReviewDialog } from '@/components/scan-review-dialog';
import { StickyActions } from '@/components/sticky-actions';
import { isException } from '@/hooks/use-scan-stack';
import type { ScanStack, StackRow } from '@/hooks/use-scan-stack';
import { FOCUS_RING } from '@/lib/focus';
import { ACCEPT, MAX_FILE_BYTES } from '@/lib/scan-reader';
import type { IntakeState, StackLimits } from '@/types/document-intake';
import { formatDate } from '@/types/shared';

type Filter = 'all' | 'open' | IntakeState;

const STATES = Object.keys(INTAKE_STATE) as IntakeState[];

const pagesText = (count: number) =>
    count === 1 ? '1 Seite' : `${count} Seiten`;

const sheets = (count: number) =>
    count === 1 ? '1 Blatt' : `${count} Blätter`;

export const rowPages = (row: StackRow) => row.pages.join(', ');

const matches = (row: StackRow, filter: Filter) =>
    filter === 'all' ||
    (filter === 'open' ? isException(row) : row.state === filter);

/** Register «Scan einlesen»: Dateien hineinziehen, alle erkannten Blätter verarbeiten, dann nur die Ausnahmen klären */
export function ScanIntake({
    stack,
    limits,
    classic,
}: {
    stack: ScanStack;
    limits: StackLimits;
    classic: boolean;
}) {
    const [filter, setFilter] = useState<Filter>('all');
    const [open, setOpen] = useState<number | null>(null);
    const [confirming, setConfirming] = useState(false);
    const { rows, exceptions } = stack;

    // auch wenn alle Seiten als leer gelten: Sonst sähe die Person nichts von ihrem Scan
    const hasList = rows.length > 0 || stack.blank.length > 0;

    const messages = <Messages stack={stack} />;
    const drop = <Drop stack={stack} limits={limits} />;
    const list = (
        <StackList
            stack={stack}
            filter={filter}
            onFilter={setFilter}
            onOpen={setOpen}
            onProcess={() => setConfirming(true)}
            classic={classic}
        />
    );

    return (
        <div className={cn('flex flex-col', classic ? 'gap-6' : 'gap-4')}>
            {messages}
            {classic ? (
                <>
                    <PageSection number={1} title="Scan wählen" columns={1}>
                        {drop}
                    </PageSection>
                    {hasList ? (
                        <PageSection
                            number={2}
                            title="Stapel prüfen"
                            panel={false}
                        >
                            {list}
                        </PageSection>
                    ) : null}
                </>
            ) : (
                <>
                    <section
                        aria-label="Scan wählen"
                        className="rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-5"
                    >
                        {drop}
                    </section>
                    {hasList ? list : null}
                </>
            )}
            <ScanReviewDialog
                stack={stack}
                current={rows.find((row) => row.key === open) ?? null}
                onSelect={setOpen}
            />
            <ProcessDialog
                stack={stack}
                open={confirming}
                onClose={() => setConfirming(false)}
                onDone={(failed) =>
                    setFilter(
                        failed > 0 || exceptions.length > 0 ? 'open' : 'all',
                    )
                }
            />
        </div>
    );
}

function Messages({ stack }: { stack: ScanStack }) {
    const { summary, exceptions, problems } = stack;
    const done = summary ? summary.stored + summary.paper : 0;
    const finished =
        done > 0 && exceptions.length === 0 && stack.selected.length === 0;
    const left = stack.rows.filter((row) => row.dropped).length;

    return (
        <>
            {problems.length > 0 ? (
                <Alert variant="destructive" announce>
                    {problems.map((problem) => (
                        <p key={problem}>{problem}</p>
                    ))}
                </Alert>
            ) : null}
            {summary && done > 0 ? (
                <Alert variant="success" announce>
                    <p>
                        {sheets(done)} verarbeitet
                        {summary.stored > 0
                            ? `, ${summary.stored} mit verschlüsseltem Scan`
                            : ''}
                        {summary.paper > 0
                            ? `, ${summary.paper} nur auf Papier bestätigt`
                            : ''}
                        .
                        {exceptions.length > 0
                            ? ` Noch zu klären: ${sheets(exceptions.length)}.`
                            : ''}
                    </p>
                </Alert>
            ) : null}
            {summary && summary.failed > 0 ? (
                <Alert variant="destructive" announce>
                    {sheets(summary.failed)} nicht verarbeitet. Der Grund steht
                    in der Liste unter «Prüfen».
                </Alert>
            ) : null}
            {finished ? (
                <Alert variant="warning" title="Lokale Scandatei löschen">
                    <p>
                        Der Stapel ist erledigt. Bitte löschen Sie die Datei auf
                        Computer, Laufwerk und Scanner:{' '}
                        <strong className="wrap-anywhere">
                            {stack.files.join(', ')}
                        </strong>
                        . Leeren Sie auch den Papierkorb.
                    </p>
                    {left > 0 ? (
                        <p>{sheets(left)} weggelassen und nicht abgelegt.</p>
                    ) : null}
                    {stack.blank.length > 0 ? (
                        <p>
                            {pagesText(stack.blank.length)} galten als leer.
                            Schauen Sie diese vorher an.
                        </p>
                    ) : null}
                </Alert>
            ) : null}
            {stack.lost ? (
                <Alert variant="info">
                    Die Seiten sind nicht mehr geladen. Zum Verarbeiten die
                    Datei bitte erneut einlesen.
                </Alert>
            ) : null}
        </>
    );
}

function Drop({ stack, limits }: { stack: ScanStack; limits: StackLimits }) {
    const { reading, checking } = stack;
    if (reading !== null) {
        return (
            <div className="flex flex-col gap-4">
                <Progress
                    label={`Codes lesen: ${reading.file}`}
                    value={reading.done}
                    max={reading.total}
                    hint={`Seite ${Math.min(reading.done + 1, reading.total)} von ${reading.total}. Das Lesen läuft auf Ihrem Computer.`}
                />
                <Button
                    variant="outline"
                    className="w-fit"
                    onClick={stack.cancel}
                >
                    Abbrechen
                </Button>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            <FileDrop
                files={[]}
                onFilesChange={(files) => void stack.add(files)}
                label={
                    stack.pageCount > 0
                        ? 'Weitere Dateien hier ablegen'
                        : 'Dateien hier ablegen'
                }
                accept={ACCEPT}
                typeLabel="PDF, PNG oder JPEG"
                maxSize={MAX_FILE_BYTES}
                multiple
                disabled={stack.busy}
            />
            <p className="text-sm text-muted-foreground">
                Höchstens {limits.pages} Seiten im Stapel. Die Codes werden im
                Browser gelesen.
            </p>
            <p role="status" className="text-sm empty:hidden">
                {checking ? 'Codes werden geprüft …' : ''}
            </p>
        </div>
    );
}

function StackList({
    stack,
    filter,
    onFilter,
    onOpen,
    onProcess,
    classic,
}: {
    stack: ScanStack;
    filter: Filter;
    onFilter: (filter: Filter) => void;
    onOpen: (key: number) => void;
    onProcess: () => void;
    classic: boolean;
}) {
    const [clearing, setClearing] = useState(false);
    const { rows, selected, exceptions } = stack;
    const shown = rows.filter((row) => matches(row, filter));
    const count = (state: IntakeState) =>
        rows.filter((row) => row.state === state).length;
    const present = STATES.filter((state) => count(state) > 0);
    const scans = selected.filter((row) => row.entry?.stores_scan).length;
    const papers = selected.length - scans;

    const choices: { id: Filter; label: string; count: number }[] = [
        { id: 'all', label: 'Alle', count: rows.length },
        { id: 'open', label: 'Zu klären', count: exceptions.length },
        ...present.map((state) => ({
            id: state,
            label: INTAKE_STATE[state].label,
            count: count(state),
        })),
    ];

    const process = (
        <ButtonRow className="sm:w-fit">
            <Button
                variant="outline"
                icon={<Trash2 className="size-4" />}
                disabled={stack.busy}
                onClick={() =>
                    selected.length > 0 || exceptions.length > 0
                        ? setClearing(true)
                        : stack.clear()
                }
            >
                Stapel leeren
            </Button>
            <Button
                icon={<Check className="size-4" />}
                disabled={selected.length === 0 || stack.busy}
                onClick={onProcess}
            >
                {sheets(selected.length)} verarbeiten
            </Button>
        </ButtonRow>
    );

    return (
        <>
            {classic ? (
                <div className="max-w-xs">
                    <NativeSelect
                        aria-label="Status"
                        value={filter}
                        onChange={(event) =>
                            onFilter(event.target.value as Filter)
                        }
                    >
                        {choices.map((choice) => (
                            <option key={choice.id} value={choice.id}>
                                {choice.label} ({choice.count})
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            ) : (
                <Filters choices={choices} value={filter} onChange={onFilter} />
            )}
            {stack.blank.length > 0 ? (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                    <p>
                        {pagesText(stack.blank.length)} ohne Inhalt
                        beiseitegelegt ({stack.blank.join(', ')}).
                    </p>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={stack.showBlank}
                    >
                        In die Liste aufnehmen
                    </Button>
                </div>
            ) : null}
            <ClassicTable
                title={classic ? 'Blätter' : 'Stapel prüfen'}
                note={
                    <span role="status">
                        {shown.length === rows.length
                            ? sheets(rows.length)
                            : `${shown.length} von ${rows.length}`}
                    </span>
                }
                actions={
                    exceptions.length > 0 ? (
                        <Button
                            variant="outline"
                            disabled={stack.busy}
                            onClick={() => onOpen(exceptions[0].key)}
                        >
                            Ausnahmen klären ({exceptions.length})
                        </Button>
                    ) : null
                }
                minWidth="min-w-[52rem]"
                empty={
                    filter === 'open'
                        ? 'Nichts mehr zu klären.'
                        : 'Kein Blatt mit diesem Status.'
                }
                columns={[
                    { label: 'Übernehmen', width: 'w-28' },
                    { label: 'Seite', width: 'w-20' },
                    { label: 'Kind' },
                    { label: 'Formular' },
                    { label: 'Status', width: 'w-56' },
                    { label: 'Aktion', width: 'w-32' },
                ]}
            >
                {shown.map((row) => (
                    <Row
                        key={row.key}
                        row={row}
                        stack={stack}
                        onOpen={() => onOpen(row.key)}
                    />
                ))}
            </ClassicTable>
            <StickyActions className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card">
                <p>
                    {selected.length === 0
                        ? 'Kein Blatt zum Verarbeiten ausgewählt.'
                        : [
                              scans > 0
                                  ? `${scans} ${scans === 1 ? 'Scan' : 'Scans'} verschlüsselt ablegen`
                                  : '',
                              papers > 0
                                  ? `${papers} nur auf Papier bestätigen`
                                  : '',
                          ]
                              .filter(Boolean)
                              .join(' · ')}
                    {exceptions.length > 0 ? (
                        <span className="block text-sm text-muted-foreground">
                            {sheets(exceptions.length)}{' '}
                            {exceptions.length === 1 ? 'bleibt' : 'bleiben'}{' '}
                            offen.
                        </span>
                    ) : null}
                </p>
                {process}
            </StickyActions>
            <AlertDialog
                open={clearing}
                onOpenChange={setClearing}
                title="Stapel leeren?"
                confirmLabel="Stapel leeren"
                onConfirm={() => {
                    stack.clear();
                    setClearing(false);
                }}
            >
                {sheets(selected.length + exceptions.length)} noch nicht
                verarbeitet. Die Scandatei auf Ihrem Computer bleibt, bereits
                abgelegte Scans auch.
            </AlertDialog>
        </>
    );
}

function Filters({
    choices,
    value,
    onChange,
}: {
    choices: { id: Filter; label: string; count: number }[];
    value: Filter;
    onChange: (filter: Filter) => void;
}) {
    return (
        <div
            role="group"
            aria-label="Nach Status filtern"
            className="flex flex-wrap gap-2"
        >
            {choices.map((choice) => {
                const state =
                    choice.id === 'all' || choice.id === 'open'
                        ? null
                        : INTAKE_STATE[choice.id];
                const Icon =
                    state?.icon ?? (choice.id === 'all' ? Files : CircleCheck);

                return (
                    <button
                        key={choice.id}
                        type="button"
                        aria-pressed={value === choice.id}
                        onClick={() => onChange(choice.id)}
                        className={cn(
                            'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border-2 px-3 text-sm',
                            FOCUS_RING,
                            value === choice.id
                                ? 'border-primary-mark bg-secondary text-secondary-foreground'
                                : 'border-border bg-card text-card-foreground hover:bg-muted',
                        )}
                    >
                        <Icon className="size-4" aria-hidden />
                        {choice.label}
                        <span className="font-bold tabular-nums">
                            {choice.count}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

function Row({
    row,
    stack,
    onOpen,
}: {
    row: StackRow;
    stack: ScanStack;
    onOpen: () => void;
}) {
    const { entry } = row;
    const student = entry?.student;
    const name = student
        ? `${entry.document_label} von ${student.name}`
        : `Seite ${rowPages(row)}`;

    return (
        <TableRow className={cn(row.dropped && 'text-muted-foreground')}>
            <TableCell>
                {row.ready ? (
                    <Checkbox
                        label={<span className="sr-only">{name}</span>}
                        checked={!row.dropped}
                        disabled={stack.busy}
                        onChange={(event) =>
                            stack.drop(row, !event.target.checked)
                        }
                    />
                ) : (
                    '–'
                )}
            </TableCell>
            <TableCell className="tabular-nums">{rowPages(row)}</TableCell>
            <TableCell>
                {student ? (
                    <>
                        {student.name}
                        <span className="block text-sm text-muted-foreground">
                            {[student.class, student.school]
                                .filter(Boolean)
                                .join(', ')}
                        </span>
                    </>
                ) : (
                    '–'
                )}
            </TableCell>
            <TableCell>
                {entry?.document_label ? (
                    <>
                        {entry.document_label}
                        <span className="block text-sm text-muted-foreground">
                            gedruckt am {formatDate(entry.printed_on)}
                        </span>
                    </>
                ) : (
                    '–'
                )}
            </TableCell>
            <TableCell>
                <IntakeBadge state={row.state} />
                {row.dropped ? (
                    <span className="mt-1 block text-sm">Weggelassen</span>
                ) : null}
            </TableCell>
            <TableCell>
                <Button
                    size="sm"
                    variant="outline"
                    className="w-24"
                    onClick={onOpen}
                >
                    {isException(row) ? 'Prüfen' : 'Vorschau'}
                    <span className="sr-only">: {name}</span>
                </Button>
            </TableCell>
        </TableRow>
    );
}

/** Bewusste Bestätigung für den ganzen Stapel (Auflage 775), danach Fortschritt je Blatt */
function ProcessDialog({
    stack,
    open,
    onClose,
    onDone,
}: {
    stack: ScanStack;
    open: boolean;
    onClose: () => void;
    onDone: (failed: number) => void;
}) {
    const [checked, setChecked] = useState(false);
    const [tried, setTried] = useState(false);
    const { selected, storing, waiting } = stack;
    const papers = selected.filter((row) => !row.entry?.stores_scan).length;
    const close = () => {
        setChecked(false);
        setTried(false);
        onClose();
    };
    const facts: ReactNode[] = [
        'Ein erkannter Code beweist keine Unterschrift. Bestätigen Sie nur, was Sie auf dem Papier geprüft haben.',
        papers > 0
            ? `Bei ${sheets(papers)} kann die AHV-Nummer auf dem Formular stehen. Dort wird kein Scan gespeichert; bitte das Papier aufbewahren. Bei «Personaldaten» erst bestätigen, wenn alle Unterschriften vorliegen, und Korrekturen erst danach eintragen.`
            : null,
        'Laufende digitale Unterschriften dieser Dokumente werden zurückgezogen.',
        'Die Bestätigung wird mit Ihrem Namen protokolliert.',
    ].filter((fact) => fact !== null);

    return (
        <AlertDialog
            open={open}
            onOpenChange={(next) => {
                if (!next && storing === null) {
                    close();
                }
            }}
            title={`${sheets(storing?.total ?? selected.length)} verarbeiten?`}
            confirmLabel="Bestätigen und verarbeiten"
            tone="default"
            onConfirm={async () => {
                if (!checked) {
                    setTried(true);
                    throw new Error('unchecked');
                }
                const { failed } = await stack.process();
                onDone(failed);
                close();
            }}
        >
            {storing !== null ? (
                <div className="flex flex-col gap-4">
                    <Progress
                        label="Blätter verarbeiten"
                        value={storing.done}
                        max={storing.total}
                        hint={
                            waiting
                                ? `Blatt ${storing.done + 1} von ${storing.total}. Kurze Pause, weil viele Blätter in kurzer Zeit kamen; es geht von selbst weiter.`
                                : `Blatt ${storing.done + 1} von ${storing.total}`
                        }
                    />
                    <Button
                        variant="outline"
                        className="w-fit"
                        onClick={stack.cancel}
                    >
                        Nach diesem Blatt anhalten
                    </Button>
                </div>
            ) : (
                <div className="flex flex-col gap-4">
                    <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
                        {facts.map((fact, i) => (
                            <li key={i}>{fact}</li>
                        ))}
                    </ul>
                    <Checkbox
                        label="Alle nötigen Unterschriften sind auf dem Blatt"
                        hint="Im Zweifel bei der Klassenlehrperson nachfragen."
                        checked={checked}
                        onChange={(event) => setChecked(event.target.checked)}
                        error={
                            tried && !checked
                                ? 'Bitte bestätigen, dass alle nötigen Unterschriften auf dem Blatt sind.'
                                : undefined
                        }
                    />
                </div>
            )}
        </AlertDialog>
    );
}
