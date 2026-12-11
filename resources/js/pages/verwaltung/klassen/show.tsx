import { Head, Link } from '@inertiajs/react';
import {
    Badge,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';

type Student = {
    id: string;
    name: string;
    status: string;
    status_label: string;
    paper_confirmed: boolean;
    /** massgebende Zuteilung mit Quelle, nur mit read_sensitive (#66) */
    placement: string | null;
    /** je Dokument: Formular bzw. Zuteilungsentscheid 1, ggf. Zuteilungsentscheid 2 (#124), ggf. Rückseite */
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
    special_needs_page: specialNeedsPage,
}: {
    class: { id: string; name: string; school: string; round_id: string };
    students: Student[];
    with_placement: boolean;
    /** Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B); ohne: keine Spalte «Rückseite auf Papier» */
    special_needs_page: boolean;
}) {
    const columns = 3 + (withPlacement ? 1 : 0) + (specialNeedsPage ? 1 : 0);

    return (
        <AdminLayout>
            <Head title={`Klasse ${klass.name}`} />
            <PageBand
                title={`Klasse ${klass.name}, ${klass.school}`}
                back={{
                    href: `/verwaltung/einschulungen/${klass.round_id}/klassen`,
                    label: 'Klassen und Zugänge',
                }}
                badges={
                    <Badge variant="outline">
                        {students.length === 1
                            ? '1 Kind'
                            : `${students.length} Kinder`}
                    </Badge>
                }
            />
            <PageSection
                title="Stand je Kind"
                description="Stand und Unterschriften der Kinder dieser Klasse, ohne Inhalte."
                panel={false}
            >
                <TablePanel>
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
                                {specialNeedsPage ? (
                                    <TableHead>Rückseite auf Papier</TableHead>
                                ) : null}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={columns}>
                                    Keine Kinder.
                                </TableEmpty>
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
                                            <TableCell>
                                                {s.placement ?? '–'}
                                            </TableCell>
                                        ) : null}
                                        <TableCell>
                                            <ul>
                                                {s.signatures.map((sig) => (
                                                    <li key={sig.label}>
                                                        {sig.label}:{' '}
                                                        {sig.status_label}
                                                    </li>
                                                ))}
                                            </ul>
                                        </TableCell>
                                        {specialNeedsPage ? (
                                            <TableCell>
                                                {s.paper_confirmed
                                                    ? 'bestätigt'
                                                    : '–'}
                                            </TableCell>
                                        ) : null}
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
