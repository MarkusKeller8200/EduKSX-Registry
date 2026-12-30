import { Head } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { StatusBadge, useStil } from '@eduksx/ui/experimental';
import { Activity, Plug } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import type { EscolaSetup, EscolaState } from '@/components/escola-login';
import {
    EscolaHero,
    EscolaNotices,
    EscolaSection,
    dateTime,
} from '@/components/escola-parts';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';

function Ready({ ready }: { ready: boolean }) {
    return ready ? (
        <StatusBadge status="done">Eingerichtet</StatusBadge>
    ) : (
        <StatusBadge status="overdue">Fehlt</StatusBadge>
    );
}

function Facts({ rows }: { rows: { label: string; value: ReactNode }[] }) {
    return (
        <dl className="flex flex-col divide-y divide-border">
            {rows.map((row) => (
                <div
                    key={row.label}
                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                >
                    <dt className="font-medium">{row.label}</dt>
                    <dd className="wrap-anywhere">{row.value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Escola › Schnittstellenstatus (#1002): Einrichtung und letzte Übertragungen, ohne Abfrage bei Escola und ohne Schlüssel. */
export default function EscolaStatus({
    setup,
    escola,
    connected,
    folders,
    last_success: lastSuccess,
    last_failure: lastFailure,
    recent,
}: {
    setup: EscolaSetup;
    escola: EscolaState;
    connected: boolean;
    folders: { label: string; ready: boolean }[];
    last_success: string | null;
    last_failure: { performed_at: string; error: string } | null;
    recent: { transferred: number; failed: number };
}) {
    const classic = useStil() === 'klassisch';
    const test = setup.driver === 'fake';

    return (
        <AdminLayout>
            <Head title="Schnittstellenstatus – Escola" />
            <EscolaHero eyebrow="Escola" title="Schnittstellenstatus" />
            <EscolaNotices setup={setup} />
            <div
                className={cn(
                    'grid gap-6',
                    !classic && 'items-start lg:grid-cols-2',
                )}
            >
                <EscolaSection icon={Plug} title="Einrichtung">
                    <Facts
                        rows={[
                            {
                                label: 'Betriebsart',
                                value: test ? (
                                    <StatusBadge status="planned">
                                        Testbetrieb
                                    </StatusBadge>
                                ) : (
                                    <StatusBadge status="active">
                                        Produktivbetrieb
                                    </StatusBadge>
                                ),
                            },
                            {
                                label: 'Verbindung',
                                value: test ? (
                                    'Im Testbetrieb nicht nötig'
                                ) : (
                                    <Ready ready={connected} />
                                ),
                            },
                            ...folders.map((folder) => ({
                                label: folder.label,
                                value: <Ready ready={folder.ready} />,
                            })),
                            {
                                label: 'Freigegebene Escola-IDs',
                                value:
                                    setup.allowlist === null
                                        ? 'Alle'
                                        : setup.allowlist.join(', ') || 'Keine',
                            },
                            {
                                label: 'Dauer der Anmeldung',
                                value: `Höchstens ${setup.session_minutes} Minuten`,
                            },
                            {
                                label: 'Ihre Anmeldung',
                                value: escola.authenticated
                                    ? 'Angemeldet'
                                    : 'Nicht angemeldet',
                            },
                        ]}
                    />
                </EscolaSection>
                <EscolaSection
                    icon={Activity}
                    tone="violet"
                    title="Letzte Übertragungen"
                    description="Ob Escola antwortet, zeigt sich erst bei der Anmeldung."
                >
                    <Facts
                        rows={[
                            {
                                label: 'Zuletzt übertragen',
                                value: lastSuccess
                                    ? dateTime(lastSuccess)
                                    : 'Noch nie',
                            },
                            {
                                label: 'Letzter Fehler',
                                value: lastFailure
                                    ? `${dateTime(lastFailure.performed_at)}: ${lastFailure.error}`
                                    : 'Keiner',
                            },
                            {
                                label: 'Dokumente in 30 Tagen',
                                value: (
                                    <span className="flex flex-wrap gap-2">
                                        <StatusBadge status="done">
                                            {`${recent.transferred} übertragen`}
                                        </StatusBadge>
                                        <StatusBadge
                                            status={
                                                recent.failed > 0
                                                    ? 'overdue'
                                                    : 'open'
                                            }
                                        >
                                            {`${recent.failed} fehlgeschlagen`}
                                        </StatusBadge>
                                    </span>
                                ),
                            },
                        ]}
                    />
                    <TextLink href="/verwaltung/escola/protokoll">
                        Übertragungsprotokoll öffnen
                    </TextLink>
                </EscolaSection>
            </div>
        </AdminLayout>
    );
}
