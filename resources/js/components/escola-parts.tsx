import { Alert, Collapsible, CountBadge, cn } from '@eduksx/ui';
import {
    CountProgress,
    StatusBadge,
    useStil,
    type WorkStatus,
} from '@eduksx/ui/experimental';
import { ShieldCheck, TriangleAlert, X } from '@eduksx/ui/lucide';
import { Link } from '@inertiajs/react';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import type { EscolaSetup } from '@/components/escola-login';
import { IconCard, type IconTone } from '@/components/icon-card';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';

/** Stand der Einschulung (EscolaRoundProgress) */
export type RoundProgress = {
    total: number;
    transferred: number;
    /** bereit, auch wenn ein Teil schon übertragen ist */
    ready: number;
    without_link: number;
    without_documents: number;
    not_entering: number;
    label: string;
    complete: boolean;
};

/** Seitenkopf aller Seiten unter «Escola» */
export function EscolaHero(
    props: Omit<Parameters<typeof PictureHero>[0], 'page'>,
) {
    return <PictureHero {...props} page="escola" />;
}

/** Fehlende Einrichtung und Testbetrieb als zwei getrennte Hinweise (#1001). */
export function EscolaNotices({ setup }: { setup: EscolaSetup }) {
    return (
        <>
            {setup.problems.length > 0 ? (
                <Alert variant="warning" title="Übertragung gesperrt">
                    <div className="flex flex-col gap-2">
                        {setup.problems.map((problem) => (
                            <p key={problem.detail}>{problem.text}</p>
                        ))}
                        <Collapsible title="Technische Details">
                            <p>
                                Diese Umgebungsvariablen fehlen auf dem Server
                                oder sind nicht gültig gesetzt:
                            </p>
                            <ul className="list-disc pl-5">
                                {setup.problems.map((problem) => (
                                    <li
                                        key={problem.detail}
                                        className="font-mono text-sm wrap-anywhere"
                                    >
                                        {problem.detail}
                                    </li>
                                ))}
                            </ul>
                        </Collapsible>
                    </div>
                </Alert>
            ) : null}
            {setup.driver === 'fake' ? (
                <Alert variant="info" title="Testbetrieb">
                    Es werden keine Daten an Escola übertragen.
                </Alert>
            ) : null}
        </>
    );
}

/** Hinweis zur Beilage «Fördermassnahmen», getrennt von den übrigen Hinweisen; sagt nie, ob es eine gibt (Auflage 632). */
export function SpecialNeedsNotice({
    listed = false,
}: {
    /** Seite nennt Dokumente einzeln: die Beilage steht dort nur für Personen mit dem Recht dafür */
    listed?: boolean;
}) {
    return (
        <aside
            aria-label="Datenschutz"
            className="flex items-center gap-3 rounded-lg border border-border bg-card p-4 text-sm"
        >
            <ShieldCheck className="size-6 shrink-0 text-link" aria-hidden />
            <p>
                Die Beilage «Fördermassnahmen» wird nur in den Ordner der
                Schulleitung und SHP übertragen.{' '}
                {listed
                    ? 'Hier sieht sie nur, wer das Recht dafür hat.'
                    : 'Hier wird sie nie angezeigt.'}
            </p>
        </aside>
    );
}

/** Abschnitt: in «Campus» als Karte mit Symbol, in «Klassisch» wie bisher als Abschnitt mit Titel. */
export function EscolaSection({
    icon,
    tone = 'sky',
    title,
    description,
    action,
    number,
    panel = true,
    children,
}: {
    icon: LucideIcon;
    tone?: IconTone;
    title: string;
    description?: ReactNode;
    action?: ReactNode;
    /** Nummer im Stil «Klassisch» */
    number?: number;
    /** Rahmen im Stil «Klassisch» */
    panel?: boolean;
    children: ReactNode;
}) {
    if (useStil() === 'klassisch') {
        return (
            <PageSection
                number={number}
                title={title}
                description={
                    description || action ? (
                        <>
                            {description ? <div>{description}</div> : null}
                            {action ? <div>{action}</div> : null}
                        </>
                    ) : undefined
                }
                panel={panel}
                columns={1}
            >
                {children}
            </PageSection>
        );
    }

    return (
        <IconCard icon={icon} tone={tone} title={title} action={action}>
            {description ? (
                <div className="text-sm text-muted-foreground">
                    {description}
                </div>
            ) : null}
            {children}
        </IconCard>
    );
}

