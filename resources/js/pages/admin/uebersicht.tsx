import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    StatCount,
    StatCountLegend,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import type { StatValue } from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { formatDate } from '@/types/shared';

type Round = {
    name: string;
    school_year: string;
    /** Langform nach Guideline §6.1, z. B. «Schuljahr 2027/28» (Fliesstext) */
    school_year_long: string;
    status: string;
    status_label: string;
    deadlines: { label: string; date: string | null }[];
};

/** Kinderzahlen nach der Kleinzahlregel (#55): unterdrückt wird im Backend, hier nur angezeigt. */
type Municipality = {
    name: string;
    classes_count: number;
    students_count: StatValue;
};

type Totals = {
    classes: number;
    students: StatValue;
};

type Counts = {
    open_imports: number;
    locked_access_links: number;
    failed_mails: number;
};

type System = {
    status: string;
    version: string;
    checks: { name: string; status: string }[];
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

/**
 * Übersicht der Administration (#39, Story A2): nur Zahlen, keine Namen von Kindern, keine Angaben K2–K4 (Auflage 89,
 * U15). Kinderzahlen mit Kleinzahlregel (#55): Werte und Total kommen fertig unterdrückt vom Server. Nur lesend. Zählungen beziehen sich auf die aktuelle Einschulung; Systemzustand nur mit Recht `system.read`.
 */
export default function AdminOverview({
    rounds_visible: roundsVisible,
    round,
    municipalities,
    totals,
    counts,
    standard_news: standardNews,
    form_news: formNews,
    legal_news: legalNews,
    system,
}: {
    /** Fachrecht vorhanden: ohne keine Zahlen zu Klassen und Kindern (#322) */
    rounds_visible: boolean;
    round: Round | null;
    municipalities: Municipality[];
    totals: Totals | null;
    counts: Counts | null;
    /** angepasste Werte mit neuem Standard; 0 ohne Recht auf Einstellungen */
    standard_news: number;
    /** Übertrittsformulare mit neuer Ausgabe des Standards */
    form_news: number;
    legal_news: boolean;
    system: System | null;
}) {
    return (
        <AdministrationLayout>
            <Head title="Administration – Übersicht" />
            <PageBand
                title="Übersicht"
                badges={
                    round !== null ? (
                        <>
                            <Badge variant="outline">{round.name}</Badge>
                            <Badge variant="secondary">
                                {round.status_label}
                            </Badge>
                        </>
                    ) : undefined
                }
            />

            {standardNews > 0 ? (
                <Alert
                    variant="info"
                    title={
                        standardNews === 1
                            ? 'Neuer Standard zu 1 Wert'
                            : `Neuer Standard zu ${standardNews} Werten`
                    }
                    action={
                        <Link
                            href="/admin/standardwerte"
                            className={buttonClasses({
                                variant: 'outline',
                                size: 'sm',
                            })}
                        >
                            Vergleichen
                        </Link>
                    }
                >
                    EduKSX hat Vorlagen oder Vorgaben geändert, zu denen Ihre
                    Schule eine eigene Fassung hat. Ihre Fassung gilt weiter.
                </Alert>
            ) : null}

            {formNews > 0 ? (
                <Alert
                    variant="info"
                    title={
                        formNews === 1
                            ? 'Neues Standardformular'
                            : `${formNews} neue Standardformulare`
                    }
                    action={
                        <Link
                            href="/verwaltung/formulare"
                            className={buttonClasses({
                                variant: 'outline',
                                size: 'sm',
                            })}
                        >
                            Übertrittsformulare öffnen
                        </Link>
                    }
                >
                    Die bisherigen Übertrittsformulare gelten weiter, bis Ihre
                    Schule die neuen freigibt.
                </Alert>
            ) : null}

            {legalNews ? (
                <Alert
                    variant="info"
                    title="Neue Rechtsgrundlagen"
                    action={
                        <Link
                            href="/verwaltung/rechtsgrundlagen"
                            className={buttonClasses({
                                variant: 'outline',
                                size: 'sm',
                            })}
                        >
                            Rechtsgrundlagen öffnen
                        </Link>
                    }
                >
                    Die Zuteilungsentscheide der Einschulung zeigen weiter den
                    bisherigen Stand, bis Ihre Schule den neuen freigibt.
                </Alert>
            ) : null}

            <PageSection number={1} title="Aktuelle Einschulung" columns={1}>
                {!roundsVisible ? (
                    <Alert variant="info">
                        Angaben zur Einschulung sehen Personen mit einer
                        Funktion der Schulverwaltung oder Schulleitung.
                    </Alert>
                ) : round === null ? (
                    <Alert variant="info">
                        Es gibt noch keine Einschulung.{' '}
                        <Link
                            href="/verwaltung/einschulungen"
                            className="underline underline-offset-4"
                        >
                            Zu Vorbereitung und Planung
                        </Link>
                    </Alert>
                ) : (
                    <>
                        <p>
                            {round.name} ({round.school_year_long}) – Status:{' '}
                            <strong>{round.status_label}</strong>
                        </p>
                        <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                            {round.deadlines.map((deadline) => (
                                <div key={deadline.label} className="contents">
                                    <dt className="text-muted-foreground">
                                        {deadline.label}
                                    </dt>
                                    <dd>{formatDate(deadline.date)}</dd>
                                </div>
                            ))}
                        </dl>
                    </>
                )}
            </PageSection>

            {round !== null ? (
                <PageSection
                    number={2}
                    title="Klassen und Kinder"
                    panel={false}
                >
                    <TablePanel>
                        <Table scrollLabel="Klassen und Kinder je Schulgemeinde">
                            <TableCaption>
                                Klassen und Kinder je Schulgemeinde (Anzahl)
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Schulgemeinde</TableHead>
                                    <TableHead numeric>Klassen</TableHead>
                                    <TableHead numeric>Kinder</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {municipalities.length === 0 ? (
                                    <TableEmpty colSpan={3}>
                                        Noch keine Schulgemeinde erfasst.
                                    </TableEmpty>
                                ) : (
                                    municipalities.map((m) => (
                                        <TableRow key={m.name}>
                                            <TableHead scope="row">
                                                {m.name}
                                            </TableHead>
                                            <TableCell numeric>
                                                {m.classes_count}
                                            </TableCell>
                                            <TableCell numeric>
                                                <StatCount
                                                    value={m.students_count}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                            {totals !== null ? (
                                <TableFooter>
                                    <TableRow>
                                        <TableHead scope="row">Total</TableHead>
                                        <TableCell numeric>
                                            {totals.classes}
                                        </TableCell>
                                        <TableCell numeric>
                                            <StatCount
                                                value={totals.students}
                                            />
                                        </TableCell>
                                    </TableRow>
                                </TableFooter>
                            ) : null}
                        </Table>
                    </TablePanel>
                    <StatCountLegend />
                </PageSection>
            ) : null}

            {counts !== null ? (
                <PageSection
                    number={3}
                    title="Zu beachten in dieser Einschulung"
                    columns={1}
                >
                    <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                        <dt className="text-muted-foreground">
                            Offene Importe
                        </dt>
                        <dd>{counts.open_imports}</dd>
                        <dt className="text-muted-foreground">
                            Gesperrte Zugänge
                        </dt>
                        <dd>{counts.locked_access_links}</dd>
                        <dt className="text-muted-foreground">
                            Fehlgeschlagene E-Mails
                        </dt>
                        <dd>{counts.failed_mails}</dd>
                    </dl>
                </PageSection>
            ) : null}

            {system !== null ? (
                <PageSection
                    number={roundsVisible ? 4 : 2}
                    title="Systemzustand"
                    columns={1}
                >
                    {system.status !== 'ok' ? (
                        <Alert variant="warning">
                            Der Systemzustand ist{' '}
                            {STATUS_LABELS[system.status] ?? system.status}.
                        </Alert>
                    ) : null}
                    <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                        <dt className="text-muted-foreground">Version</dt>
                        <dd>{system.version}</dd>
                        {system.checks.map((check) => (
                            <div key={check.name} className="contents">
                                <dt className="text-muted-foreground">
                                    {CHECK_LABELS[check.name] ?? check.name}
                                </dt>
                                <dd>
                                    {STATUS_LABELS[check.status] ??
                                        check.status}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </PageSection>
            ) : null}
        </AdministrationLayout>
    );
}
