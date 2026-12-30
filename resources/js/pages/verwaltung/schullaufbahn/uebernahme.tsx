import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow, CountProgress, useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    FileCheck,
    GraduationCap,
    Inbox,
    Scale,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import {
    CareerEmpty,
    CareerFigures,
    CareerPanel,
    CareerRules,
} from '@/components/career-parts';
import { ClassicActions } from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type RoundRow = {
    id: string;
    name: string;
    school_year: string;
    entry_on: string;
    transferred_at: string | null;
    deletion_proposed_on: string | null;
    deletion_due: boolean;
    students: number;
    transferred: number;
    open: number;
    without_division: number;
    /** «nicht eintretend» (#67), werden nicht übernommen */
    not_entering: number;
};

const previewUrl = (round: RoundRow) =>
    `/verwaltung/schullaufbahn/uebernahme/${round.id}/vorschau`;

const canDelete = (round: RoundRow) =>
    round.deletion_due && round.transferred > 0;

/** Alle Übertrittsdaten sind schon gelöscht: Dann sagen die Zahlen nichts mehr über die Übernahme. */
const emptied = (round: RoundRow) =>
    round.transferred_at !== null && round.students === 0;

const deletionText = (round: RoundRow) =>
    emptied(round)
        ? 'gelöscht'
        : round.deletion_proposed_on
          ? round.deletion_due
              ? 'zum Löschen vorgeschlagen'
              : `zum Löschen vorgeschlagen ab ${formatDate(round.deletion_proposed_on)}`
          : '–';

/** Abgerundet: 100 % heisst wirklich fertig */
const progressText = (round: RoundRow) => {
    const total = round.transferred + round.open;

    return total === 0
        ? '–'
        : `${Math.floor((round.transferred / total) * 100)} %`;
};

/** Reihenfolge der Entscheide; Bildschirmleser hören «sonst» statt der Pfeile */
function DecisionOrder() {
    return (
        <span className="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
            {['Rekursentscheid', 'Schulpflege', 'ZE2', 'ZE1'].map(
                (decision, index) => (
                    <span
                        key={decision}
                        className="inline-flex items-center gap-2"
                    >
                        {index > 0 ? (
                            <>
                                <ArrowRight className="size-4" aria-hidden />
                                <span className="sr-only">, sonst </span>
                            </>
                        ) : null}
                        {decision}
                    </span>
                ),
            )}
        </span>
    );
}

/** Eine Einschulung mit Zahlen, Fortschritt und nächstem Schritt */
function RoundOverview({
    round,
    onDelete,
}: {
    round: RoundRow;
    onDelete: () => void;
}) {
    const total = round.transferred + round.open;

    return (
        <article className="flex flex-col gap-4 px-4 py-5 sm:px-5">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                <div>
                    <h3 className="text-lg font-semibold wrap-anywhere">
                        {round.name}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        Eintritt am {formatDate(round.entry_on)}
                    </p>
                </div>
                <ButtonRow className="max-sm:w-full max-sm:flex-col sm:w-fit">
                    {canDelete(round) ? (
                        <Button variant="outline" onClick={onDelete}>
                            Übertrittsdaten löschen
                            <span className="sr-only">: {round.name}</span>
                        </Button>
                    ) : null}
                    {round.open > 0 ? (
                        <Link
                            href={previewUrl(round)}
                            className={buttonClasses()}
                        >
                            Vorschau öffnen
                            <span className="sr-only">: {round.name}</span>
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                    ) : null}
                </ButtonRow>
            </div>
            {emptied(round) ? (
                <p className="text-muted-foreground">
                    Übernommen am{' '}
                    {formatDate(round.transferred_at!.slice(0, 10))}. Die
                    Übertrittsdaten sind gelöscht.
                </p>
            ) : (
                <>
                    <CareerFigures
                        figures={[
                            {
                                label: 'Lernende insgesamt',
                                value: round.students,
                            },
                            {
                                label: 'Bereits übernommen',
                                value: round.transferred,
                                tone: 'emerald',
                            },
                            {
                                label: 'Noch offen',
                                value: round.open,
                                tone: round.open > 0 ? 'sky' : undefined,
                            },
                            {
                                label: 'Ohne Abteilungszuweisung',
                                value: round.without_division,
                                tone:
                                    round.without_division > 0
                                        ? 'amber'
                                        : undefined,
                            },
                        ]}
                    />
                    {total > 0 ? (
                        <CountProgress
                            label="Übernahmefortschritt"
                            value={round.transferred}
                            max={total}
                            unit="Lernende"
                            showPercent
                        />
                    ) : null}
                    {round.not_entering > 0 || round.deletion_proposed_on ? (
                        <p className="text-sm text-muted-foreground">
                            {[
                                round.not_entering > 0
                                    ? `${round.not_entering} nicht eintretend bzw. nicht einzuteilen, werden nicht übernommen.`
                                    : null,
                                round.deletion_proposed_on
                                    ? `Übertrittsdaten: ${deletionText(round)}.`
                                    : null,
                            ]
                                .filter(Boolean)
                                .join(' ')}
                        </p>
                    ) : null}
                </>
            )}
        </article>
    );
}