/** «x von y» mit Balken und Prozent */
export function EscolaProgress({
    label,
    done,
    total,
}: {
    label: string;
    done: number;
    total: number;
}) {
    return <CountProgress label={label} value={done} max={total} showPercent />;
}

/** Stand einer Übertragung mit Farbe, Symbol und Text */
export type TransferState =
    | 'transferred'
    | 'partial'
    | 'failed'
    | 'without_link'
    | 'ready';

const STATES: Record<
    TransferState,
    { status: WorkStatus; label: string; icon?: ReactNode }
> = {
    transferred: { status: 'done', label: 'Übertragen' },
    partial: { status: 'due', label: 'Teilweise übertragen' },
    failed: {
        status: 'overdue',
        label: 'Fehlgeschlagen',
        icon: <TriangleAlert />,
    },
    without_link: { status: 'open', label: 'Zuordnung fehlt' },
    ready: { status: 'active', label: 'Bereit' },
};

export function TransferBadge({ state }: { state: TransferState }) {
    const { status, label, icon } = STATES[state];

    return (
        <StatusBadge status={status} icon={icon}>
            {label}
        </StatusBadge>
    );
}

/** Ergebnis eines Versuchs im Protokoll; ein gelungener Probelauf ist noch keine Übertragung. */
export function AttemptBadge({
    status,
    dryRun,
}: {
    status: string;
    dryRun: boolean;
}) {
    if (status === 'failed') {
        return <TransferBadge state="failed" />;
    }
    if (status === 'undone') {
        return (
            <StatusBadge status="open" icon={<X />}>
                Rückgängig gemacht
            </StatusBadge>
        );
    }

    return dryRun ? (
        <StatusBadge status="active">Geprüft</StatusBadge>
    ) : (
        <TransferBadge state="transferred" />
    );
}

/** Aufklappbare Gruppe von Lernenden mit Anzahl; `attention` hebt sie hervor, solange jemand darin steht. */
export function StudentGroup({
    title,
    hint,
    students,
    attention = false,
}: {
    title: string;
    hint?: string;
    students: { id: string; name: string; class_name: string }[];
    attention?: boolean;
}) {
    const marked = attention && students.length > 0;

    return (
        <details
            className={cn(
                'rounded-lg border p-3',
                marked
                    ? 'border-value-amber-foreground bg-value-amber-soft text-value-amber-foreground'
                    : 'border-border bg-card',
            )}
        >
            <summary className="cursor-pointer font-medium">
                <span className="inline-flex w-[calc(100%-1.5rem)] items-center justify-between gap-3 align-middle">
                    <span className="inline-flex items-center gap-2">
                        {marked ? (
                            <TriangleAlert
                                className="size-4 shrink-0"
                                aria-hidden
                            />
                        ) : null}
                        {title}
                    </span>
                    <CountBadge
                        count={students.length}
                        max={9999}
                        label={`${students.length} Lernende`}
                    />
                </span>
            </summary>
            {hint ? <p className="mt-2 text-sm">{hint}</p> : null}
            {students.length === 0 ? (
                <p className="mt-2 text-sm">Keine.</p>
            ) : (
                <ul className="mt-2 flex max-h-80 flex-col gap-1 overflow-y-auto">
                    {students.map((student) => (
                        <li key={student.id}>
                            <Link
                                href={`/verwaltung/escola/kinder/${student.id}`}
                                className="underline underline-offset-4"
                            >
                                {student.name}
                            </Link>{' '}
                            <span
                                className={
                                    marked ? '' : 'text-muted-foreground'
                                }
                            >
                                ({student.class_name})
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </details>
    );
}

/** Datum und Uhrzeit, z. B. «30.12.2026, 14:05» */
export const dateTime = (value: string): string =>
    new Date(value).toLocaleString('de-CH', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
