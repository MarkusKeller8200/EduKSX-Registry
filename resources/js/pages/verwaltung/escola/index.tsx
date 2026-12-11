import { Head, Link, router, usePage } from '@inertiajs/react';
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
import EscolaLogin, {
    type EscolaSetup,
    type EscolaState,
} from '@/components/escola-login';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { useState } from 'react';

type Student = {
    id: string;
    name: string;
    class_name: string;
    escola_student_id: number | null;
    documents: number;
    transferred: number;
};

/** Einschulung mit Stand der Übertragung (Sammellauf, #116) */
type RoundProgress = {
    id: string;
    name: string;
    progress: string;
};

/** Datei eines Kindes «nicht eintretend», die noch in Escola liegt (#67, Auflage 193) */
type Removal = {
    id: string;
    student: string;
    class_name: string;
    label: string;
    escola_student_id: number;
    status_label: string;
    performed_at: string;
};

/**
 * Escola (#17): Kinder mit signierten Dokumenten (abgelegt), Zuordnung zu Escola und Stand der Übertragung.
 * Übertragen nur mit Recht `escola_transfers.write` und frischem zweitem Faktor.
 */
export default function EscolaIndex({
    escola,
    setup,
    students,
    removals,
    rounds,
}: {
    escola: EscolaState;
    setup: EscolaSetup;
    students: Student[];
    removals: Removal[];
    rounds: RoundProgress[];
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const [removing, setRemoving] = useState<Removal | null>(null);

    return (
        <AdminLayout>
            <Head title="Escola-Dossier" />
            <PageBand title="Signierte Dokumente ins Escola-Dossier übertragen">
                Je Kind zuerst die Zuordnung zur Person in Escola bestätigen,
                dann den Probelauf ausführen und danach übertragen. Für alle
                bereiten Kinder einer Einschulung zusammen gibt es den
                Sammellauf.
            </PageBand>
            {!setup.folders ? (
                <Alert variant="warning">
                    Die Zielordner in Escola sind nicht eingerichtet
                    (ESCOLA_FOLDER_TRANSITION, ESCOLA_FOLDER_SPECIAL_NEEDS). Es
                    ist keine Übertragung möglich.
                </Alert>
            ) : null}
            <PageSection
                title="Anmeldung bei Escola"
                description={
                    <SectionNote>
                        Die Rückseite «Sonderpädagogische Massnahmen» wird nur
                        in den Ordner der Schulleitung und SHP übertragen und
                        hier nie angezeigt.
                    </SectionNote>
                }
                panel={false}
            >
                <EscolaLogin escola={escola} setup={setup} />
            </PageSection>
            {rounds.length > 0 ? (
                <PageSection
                    id="batch-heading"
                    title="Sammellauf je Einschulung"
                    description="Alle bereiten Kinder einer Einschulung zusammen übertragen."
                    columns={1}
                >
                    <ul className="flex flex-col gap-1">
                        {rounds.map((round) => (
                            <li key={round.id}>
                                <Link
                                    href={`/verwaltung/escola/einschulungen/${round.id}/sammellauf`}
                                    className="underline underline-offset-4"
                                >
                                    {round.name}
                                </Link>
                                : {round.progress}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
            {removals.length > 0 ? (
                <PageSection
                    id="removals-heading"
                    title="Escola-Entfernung offen"
                    description={
                        <p>
                            Diese Kinder treten nicht in die Sekundarschule ein.
                            Ihre Dokumente liegen noch im Escola-Dossier und
                            müssen dort entfernt werden. Nach dem Entfernen wird
                            die Escola-Anmeldung beendet; für die nächste Datei
                            bitte erneut anmelden.
                        </p>
                    }
                    panel={false}
                >
                    {errors.transfer ? (
                        <Alert variant="destructive" announce>
                            {errors.transfer}
                        </Alert>
                    ) : null}
                    <TablePanel>
                        <Table scrollLabel="Escola-Entfernung offen">
                            <TableCaption>Escola-Entfernung offen</TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Kind</TableHead>
                                    <TableHead>Klasse (Primar)</TableHead>
                                    <TableHead>Dokument</TableHead>
                                    <TableHead>Escola-ID</TableHead>
                                    <TableHead>Stand</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Aktion</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {removals.map((removal) => (
                                    <TableRow key={removal.id}>
                                        <TableCell>{removal.student}</TableCell>
                                        <TableCell>
                                            {removal.class_name}
                                        </TableCell>
                                        <TableCell>{removal.label}</TableCell>
                                        <TableCell>
                                            {removal.escola_student_id}
                                        </TableCell>
                                        <TableCell>
                                            {removal.status_label} am{' '}
                                            {formatDate(removal.performed_at)}
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="outline"
                                                aria-label={`${removal.label} von ${removal.student} in Escola entfernen`}
                                                onClick={() =>
                                                    setRemoving(removal)
                                                }
                                            >
                                                In Escola entfernen …
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ) : null}
            <PageSection
                title="Kinder mit signierten Dokumenten"
                description="Je Kind Zuordnung, Probelauf und Übertragung auf der Seite des Kindes."
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Kinder mit signierten Dokumenten">
                        <TableCaption>
                            Kinder mit signierten Dokumenten
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Kind</TableHead>
                                <TableHead>Klasse (Primar)</TableHead>
                                <TableHead>Escola-ID</TableHead>
                                <TableHead numeric>Dokumente</TableHead>
                                <TableHead numeric>Übertragen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Noch keine signierten Dokumente abgelegt.
                                </TableEmpty>
                            ) : (
                                students.map((student) => (
                                    <TableRow key={student.id}>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/escola/kinder/${student.id}`}
                                                className="underline underline-offset-4"
                                            >
                                                {student.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {student.class_name}
                                        </TableCell>
                                        <TableCell>
                                            {student.escola_student_id ??
                                                'nicht zugeordnet'}
                                        </TableCell>
                                        <TableCell numeric>
                                            {student.documents}
                                        </TableCell>
                                        <TableCell numeric>
                                            {student.transferred}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRemoving(null);
                    }
                }}
                title="Datei in Escola entfernen?"
                description={
                    removing === null
                        ? 'Die Datei wird im Escola-Dossier gelöscht. Danach wird die Escola-Anmeldung beendet.'
                        : `${removing.label} von ${removing.student} wird im Escola-Dossier gelöscht. Danach wird die Escola-Anmeldung beendet.`
                }
                tone="destructive"
                confirmLabel="In Escola löschen"
                onConfirm={() =>
                    removing === null
                        ? undefined
                        : router.post(
                              `/verwaltung/escola/transfers/${removing.id}/rueckgaengig`,
                              { confirm: true },
                              { preserveScroll: true },
                          )
                }
            />
        </AdminLayout>
    );
}
