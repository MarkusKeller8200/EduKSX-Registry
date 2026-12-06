import { Head, Link } from '@inertiajs/react';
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
import EscolaLogin, {
    type EscolaSetup,
    type EscolaState,
} from '@/components/escola-login';
import AdminLayout from '@/layouts/admin-layout';

type Student = {
    id: string;
    name: string;
    class_name: string;
    escola_student_id: number | null;
    documents: number;
    transferred: number;
};

/**
 * Escola (#17): Kinder mit signierten Dokumenten (abgelegt), Zuordnung zu Escola und Stand der Übertragung.
 * Übertragen nur mit Recht `escola_transfers.write` und frischem zweitem Faktor.
 */
export default function EscolaIndex({
    escola,
    setup,
    students,
}: {
    escola: EscolaState;
    setup: EscolaSetup;
    students: Student[];
}) {
    return (
        <AdminLayout>
            <Head title="Escola-Dossier" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Signierte Dokumente ins Escola-Dossier übertragen
            </h1>
            <p>
                Je Kind zuerst die Zuordnung zur Person in Escola bestätigen,
                dann den Probelauf ausführen und danach übertragen. Die
                Rückseite «Sonderpädagogische Massnahmen» wird nur in den Ordner
                der Schulleitung und SHP übertragen und hier nie angezeigt.
            </p>
            {!setup.folders ? (
                <Alert variant="warning">
                    Die Zielordner in Escola sind nicht eingerichtet
                    (ESCOLA_FOLDER_TRANSITION, ESCOLA_FOLDER_SPECIAL_NEEDS). Es
                    ist keine Übertragung möglich.
                </Alert>
            ) : null}
            <EscolaLogin escola={escola} setup={setup} />
            <Table scrollLabel="Kinder mit signierten Dokumenten">
                <TableCaption>Kinder mit signierten Dokumenten</TableCaption>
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
                                <TableCell>{student.class_name}</TableCell>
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
        </AdminLayout>
    );
}
