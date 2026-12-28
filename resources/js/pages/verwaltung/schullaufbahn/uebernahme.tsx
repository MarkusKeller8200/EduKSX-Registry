import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
import { useState } from 'react';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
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

/**
 * Übernahme abgeschlossener Einschulungen in die Schullaufbahn (#81): je Kind Person und Eintritt in die Sek 1 mit
 * Abteilung aus dem massgebenden Entscheid. Danach Löschvorschlag der Übertrittsdaten (R9).
 */
export default function CareerTakeover({ rounds }: { rounds: RoundRow[] }) {
    const errors = usePage<SharedProps & { errors: Record<string, string> }>()
        .props.errors;
    const [taking, setTaking] = useState<RoundRow | null>(null);
    const [deleting, setDeleting] = useState<RoundRow | null>(null);
    const [busy, setBusy] = useState(false);

    return (
        <AdminLayout>
            <Head title="Aus Einschulung übernehmen" />
            <PageBand
                title="Aus Einschulung übernehmen"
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
            <PageSection
                title="Abgeschlossene Einschulungen"
                description={
                    <p>
                        Kinder einer abgeschlossenen Einschulung werden als
                        Lernende mit Eintritt in die Sekundarstufe (Sek&nbsp;1)
                        übernommen, mit der Abteilung aus dem massgebenden
                        Entscheid (Rekursentscheid, sonst Schulpflege, sonst
                        ZE2, sonst ZE1). Kinder ohne Abteilung bleiben aussen
                        vor. Übernommen werden nur Name, Vorname, Geburtsdatum,
                        Abteilung und abgebende Schule. Bestehende Personen
                        werden verknüpft statt doppelt erfasst.
                    </p>
                }
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Abgeschlossene Einschulungen">
                        <TableCaption>
                            Abgeschlossene Einschulungen
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Einschulung</TableHead>
                                <TableHead>Eintritt</TableHead>
                                <TableHead>Kinder</TableHead>
                                <TableHead>Übernommen</TableHead>
                                <TableHead>Offen</TableHead>
                                <TableHead>Ohne Abteilung</TableHead>
                                <TableHead>Übertrittsdaten</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rounds.length === 0 ? (
                                <TableEmpty colSpan={8}>
                                    Keine abgeschlossene Einschulung.
                                </TableEmpty>
                            ) : (
                                rounds.map((round) => (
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
                                                    eintretend bzw. nicht
                                                    einzuteilen
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell>
                                            {round.transferred}
                                        </TableCell>
                                        <TableCell>{round.open}</TableCell>
                                        <TableCell>
                                            {round.without_division}
                                        </TableCell>
                                        <TableCell>
                                            {round.deletion_proposed_on
                                                ? round.deletion_due
                                                    ? 'zum Löschen vorgeschlagen'
                                                    : `zum Löschen vorgeschlagen ab ${formatDate(round.deletion_proposed_on)}`
                                                : '–'}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                {round.open > 0 ? (
                                                    <Button
                                                        onClick={() =>
                                                            setTaking(round)
                                                        }
                                                        aria-label={`${round.name} in die Schullaufbahn übernehmen`}
                                                    >
                                                        Übernehmen
                                                    </Button>
                                                ) : null}
                                                {round.deletion_due &&
                                                round.transferred > 0 ? (
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            setDeleting(round)
                                                        }
                                                        aria-label={`Übertrittsdaten von ${round.name} löschen`}
                                                    >
                                                        Übertrittsdaten löschen
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <AlertDialog
                open={taking !== null}
                onOpenChange={(value) => (value ? null : setTaking(null))}
                title="In die Schullaufbahn übernehmen?"
                description={
                    taking
                        ? `${taking.open} Kinder aus «${taking.name}» erhalten einen Eintritt am ${formatDate(taking.entry_on)}. Treffer über Name und Geburtsdatum werden verknüpft und in der Meldung gezählt: bitte danach prüfen.`
                        : ''
                }
                confirmLabel="Übernehmen"
                onConfirm={() => {
                    const round = taking;
                    setTaking(null);
                    if (round && !busy) {
                        setBusy(true);
                        router.post(
                            `/verwaltung/schullaufbahn/uebernahme/${round.id}`,
                            {},
                            { onFinish: () => setBusy(false) },
                        );
                    }
                }}
            />
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(value) => (value ? null : setDeleting(null))}
                title="Übertrittsdaten löschen?"
                description="Gelöscht werden alle Angaben des Übertritts der übernommenen Kinder: Formular, Eltern, Beilage «Fördermassnahmen», Zuteilungsentscheide und Unterschriften. Die Schullaufbahn bleibt. Das lässt sich nicht rückgängig machen."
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
