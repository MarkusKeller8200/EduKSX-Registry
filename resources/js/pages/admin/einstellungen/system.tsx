import { Deferred, Head, router } from '@inertiajs/react';
import {
    Alert,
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
import SettingsTabs from '@/components/settings-tabs';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

type Health = {
    status: string;
    version: string;
    checks: { name: string; status: string }[];
};

type Queue = {
    connection: string;
    pending: number | null;
    failed: number | null;
};

type Backups = {
    configured: boolean;
    readable: boolean;
    items: { date: string; size: number; status: string }[];
};

type StatusCheck = {
    name: string;
    status: 'ok' | 'warning' | 'error';
    text: string;
};

type RetentionRow = {
    round: string;
    category: string;
    label: string;
    active: boolean;
    due_now: number;
    due_soon: number;
    /** null ohne Leserecht für Rekurse (Auflage 921) */
    deferred_appeal: number | null;
    deferred_remote: number;
    deferred_archive: number;
    deferred_dependency: number;
};

type Retention = {
    days: number;
    failed: number;
    rows: RetentionRow[];
};

const CHECK_LABELS: Record<string, string> = {
    database: 'Datenbank',
    migrations: 'Datenbank-Struktur',
    queue: 'Warteschlange',
    storage: 'Speicher',
};

const STATUS_LABELS: Record<string, string> = {
    ok: 'in Ordnung',
    degraded: 'eingeschränkt',
    fail: 'gestört',
};

function formatSize(bytes: number): string {
    if (bytes >= 1024 * 1024 * 1024) {
        return `${(bytes / 1024 / 1024 / 1024).toFixed(1)} GB`;
    }
    if (bytes >= 1024 * 1024) {
        return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
    }
    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${bytes} B`;
}

function formatTime(value: string | null): string {
    if (!value) {
        return '–';
    }

    return new Date(value).toLocaleString('de-CH', {
        timeZone: 'Europe/Zurich',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** Zustände: was in Ordnung ist als Liste, alles andere als Hinweis. */
function CheckList({ checks }: { checks: StatusCheck[] }) {
    return (
        <>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                {checks
                    .filter((check) => check.status === 'ok')
                    .map((check) => (
                        <div key={check.text} className="contents">
                            <dt className="text-muted-foreground">
                                {check.name}
                            </dt>
                            <dd>{check.text}</dd>
                        </div>
                    ))}
            </dl>
            {checks
                .filter((check) => check.status !== 'ok')
                .map((check) => (
                    <Alert
                        key={check.text}
                        variant={
                            check.status === 'error' ? 'destructive' : 'warning'
                        }
                    >
                        <strong>{check.name}:</strong> {check.text}
                    </Alert>
                ))}
        </>
    );
}

/**
 * Administration › System (#63, KONZEPT-ADMIN AD11, AD13): Zustand, Warteschlange, Sicherungen nur als Liste (kein
 * Download, kein Wiederherstellen). Das Mail-Protokoll steht seit #315 unter Mail - Kommunikation.
 */
export default function SystemPage({
    health,
    queue,
    backups,
    ident,
    roleModel,
    retention,
    retentionVisible,
    canWrite,
}: {
    health: Health;
    queue: Queue;
    backups: Backups;
    /** Anbindung an EduKSX-Ident (#430): Zustand ohne Werte */
    ident: StatusCheck[];
    /** Rollenmodell aus dem Core (#322) */
    roleModel: StatusCheck[];
    /** erst nach dem Laden der Seite (Inertia::defer) */
    retention?: Retention;
    /** nur mit Fachrecht (#322): die Vorschau zählt Kinder */
    retentionVisible: boolean;
    canWrite: boolean;
}) {
    return (
        <AdministrationLayout>
            <Head title="Administration – System" />
            <PageBand
                title="System"
                badges={
                    <Badge variant="outline">
                        {STATUS_LABELS[health.status] ?? health.status}
                    </Badge>
                }
            />
            <SettingsTabs />

            <PageSection id="zustand" number={1} title="Zustand" columns={1}>
                <p>
                    Gesamt:{' '}
                    <strong>
                        {STATUS_LABELS[health.status] ?? health.status}
                    </strong>{' '}
                    – Version {health.version}
                </p>
                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                    {health.checks.map((check) => (
                        <div key={check.name} className="contents">
                            <dt className="text-muted-foreground">
                                {CHECK_LABELS[check.name] ?? check.name}
                            </dt>
                            <dd>
                                {STATUS_LABELS[check.status] ?? check.status}
                            </dd>
                        </div>
                    ))}
                </dl>
            </PageSection>

            <PageSection
                id="warteschlange"
                number={2}
                title="Warteschlange"
                columns={1}
            >
                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                    <dt className="text-muted-foreground">Verbindung</dt>
                    <dd>{queue.connection}</dd>
                    <dt className="text-muted-foreground">Wartende Aufträge</dt>
                    <dd>{queue.pending ?? '–'}</dd>
                    <dt className="text-muted-foreground">
                        Fehlgeschlagene Aufträge
                    </dt>
                    <dd>{queue.failed ?? '–'}</dd>
                </dl>
                {canWrite && (queue.failed ?? 0) > 0 ? (
                    <div>
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    '/admin/system/auftraege-wiederholen',
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Fehlgeschlagene Aufträge erneut versuchen
                        </Button>
                    </div>
                ) : null}
            </PageSection>

            <PageSection
                id="sicherungen"
                number={3}
                title="Sicherungen"
                description="Nur zur Kontrolle. Sicherungen lassen sich hier weder herunterladen noch wiederherstellen; das macht der Betrieb."
                panel={false}
            >
                {!backups.configured ? (
                    <Alert variant="info">
                        Keine Sicherungsablage eingerichtet
                        (EDUKSX_BACKUP_OPERATION_PATH).
                    </Alert>
                ) : !backups.readable ? (
                    <Alert variant="warning">
                        Die Sicherungsablage ist nicht lesbar.
                    </Alert>
                ) : (
                    <TablePanel>
                        <Table scrollLabel="Sicherungen">
                            <TableCaption>
                                Sicherungen, neueste zuerst
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Datum</TableHead>
                                    <TableHead numeric>Grösse</TableHead>
                                    <TableHead>Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {backups.items.length === 0 ? (
                                    <TableEmpty colSpan={3}>
                                        Keine Sicherungen gefunden.
                                    </TableEmpty>
                                ) : (
                                    backups.items.map((item, index) => (
                                        <TableRow key={`${item.date}-${index}`}>
                                            <TableCell>
                                                {formatTime(item.date)}
                                            </TableCell>
                                            <TableCell numeric>
                                                {formatSize(item.size)}
                                            </TableCell>
                                            <TableCell>{item.status}</TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </TablePanel>
                )}
            </PageSection>

            <PageSection
                id="ident"
                number={4}
                title="EduKSX-Ident"
                description="Anmeldung bestehender Konten und Meldungen zu gesperrten oder gelöschten Konten."
                columns={1}
            >
                <CheckList checks={ident} />
            </PageSection>

            <PageSection
                id="rollenmodell"
                number={5}
                title="Rollen und Rechte"
                description="Welches Rollenmodell gilt und was zum Umschalten fehlt."
                columns={1}
            >
                <CheckList checks={roleModel} />
            </PageSection>

            {retentionVisible ? (
                <PageSection
                    id="loeschfristen"
                    number={6}
                    title="Löschfristen – Vorschau"
                    description="Was der tägliche Lösch-Job jetzt bzw. in den nächsten Tagen löscht und was zurückgestellt bleibt. Nur Anzahlen, keine Namen; hier wird nichts gelöscht."
                    panel={false}
                >
                    <Deferred
                        data="retention"
                        fallback={
                            <p
                                className="text-sm text-muted-foreground"
                                role="status"
                            >
                                Vorschau wird berechnet …
                            </p>
                        }
                        rescue={
                            <Alert variant="warning">
                                Die Vorschau konnte nicht berechnet werden.
                            </Alert>
                        }
                    >
                        {retention ? (
                            <RetentionTable retention={retention} />
                        ) : null}
                    </Deferred>
                </PageSection>
            ) : null}
        </AdministrationLayout>
    );
}

/** Löschfristen – Vorschau (#258): je Einschulung und Kategorie nur Zahlen (Auflage 900). */
function RetentionTable({ retention }: { retention: Retention }) {
    return (
        <>
            {retention.failed > 0 ? (
                <Alert variant="warning">
                    Fehler beim Zählen: {retention.failed}. Die Zahlen sind
                    unvollständig.
                </Alert>
            ) : null}
            <TablePanel>
                <Table scrollLabel="Löschfristen – Vorschau">
                    <TableCaption>
                        Fällig jetzt und in den nächsten {retention.days} Tagen,
                        je Einschulung und Kategorie
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Einschulung</TableHead>
                            <TableHead>Kategorie</TableHead>
                            <TableHead numeric>Fällig jetzt</TableHead>
                            <TableHead numeric>
                                In {retention.days} Tagen
                            </TableHead>
                            <TableHead numeric>
                                Zurückgestellt: Rekurs
                            </TableHead>
                            <TableHead numeric>
                                Zurückgestellt: Signaturdienst
                            </TableHead>
                            <TableHead numeric>
                                Zurückgestellt: Archivpflicht
                            </TableHead>
                            <TableHead numeric>
                                Zurückgestellt: andere Frist
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {retention.rows.length === 0 ? (
                            <TableEmpty colSpan={8}>
                                Nichts fällig und nichts zurückgestellt.
                            </TableEmpty>
                        ) : (
                            retention.rows.map((row, index) => (
                                <TableRow key={`${index}-${row.category}`}>
                                    <TableCell>{row.round}</TableCell>
                                    <TableCell>
                                        {row.label}
                                        {row.active ? null : (
                                            <>
                                                {' '}
                                                <Badge variant="outline">
                                                    nur gezählt
                                                </Badge>
                                            </>
                                        )}
                                        {[
                                            'primary_lock',
                                            'staff_lock',
                                        ].includes(row.category) ? (
                                            <span className="block text-sm text-muted-foreground">
                                                «Fällig jetzt» heisst: wird
                                                gesperrt, nicht gelöscht.
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell numeric>{row.due_now}</TableCell>
                                    <TableCell numeric>
                                        {row.due_soon}
                                    </TableCell>
                                    <TableCell numeric>
                                        {row.deferred_appeal ?? '–'}
                                    </TableCell>
                                    <TableCell numeric>
                                        {row.deferred_remote}
                                    </TableCell>
                                    <TableCell numeric>
                                        {row.deferred_archive}
                                    </TableCell>
                                    <TableCell numeric>
                                        {row.deferred_dependency}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </TablePanel>
            <p className="mt-2 text-sm text-muted-foreground">
                «Zurückgestellt: andere Frist» heisst: Der Datensatz wird noch
                gebraucht, weil eine Kategorie mit längerer Frist auf ihn
                verweist, ein Zugang noch gültig ist oder ein Lieferauftrag
                offen ist. Er wird gelöscht, sobald diese Frist abgelaufen ist.
            </p>
        </>
    );
}
