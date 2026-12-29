import { Head, usePage } from '@inertiajs/react';
import { Alert, Badge, formatDateTime } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { ArrowLeft, TableProperties } from '@eduksx/ui/lucide';
import { ClosingPanel } from '@/components/closing-panel';
import { FileCompare } from '@/components/file-compare';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { TextLink } from '@/components/text-link';
import { TransferFiles } from '@/components/transfer-files';
import AdminLayout from '@/layouts/admin-layout';
import type {
    ChecklistPoint,
    ClosingEffects,
    ClosingRound,
    ExportCounts,
    FileField,
    FileKind,
    Transfer,
} from '@/types/closing';
import type { SharedProps } from '@/types/shared';
import { formatDate } from '@/types/shared';

const TITLE = 'Abschluss und Datenübernahme';

/**
 * «Übertritt › Abschluss und Datenübernahme» (#572, #644, #645): Dateien für CMI und Escola (#116, #142), ihr Vergleich
 * (`?ansicht=vergleich`) und der Abschluss mit Kontrolle. Ohne «einschulung» in der Adresse die aktuelle Einschulung,
 * auch eine abgeschlossene.
 */
export default function Closing({
    rounds,
    round,
    export: counts,
    escola_file: importFiles,
    signed_decisions: signedDecisions,
    transfer,
    fields,
    checklist,
    closing,
    data_deleted: dataDeleted,
}: {
    rounds: { id: string; name: string; school_year: string }[];
    round: ClosingRound | null;
    export: ExportCounts | null;
    escola_file: { available: boolean } | null;
    /** unterschriebene Entscheide je Klasse (#732) */
    signed_decisions: boolean;
    transfer: Transfer | null;
    /** nur in der Ansicht «Dateien vergleichen» */
    fields: Record<FileKind, FileField[]> | null;
    checklist: ChecklistPoint[] | null;
    closing: ClosingEffects | null;
    /** Angaben der Kinder nach der Frist gelöscht, nur die Statistik bleibt */
    data_deleted: boolean;
}) {
    const { auth, features, errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    // Klasseneinteilung ruht in der Januar-Fassung (#344): Dateien ohne Schulhaus und Klasse
    const classAssignment = features?.class_assignment === true;
    const url = (id: string, compare = false) =>
        `/verwaltung/abschluss?einschulung=${id}${compare ? '&ansicht=vergleich' : ''}`;
    const classic = useStil() === 'klassisch';
    const error = errors.close ?? errors.transfer ?? errors.confirm;

    return (
        <AdminLayout>
            <Head title={TITLE} />
            <PictureHero
                eyebrow={round?.name ?? 'Übertritt'}
                title={TITLE}
                back={
                    classic && round !== null && fields !== null
                        ? { href: url(round.id), label: TITLE }
                        : undefined
                }
                picture="bridge"
                badges={
                    round !== null ? (
                        <Badge variant="outline">{round.status_label}</Badge>
                    ) : null
                }
                tools={
                    round !== null ? (
                        <RoundPicker
                            rounds={rounds}
                            current={round.id}
                            href={(id) => url(id, fields !== null)}
                        />
                    ) : null
                }
            />
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            {round === null ? (
                <Alert variant="info">
                    Noch keine Einschulung.{' '}
                    <TextLink href="/verwaltung/einschulungen">
                        Zu Vorbereitung und Planung
                    </TextLink>
                </Alert>
            ) : dataDeleted ? (
                <Alert variant="info" title="Daten der Kinder gelöscht">
                    <p>
                        {round.closed_at
                            ? `Die Einschulung ist seit dem ${formatDate(round.closed_at)} abgeschlossen. `
                            : null}
                        Die Angaben der Kinder sind nach Ablauf der Frist
                        gelöscht, darum gibt es keine Dateien mehr.
                        {transfer?.confirmed_at
                            ? ` Die Datenübernahme wurde am ${formatDateTime(transfer.confirmed_at)} bestätigt.`
                            : null}
                    </p>
                    <p>
                        <TextLink
                            href={`/verwaltung/statistik?einschulung=${round.id}`}
                        >
                            Statistik ansehen
                        </TextLink>
                    </p>
                </Alert>
            ) : counts === null || transfer === null ? null : fields !==
              null ? (
                <>
                    {classic ? null : (
                        <TextLink href={url(round.id)} className="gap-1.5">
                            <ArrowLeft className="size-4" aria-hidden />
                            Zur Übersicht
                        </TextLink>
                    )}
                    <FileCompare
                        fields={fields}
                        counts={counts}
                        transfer={transfer}
                        importFiles={importFiles}
                        classAssignment={classAssignment}
                    />
                </>
            ) : (
                <>
                    {classic ? null : (
                        <TextLink
                            href={url(round.id, true)}
                            className="gap-1.5 self-end"
                        >
                            <TableProperties className="size-4" aria-hidden />
                            Dateien vergleichen
                        </TextLink>
                    )}
                    <TransferFiles
                        round={round}
                        counts={counts}
                        importFiles={importFiles}
                        transfer={transfer}
                        classAssignment={classAssignment}
                        effects={closing}
                        compareUrl={url(round.id, true)}
                        signedDecisions={signedDecisions}
                    />
                    {checklist !== null && closing !== null ? (
                        <ClosingPanel
                            key={round.id}
                            round={round}
                            checklist={checklist}
                            counts={counts}
                            transfer={transfer}
                            effects={closing}
                            canClose={
                                auth?.can['transition_rounds.open_close'] ===
                                true
                            }
                        />
                    ) : null}
                </>
            )}
        </AdminLayout>
    );
}
