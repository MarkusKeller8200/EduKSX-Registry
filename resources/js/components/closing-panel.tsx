import { Link, router } from '@inertiajs/react';
import {
    Alert,
    Button,
    TableCell,
    TableRow,
    buttonClasses,
    cn,
    formatDateTime,
} from '@eduksx/ui';
import { TextButton, useStil } from '@eduksx/ui/experimental';
import {
    ChevronDown,
    CircleAlert,
    CircleCheck,
    EyeOff,
    Flag,
    Minus,
} from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { ClosingDialog } from '@/components/closing-dialog';
import { ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { StateBadge } from '@/components/state-badge';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import { kinder } from '@/lib/kinder';
import type {
    ChecklistPoint,
    ClosingEffects,
    ClosingRound,
    ExportCounts,
    Transfer,
} from '@/types/closing';
import { formatDate } from '@/types/shared';

const LABELS: Record<ChecklistPoint['key'], string> = {
    placement: 'Abteilungszuteilungen abgeschlossen',
    house: 'Schulhauszuteilungen abgeschlossen',
    class: 'Klasseneinteilungen abgeschlossen',
    signatures: 'Unterschriften der Eltern vorhanden',
    proceedings: 'Verfahren der Schulpflege und Rekurse beendet',
    parent_reports: 'Elternrückmeldungen bearbeitet',
    transfer: 'Datenübernahme bestätigt',
};

/** offene Punkte in der Rückfrage: als Aufzählung unter «Noch offen» */
const OPEN_LABELS: Record<ChecklistPoint['key'], string> = {
    placement: 'Abteilungszuteilungen',
    house: 'Schulhauszuteilungen',
    class: 'Klasseneinteilungen',
    signatures: 'Unterschriften der Eltern',
    proceedings: 'Verfahren der Schulpflege und Rekurse',
    parent_reports: 'Rückmeldungen der Eltern',
    transfer: 'Bestätigung der Datenübernahme',
};

const TRANSFER_TEXT: Record<Transfer['state'], string> = {
    no_download:
        'Noch keine Datei heruntergeladen. Bestätigen lässt sich die Übernahme erst danach.',
    open: 'Sind die Daten in der Schulverwaltung (CMI, Escola) eingelesen und geprüft? Die Registry kann das nicht selbst feststellen.',
    outdated:
        'Nach der Bestätigung wurde wieder eine Importdatei heruntergeladen. Bitte erneut bestätigen, sobald sie eingelesen ist.',
    confirmed: '',
};

function StateMark({ state }: { state: ChecklistPoint['state'] }) {
    switch (state) {
        case 'done':
            return (
                <StateBadge tone="green" icon={<CircleCheck />}>
                    Erledigt
                </StateBadge>
            );
        case 'open':
            return (
                <StateBadge tone="orange" icon={<CircleAlert />}>
                    Offen
                </StateBadge>
            );
        case 'none':
            return (
                <StateBadge tone="gray" icon={<Minus />}>
                    Entfällt
                </StateBadge>
            );
        case 'hidden':
            return (
                <StateBadge tone="gray" icon={<EyeOff />}>
                    Kein Einblick
                </StateBadge>
            );
    }
}

function detail(
    point: ChecklistPoint,
    counts: ExportCounts,
    transfer: Transfer,
): string {
    const none = counts.exportable === 0;
    if (point.state === 'none') {
        return point.key === 'parent_reports'
            ? 'Der Elternzugang ist ausgeschaltet.'
            : 'Die Klasseneinteilung läuft nicht über die Registry.';
    }
    if (point.state === 'hidden') {
        return point.key === 'proceedings'
            ? 'Den Stand sieht, wer Zuteilungsentscheide lesen darf.'
            : 'Den Stand sieht, wer Rückmeldungen der Eltern bearbeiten darf.';
    }
    switch (point.key) {
        case 'placement':
            return point.open > 0
                ? `${kinder(point.open)} ohne massgebende Abteilung.`
                : none
                  ? 'Noch keinem Kind ist eine Abteilung zugeteilt.'
                  : 'Alle eintretenden Kinder haben eine Abteilung.';
        case 'house':
            return point.open > 0
                ? `${kinder(point.open)} mit Abteilung, aber ohne Schulhaus.`
                : none
                  ? 'Zuerst Abteilungen zuteilen.'
                  : 'Alle Kinder mit Abteilung haben ein Schulhaus.';
        case 'class':
            return point.open > 0
                ? `${kinder(point.open)} mit Abteilung, aber ohne Klasse.`
                : none
                  ? 'Zuerst Abteilungen zuteilen.'
                  : point.state === 'open'
                    ? 'Alle Kinder haben eine Klasse. Die Einteilung ist noch nicht abgeschlossen.'
                    : 'Die Klasseneinteilung ist abgeschlossen. Briefe an die Eltern zur Klassenzuteilung vor dem Abschluss der Einschulung drucken, danach gibt es sie nicht mehr.';
        case 'signatures':
            return point.open > 0
                ? `Bei ${point.open === 1 ? '1 Kind' : `${point.open} Kindern`} fehlt eine Unterschrift auf dem Formular (digital, vor Ort oder auf Papier).`
                : point.state === 'open'
                  ? 'Es gibt noch keine Kinder, die eingeteilt werden.'
                  : 'Auf allen Formularen liegen die Unterschriften vor (ohne Beilage «Fördermassnahmen»).';
        case 'proceedings':
            return point.open === 0
                ? 'Kein Verfahren hängig, keine Rekursfrist läuft.'
                : `${kinder(point.open)} mit hängigem Verfahren oder laufender Rekursfrist. Entscheide lassen sich auch nach dem Abschluss erfassen.`;
        case 'parent_reports':
            return point.open === 0
                ? 'Keine offenen Rückmeldungen der Eltern.'
                : `${point.open === 1 ? '1 Rückmeldung' : `${point.open} Rückmeldungen`} der Eltern noch nicht übernommen oder abgelehnt.`;
        case 'transfer':
            return transfer.state === 'confirmed'
                ? `Bestätigt am ${formatDateTime(transfer.confirmed_at ?? '')}.`
                : TRANSFER_TEXT[transfer.state];
    }
}

/** Weg zum Bereich eines offenen Punktes; die Bestätigung der Übernahme steht direkt beim Punkt. */
function target(
    point: ChecklistPoint,
    roundId: string,
): { href: string; label: string } | null {
    const base = `/verwaltung/einschulungen/${roundId}`;
    if (point.state !== 'open') {
        return null;
    }
    switch (point.key) {
        case 'placement':
            return {
                href: `/verwaltung/zuteilung?einschulung=${roundId}`,
                label: 'Zur Zuteilung',
            };
        case 'house':
        case 'class':
            return {
                href: `${base}/klasseneinteilung`,
                label: 'Zur Klasseneinteilung',
            };
        case 'signatures':
            return {
                href: `/verwaltung/zuteilung?einschulung=${roundId}`,
                label: 'Zur Übersicht der Unterschriften',
            };
        case 'proceedings':
            return {
                href: `${base}/schulpflege`,
                label: 'Zu Schulpflege und Rekursen',
            };
        case 'parent_reports':
            return {
                href: `${base}/elternmeldungen`,
                label: 'Zu den Rückmeldungen der Eltern',
            };
        case 'transfer':
            return null;
    }
}

function Effect({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-1">
            <h4 className="font-semibold">{title}</h4>
            <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
                {children}
            </ul>
        </div>
    );
}

/**
 * «Einschulung abschliessen» (#645), aufklappbar: Abschlusskontrolle, Auswirkungen auf Zugänge und Löschungen, dann der
 * Abschluss mit Rückfrage. Offene Punkte warnen, sperren aber nicht.
 */
export function ClosingPanel({
    round,
    checklist,
    counts,
    transfer,
    effects,
    canClose,
}: {
    round: ClosingRound;
    checklist: ChecklistPoint[];
    counts: ExportCounts;
    transfer: Transfer;
    effects: ClosingEffects;
    /** Recht «Übertritt eröffnen, abschliessen und wieder öffnen» */
    canClose: boolean;
}) {
    const id = useId();
    const closed = round.status === 'closed';
    const draft = round.status === 'draft';
    const [open, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const openPoints = checklist.filter((p) => p.state === 'open');
    const transferUrl = `/verwaltung/einschulungen/${round.id}/datenuebernahme`;
    const visit = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    const confirmTransfer = () => router.post(transferUrl, {}, visit);
    const withdrawTransfer = () => router.delete(transferUrl, visit);
    const state = closed
        ? formatDate(round.closed_at)
        : openPoints.length === 0
          ? checklist.some((p) => p.state === 'hidden')
              ? 'Keine offenen Punkte sichtbar'
              : 'Alles erledigt'
          : openPoints.length === 1
            ? '1 Punkt offen'
            : `${openPoints.length} Punkte offen`;
    const consequences = (
        <>
            <div className="grid gap-6 lg:grid-cols-3">
                <Effect title="Zugänge enden sofort">
                    <li>
                        Links und Codes der Klassenlehrpersonen, auch ihre
                        Kalender-Abos
                    </li>
                    <li>
                        Freigaben der Schulgemeinden für diese Einschulung; ihre
                        Konten enden erst ab{' '}
                        {formatDate(effects.primary_access_ends_on)}, nach
                        Ankündigung
                    </li>
                    <li>
                        Zugänge der Eltern
                        {effects.class_announcement_until !== null
                            ? `, auch die Klassenzuteilung, die sie dort bis ${formatDate(effects.class_announcement_until)} sehen`
                            : ''}
                    </li>
                    <li>
                        Laufende digitale Unterschriften werden zurückgezogen,
                        fertig unterschriebene Dokumente bleiben
                    </li>
                </Effect>
                <Effect title="Sofort und endgültig gelöscht">
                    <li>
                        Rückmeldungen der Eltern und ihre Antworten zur
                        Vorinformation
                    </li>
                    <li>
                        Gesprächstermine zur Wahl mit Buchungen und Verzichte
                        auf ein Gespräch
                    </li>
                    <li>Elterninformationen der Klassen</li>
                    <li>Provisorische Zuteilungen</li>
                </Effect>
                <Effect title="Später automatisch gelöscht">
                    <li>
                        ab {formatDate(effects.work_deleted_on)}: Planung,
                        vereinbarte Gesprächstermine, Zuteilungswünsche,
                        Klassenlehrpersonen der Sek und Versandprotokolle
                    </li>
                    <li>
                        ab {formatDate(effects.special_needs_deleted_on)}:
                        Beilage «Fördermassnahmen»
                    </li>
                    <li>
                        ab {formatDate(effects.personal_deleted_on)}: alle
                        Angaben der Kinder mit Zuteilungsentscheiden,
                        Unterschriften und Scans. Unterschriebene Dokumente
                        vorher herunterladen und im Schülerdossier ablegen: Die
                        Dateien (CSV) enthalten sie nicht
                    </li>
                </Effect>
            </div>
            <p className="text-sm text-muted-foreground">
                Diese Fristen zählen ab Beginn des Sek-Schuljahrs und gelten
                auch ohne Abschluss. Ein erfasster Rekurs oder eine laufende
                Rekursfrist hält die Löschung der Angaben dieses Kindes zurück,
                ausser bei der Beilage «Fördermassnahmen» und den
                Versandprotokollen. Bis dahin sind alle übrigen Angaben nur noch
                lesbar, und die Dateien oben lassen sich weiter herunterladen.
                Die Zahlen der Statistik bleiben.
            </p>
        </>
    );
    const finish = closed ? (
        <p className="text-sm">
            Für Korrekturen lässt sich die Einschulung wieder öffnen; nach 30
            Tagen schliesst sie von selbst. Frühere Zugänge bleiben beendet.{' '}
            <TextLink href={`/verwaltung/einschulungen/${round.id}`}>
                Zu Vorbereitung und Planung
            </TextLink>
        </p>
    ) : (
        <div className="flex flex-col gap-4">
            {openPoints.length > 0 && !draft ? (
                <Alert
                    variant="warning"
                    title={
                        openPoints.length === 1
                            ? 'Ein Punkt ist noch offen'
                            : `${openPoints.length} Punkte sind noch offen`
                    }
                >
                    Der Abschluss ist trotzdem möglich. Danach sind die Angaben
                    nur noch lesbar, ausser die Einschulung wird für Korrekturen
                    wieder geöffnet.
                </Alert>
            ) : null}
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    variant="destructive"
                    disabled={!canClose || draft || busy}
                    aria-describedby={
                        !canClose || draft ? `${id}-grund` : undefined
                    }
                    onClick={() => setAsking(true)}
                >
                    Einschulung abschliessen …
                </Button>
                {!canClose || draft ? (
                    <p
                        id={`${id}-grund`}
                        className="text-sm text-muted-foreground"
                    >
                        {draft
                            ? 'Die Einschulung ist erst vorbereitet und noch nicht eröffnet.'
                            : 'Das kann eine Person mit dem Recht «Übertritt eröffnen, abschliessen und wieder öffnen».'}
                    </p>
                ) : null}
            </div>
        </div>
    );
    const dialog = (
        <ClosingDialog
            open={asking}
            onOpenChange={setAsking}
            effects={effects}
            openPoints={openPoints.map((p) => OPEN_LABELS[p.key])}
            onConfirm={() => {
                router.post(
                    `/verwaltung/einschulungen/${round.id}/abschliessen`,
                    {
                        confirm: true,
                        lock_version: round.lock_version,
                        from_transfer: true,
                    },
                    visit,
                );
                setAsking(false);
            }}
        />
    );

    if (useStil() === 'klassisch') {
        return (
            <>
                <PageSection
                    number={2}
                    title="Abschlusskontrolle"
                    panel={false}
                >
                    <ClassicTable
                        title="Vor dem Abschluss"
                        note={state}
                        empty=""
                        columns={[
                            { label: 'Punkt', width: 'w-80' },
                            { label: 'Stand', width: 'w-40' },
                            { label: 'Hinweis' },
                            { label: 'Aktion', width: 'w-[16rem]' },
                        ]}
                    >
                        {checklist.map((point) => (
                            <TableRow key={point.key}>
                                <TableCell className="font-medium">
                                    {LABELS[point.key]}
                                </TableCell>
                                <TableCell>
                                    <StateMark state={point.state} />
                                </TableCell>
                                <TableCell>
                                    {detail(point, counts, transfer)}
                                </TableCell>
                                <TableCell>
                                    <ClassicPointAction
                                        point={point}
                                        roundId={round.id}
                                        transfer={transfer}
                                        disabled={busy || round.held}
                                        onConfirm={confirmTransfer}
                                        onWithdraw={withdrawTransfer}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </ClassicTable>
                </PageSection>
                <PageSection
                    number={3}
                    title={
                        closed
                            ? 'Auswirkungen des Abschlusses'
                            : 'Was der Abschluss auslöst'
                    }
                    columns={1}
                >
                    {consequences}
                </PageSection>
                <PageSection
                    number={4}
                    title={
                        closed
                            ? 'Einschulung abgeschlossen'
                            : 'Einschulung abschliessen'
                    }
                    columns={1}
                >
                    {finish}
                </PageSection>
                {dialog}
            </>
        );
    }

    return (
        <section
            aria-labelledby={`${id}-titel`}
            className="rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <h2 id={`${id}-titel`}>
                <button
                    type="button"
                    aria-expanded={open}
                    aria-controls={`${id}-inhalt`}
                    onClick={() => setOpen(!open)}
                    className={cn(
                        'flex w-full cursor-pointer items-center gap-4 rounded-xl p-4 text-left sm:px-6 sm:py-5',
                        FOCUS_RING,
                    )}
                >
                    <Flag
                        className="size-7 shrink-0 text-primary-mark"
                        strokeWidth={1.5}
                        aria-hidden
                    />
                    <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1">
                        <span className="font-title text-xl font-bold sm:text-2xl">
                            {closed
                                ? 'Einschulung abgeschlossen'
                                : 'Einschulung abschliessen'}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {state}
                        </span>
                    </span>
                    <ChevronDown
                        className={cn(
                            'size-6 shrink-0 transition-transform motion-reduce:transition-none',
                            open && 'rotate-180',
                        )}
                        aria-hidden
                    />
                </button>
            </h2>
            <div
                id={`${id}-inhalt`}
                hidden={!open}
                className="border-t border-border p-4 sm:p-6"
            >
                <div className="flex flex-col gap-6">
                    <div className="flex flex-col gap-3">
                        <h3 className="font-title text-lg font-bold">
                            Abschlusskontrolle
                        </h3>
                        <ul className="divide-y divide-border rounded-lg border border-border">
                            {checklist.map((point) => {
                                const link = target(point, round.id);

                                return (
                                    <li
                                        key={point.key}
                                        className="flex flex-col gap-x-4 gap-y-2 p-4 sm:flex-row sm:items-center"
                                    >
                                        <div className="shrink-0 sm:w-36">
                                            <StateMark state={point.state} />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold">
                                                {LABELS[point.key]}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {detail(
                                                    point,
                                                    counts,
                                                    transfer,
                                                )}
                                            </p>
                                        </div>
                                        {link !== null ? (
                                            <TextLink href={link.href}>
                                                {link.label}
                                            </TextLink>
                                        ) : null}
                                        {point.key === 'transfer' &&
                                        (transfer.state === 'open' ||
                                            transfer.state === 'outdated') ? (
                                            <Button
                                                variant="outline"
                                                disabled={busy || round.held}
                                                onClick={() =>
                                                    confirmTransfer()
                                                }
                                            >
                                                Datenübernahme bestätigen
                                            </Button>
                                        ) : null}
                                        {point.key === 'transfer' &&
                                        transfer.state === 'confirmed' ? (
                                            <TextButton
                                                className="w-fit"
                                                disabled={busy || round.held}
                                                onClick={() =>
                                                    withdrawTransfer()
                                                }
                                            >
                                                Bestätigung zurücknehmen
                                            </TextButton>
                                        ) : null}
                                    </li>
                                );
                            })}
                        </ul>
                    </div>

                    <div className="flex flex-col gap-4">
                        <h3 className="font-title text-lg font-bold">
                            {closed
                                ? 'Auswirkungen des Abschlusses'
                                : 'Was der Abschluss auslöst'}
                        </h3>
                        {consequences}
                    </div>

                    {finish}
                </div>
            </div>
            {dialog}
        </section>
    );
}

/** Aktion eines Punktes im Stil «Klassisch»: immer ein Knopf in voller Spaltenbreite */
function ClassicPointAction({
    point,
    roundId,
    transfer,
    disabled,
    onConfirm,
    onWithdraw,
}: {
    point: ChecklistPoint;
    roundId: string;
    transfer: Transfer;
    disabled: boolean;
    onConfirm: () => void;
    onWithdraw: () => void;
}) {
    const link = target(point, roundId);
    if (link !== null) {
        return (
            <Link
                href={link.href}
                className={buttonClasses({
                    variant: 'outline',
                    className: 'w-full',
                })}
            >
                {link.label}
            </Link>
        );
    }
    if (point.key !== 'transfer' || transfer.state === 'no_download') {
        return '–';
    }
    const confirmed = transfer.state === 'confirmed';

    return (
        <Button
            variant="outline"
            className="w-full"
            disabled={disabled}
            onClick={confirmed ? onWithdraw : onConfirm}
        >
            {confirmed ? 'Bestätigung zurücknehmen' : 'Übernahme bestätigen'}
        </Button>
    );
}
