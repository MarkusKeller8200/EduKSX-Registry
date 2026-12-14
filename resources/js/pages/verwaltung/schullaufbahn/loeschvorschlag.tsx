import { Head, Link, usePage } from '@inertiajs/react';
import {
    Alert,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { DeleteLearnerButton } from '@/components/delete-learner-button';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type LearnerRow = {
    id: string;
    name: string;
    exit_on: string;
    due_on: string;
};

type Props = {
    learners: LearnerRow[];
    /** zurückgestellt wegen Rekurs (nur Zahl, nur mit Einblick in die Zuteilung) */
    held: number | null;
    days: number;
};

/**
 * Löschvorschlag der Schullaufbahn (#256, Story 22-8, R9): ausgetretene Personen, deren Frist abgelaufen ist. Nur
 * Name, Austritt und «fällig seit». Löschen einzeln mit Bestätigung und frischem zweitem Faktor.
 */
export default function CareerDeletionProposal({
    learners,
    held,
    days,
}: Props) {
    const errors = usePage<SharedProps & { errors: Record<string, string> }>()
        .props.errors;

    return (
        <AdminLayout>
            <Head title="Löschvorschlag der Schullaufbahn" />
            <PageBand
                title="Löschvorschlag der Schullaufbahn"
                back={{
                    href: '/verwaltung/schullaufbahn',
                    label: 'Zurück zur Schullaufbahn',
                }}
            />
            {errors?.learner ? (
                <Alert variant="destructive" announce>
                    {errors.learner}
                </Alert>
            ) : null}
            <PageSection
                title="Zum Löschen vorgeschlagen"
                description={
                    <>
                        <p>
                            Ausgetretene Personen, bei denen das Schuljahr nach
                            dem Austritt seit {days} Tagen läuft. Gelöscht
                            werden die Person mit allen Ereignissen,
                            Klassenzuteilungen, sonderpädagogischen Massnahmen
                            und ihrer Historie. Übertrittsdaten bleiben bis zu
                            ihrer eigenen Frist.
                        </p>
                        <p>
                            Vor dem Löschen prüfen, ob die Daten in die
                            Schulverwaltungsanwendung übernommen sind; dort
                            werden sie archiviert. Das Löschen lässt sich nicht
                            rückgängig machen.
                        </p>
                        {held !== null && held > 0 ? (
                            <p>
                                Zurückgestellt wegen eines Rekurses zum
                                Übertritt: {held}{' '}
                                {held === 1 ? 'Person' : 'Personen'}.
                            </p>
                        ) : null}
                    </>
                }
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Zum Löschen vorgeschlagene Personen">
                        <TableCaption>
                            Zum Löschen vorgeschlagene Personen
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Austritt</TableHead>
                                <TableHead>Fällig seit</TableHead>
                                <TableHead>
                                    <span className="sr-only">Aktionen</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {learners.length === 0 ? (
                                <TableEmpty colSpan={4}>
                                    Keine Person zum Löschen vorgeschlagen.
                                </TableEmpty>
                            ) : (
                                learners.map((learner) => (
                                    <TableRow key={learner.id}>
                                        <TableCell>
                                            <Link
                                                href={`/verwaltung/schullaufbahn/${learner.id}`}
                                            >
                                                {learner.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(learner.exit_on)}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(learner.due_on)}
                                        </TableCell>
                                        <TableCell>
                                            <DeleteLearnerButton
                                                learnerId={learner.id}
                                                name={learner.name}
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </AdminLayout>
    );
}
