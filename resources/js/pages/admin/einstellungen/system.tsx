import { Head, router } from '@inertiajs/react';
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

type Mail = {
    recipient: string;
    at: string | null;
    type: string;
    status: string;
    mailer: string;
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

/**
 * Administration › System (#63, KONZEPT-ADMIN AD11, AD13): Zustand, Warteschlange, Sicherungen nur als Liste (kein
 * Download, kein Wiederherstellen) und Mail-Protokoll nur mit dienstlichem Empfänger, Zeit, Art und Status.
 */
export default function SystemPage({
    health,
    queue,
    backups,
    mails,
    canWrite,
}: {
    health: Health;
    queue: Queue;
    backups: Backups;
    mails: Mail[];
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
                        (REGISTRY_BACKUP_PATH).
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
                id="mailprotokoll"
                number={4}
                title="Mail-Protokoll"
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Mail-Protokoll">
                        <TableCaption>
                            Letzte 50 E-Mails der aktuellen Einschulung an
                            Klassenlehrpersonen (ohne Inhalt)
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Zeit</TableHead>
                                <TableHead>Empfänger</TableHead>
                                <TableHead>Art</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Versandweg</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {mails.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Noch keine E-Mails versandt.
                                </TableEmpty>
                            ) : (
                                mails.map((mail, index) => (
                                    <TableRow key={`${mail.at}-${index}`}>
                                        <TableCell>
                                            {formatTime(mail.at)}
                                        </TableCell>
                                        <TableCell>{mail.recipient}</TableCell>
                                        <TableCell>{mail.type}</TableCell>
                                        <TableCell>{mail.status}</TableCell>
                                        <TableCell>{mail.mailer}</TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </AdministrationLayout>
    );
}
