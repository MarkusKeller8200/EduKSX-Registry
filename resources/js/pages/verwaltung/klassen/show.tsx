import { Head, Link } from '@inertiajs/react';
import {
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

type Student = {
    id: string;
    name: string;
    status: string;
    status_label: string;
    paper_confirmed: boolean;
    /** massgebende Zuteilung mit Quelle, nur mit read_sensitive (#66) */
    placement: string | null;
    signatures: {
        label: string;
        status: string | null;
        status_label: string;
    }[];
};

/**
 * V7 Stand einer Klasse: Kinder mit Stand, ohne Inhalte (Story G1). Spalte «Zuteilung» (massgebende Abteilung mit
 * Quelle, #66) nur mit Recht «Zuteilung lesen».
 */
export default function ClassShow({
    class: klass,
    students,
    with_placement: withPlacement,
}: {
    class: { id: string; name: string; school: string; round_id: string };
    students: Student[];
    with_placement: boolean;
}) {
    const columns = withPlacement ? 5 : 4;

    return (
        <AdminLayout>
            <Head title={`Klasse ${klass.name}`} />
            <p className="text-sm">
                <Link
                    href={`/verwaltung/einschulungen/${klass.round_id}/klassen`}
                    className="underline underline-offset-4"
                >
                    Klassen und Zugänge
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Klasse {klass.name}, {klass.school}
            </h1>
            <Table scrollLabel="Kinder">
                <TableCaption>Stand je Kind</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Kind</TableHead>
                        <TableHead>Stand</TableHead>
                        {withPlacement ? (
                            <TableHead>Zuteilung</TableHead>
                        ) : null}
                        <TableHead>Unterschrift</TableHead>
                        <TableHead>Rückseite auf Papier</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {students.length === 0 ? (
                        <TableEmpty colSpan={columns}>Keine Kinder.</TableEmpty>
                    ) : (
                        students.map((s) => (
                            <TableRow key={s.id}>
                                <TableCell>
                                    <Link
                                        href={`/verwaltung/kinder/${s.id}`}
                                        className="underline underline-offset-4"
                                    >
                                        {s.name}
                                    </Link>
                                </TableCell>
                                <TableCell>{s.status_label}</TableCell>
                                {withPlacement ? (
                                    <TableCell>{s.placement ?? '–'}</TableCell>
                                ) : null}
                                <TableCell>
                                    <ul>
                                        {s.signatures.map((sig) => (
                                            <li key={sig.label}>
                                                {sig.label}: {sig.status_label}
                                            </li>
                                        ))}
                                    </ul>
                                </TableCell>
                                <TableCell>
                                    {s.paper_confirmed ? 'bestätigt' : '–'}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </AdminLayout>
    );
}