/**
 * Übernahme abgeschlossener Einschulungen in die Schullaufbahn (#81): je Kind Person und Eintritt in die Sek 1 mit
 * Abteilung aus dem massgebenden Entscheid. Übernommen wird aus der Vorschau (#1005). Danach Löschvorschlag der
 * Übertrittsdaten (R9).
 */
export default function CareerTakeover({ rounds }: { rounds: RoundRow[] }) {
    const errors = usePage<SharedProps & { errors: Record<string, string> }>()
        .props.errors;
    const classic = useStil() === 'klassisch';
    const [deleting, setDeleting] = useState<RoundRow | null>(null);

    return (
        <AdminLayout>
            <Head title="Aus Einschulung übernehmen" />
            <PictureHero
                title="Aus Einschulung übernehmen"
                page="career_takeover"
                back={{
                    href: '/verwaltung/schullaufbahn',
                    label: 'Zurück zur Schullaufbahn',
                }}
            />
            {errors?.round ? (
                <Alert variant="destructive" announce>
                    {errors.round}
                </Alert>
            ) : null}
            {classic ? (
                <PageSection
                    title="Abgeschlossene Einschulungen"
                    description={
                        <p>
                            Lernende einer abgeschlossenen Einschulung werden
                            mit Eintritt in die Sekundarstufe (Sek&nbsp;1)
                            übernommen, mit der Abteilung aus dem massgebenden
                            Entscheid (Rekursentscheid, sonst Schulpflege, sonst
                            ZE2, sonst ZE1). Lernende ohne Abteilung bleiben
                            aussen vor. Übernommen werden nur Name, Vorname,
                            Geburtsdatum, Abteilung und abgebende Schule.
                            Bestehende Personen werden verknüpft statt doppelt
                            erfasst. Vor der Übernahme zeigt die Vorschau, wer
                            betroffen ist.
                        </p>
                    }
                    panel={false}
                >
                    <ClassicTable
                        title="Einschulungen"
                        minWidth="min-w-[66rem]"
                        columns={[
                            { label: 'Einschulung', width: 'w-[11rem]' },
                            { label: 'Eintritt', width: 'w-[7rem]' },
                            { label: 'Lernende' },
                            { label: 'Übernommen', width: 'w-[7rem]' },
                            { label: 'Offen', width: 'w-[4rem]' },
                            { label: 'Ohne Abteilung', width: 'w-[6rem]' },
                            { label: 'Fortschritt', width: 'w-[6rem]' },
                            { label: 'Übertrittsdaten', width: 'w-[9rem]' },
                            { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                        ]}
                        empty={
                            <span className="flex flex-col items-center gap-3">
                                Keine abgeschlossene Einschulung.
                                <TextLink href="/verwaltung/einschulungen">
                                    Zur Einschulungsübersicht
                                </TextLink>
                            </span>
                        }
                    >
                        {rounds.map((round) => (
                            <TableRow key={round.id}>
                                <TableCell>{round.name}</TableCell>
                                <TableCell>
                                    {formatDate(round.entry_on)}
                                </TableCell>
                                <TableCell>
                                    {round.students}
                                    {round.not_entering > 0 ? (
                                        <span className="block text-xs text-muted-foreground">
                                            {round.not_entering} nicht
                                            eintretend bzw. nicht einzuteilen
                                        </span>
                                    ) : null}
                                </TableCell>
                                <TableCell>{round.transferred}</TableCell>
                                <TableCell>{round.open}</TableCell>
                                <TableCell>{round.without_division}</TableCell>
                                <TableCell>{progressText(round)}</TableCell>
                                <TableCell>{deletionText(round)}</TableCell>
                                <TableCell>
                                    <ClassicActions
                                        id={round.id}
                                        name={round.name}
                                        columns={1}
                                        items={[
                                            ...(round.open > 0
                                                ? [
                                                      {
                                                          label: 'Vorschau öffnen',
                                                          blocked: null,
                                                          primary: true,
                                                          run: () =>
                                                              router.visit(
                                                                  previewUrl(
                                                                      round,
                                                                  ),
                                                              ),
                                                      },
                                                  ]
                                                : []),
                                            ...(canDelete(round)
                                                ? [
                                                      {
                                                          label: 'Übertrittsdaten löschen',
                                                          blocked: null,
                                                          run: () =>
                                                              setDeleting(
                                                                  round,
                                                              ),
                                                      },
                                                  ]
                                                : []),
                                        ]}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </ClassicTable>
                </PageSection>
            ) : (
                <>
                    <CareerPanel
                        title="Abgeschlossene Einschulungen"
                        count={rounds.length}
                        countLabel="Einschulungen"
                    >
                        {rounds.length === 0 ? (
                            <CareerEmpty
                                icon={Inbox}
                                tone="sky"
                                title="Noch keine abgeschlossene Einschulung"
                                text="Sobald eine Einschulung abgeschlossen ist, erscheint sie hier."
                                action={
                                    <Link
                                        href="/verwaltung/einschulungen"
                                        className={buttonClasses({
                                            variant: 'outline',
                                        })}
                                    >
                                        Zur Einschulungsübersicht
                                        <ArrowRight
                                            className="size-4"
                                            aria-hidden
                                        />
                                    </Link>
                                }
                            />
                        ) : (
                            <ul className="divide-y divide-border">
                                {rounds.map((round) => (
                                    <li key={round.id}>
                                        <RoundOverview
                                            round={round}
                                            onDelete={() => setDeleting(round)}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CareerPanel>
                    <CareerPanel title="So funktioniert die Übernahme">
                        <CareerRules
                            rules={[
                                {
                                    icon: GraduationCap,
                                    tone: 'sky',
                                    title: 'Eintritt in die Sek 1',
                                    text: 'Nur Lernende mit zugeteilter Abteilung werden übernommen.',
                                },
                                {
                                    icon: Scale,
                                    tone: 'violet',
                                    title: 'Massgebender Entscheid',
                                    text: <DecisionOrder />,
                                },
                                {
                                    icon: FileCheck,
                                    tone: 'emerald',
                                    title: 'Übernommene Daten',
                                    text: 'Name, Vorname, Geburtsdatum, Abteilung und abgebende Schule.',
                                },
                            ]}
                        />
                        <div className="px-4 pb-4 sm:px-5">
                            <Alert variant="info">
                                Bestehende Personen werden verknüpft, um
                                doppelte Einträge zu vermeiden.
                            </Alert>
                        </div>
                    </CareerPanel>
                </>
            )}
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(value) => (value ? null : setDeleting(null))}
                title="Übertrittsdaten löschen?"
                description="Gelöscht werden alle Angaben des Übertritts der übernommenen Lernenden: Formular, Eltern, Beilage «Fördermassnahmen», Zuteilungsentscheide und Unterschriften. Die Schullaufbahn bleibt. Das lässt sich nicht rückgängig machen."
                confirmLabel="Endgültig löschen"
                tone="destructive"
                onConfirm={() => {
                    const round = deleting;
                    setDeleting(null);
                    if (round) {
                        router.delete(
                            `/verwaltung/schullaufbahn/uebernahme/${round.id}/uebertrittsdaten`,
                        );
                    }
                }}
            />
        </AdminLayout>
    );
}
