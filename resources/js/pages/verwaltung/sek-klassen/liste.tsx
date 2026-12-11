import { Head, Link } from '@inertiajs/react';
import {
    Button,
    PrintHeader,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import AdminLayout from '@/layouts/admin-layout';
import { kinder } from '@/lib/kinder';

type Props = {
    round: { id: string; name: string };
    class: { id: string; name: string; division: string | null; house: string };
    students: {
        id: string;
        family_name: string;
        given_name: string;
        primary_school: string;
        division: string | null;
    }[];
};

/**
 * Klassenliste einer Sek-Klasse (#31, K4.4, K4.6) mit Druckansicht: nur mit «Einteilen» und «Zuteilung lesen»
 * (Auflage 525), im Leseprotokoll. Druck schwarz auf weiss mit Vermerk «vertraulich».
 */
export default function ClassList({ round, class: sekClass, students }: Props) {
    const title = `Klassenliste ${sekClass.house} – ${sekClass.name}`;

    return (
        <AdminLayout>
            <Head title={`${title} – ${round.name}`} />
            <PrintHeader title={`${title} – ${round.name} (vertraulich)`} />
            <p className="text-sm" data-print="hide">
                <Link
                    href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung/uebersicht`}
                    className="underline underline-offset-4"
                >
                    Übersicht je Schulhaus und Klasse
                </Link>
            </p>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold tracking-tight">
                    {title}
                </h1>
                <Button
                    variant="outline"
                    data-print="hide"
                    onClick={() => window.print()}
                >
                    Drucken
                </Button>
            </div>
            <p className="text-sm">
                {`${round.name}, ${kinder(students.length)}${sekClass.division ? `, Klasse der Abteilung ${sekClass.division}` : ''}. Vertraulich – nur für den internen Gebrauch.`}
            </p>
            <Table scrollLabel={title}>
                <TableCaption>{`Kinder der Klasse ${sekClass.name} – ${sekClass.house}`}</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">Name</TableHead>
                        <TableHead scope="col">Vorname</TableHead>
                        <TableHead scope="col">Primarschule</TableHead>
                        <TableHead scope="col">Abteilung</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {students.length === 0 ? (
                        <TableEmpty colSpan={4}>
                            Noch keine Kinder in dieser Klasse.
                        </TableEmpty>
                    ) : (
                        students.map((s) => (
                            <TableRow key={s.id}>
                                <TableHead scope="row">
                                    {s.family_name}
                                </TableHead>
                                <TableCell>{s.given_name}</TableCell>
                                <TableCell>{s.primary_school}</TableCell>
                                <TableCell>
                                    {s.division
                                        ? `Abteilung ${s.division}`
                                        : '–'}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </AdminLayout>
    );
}
