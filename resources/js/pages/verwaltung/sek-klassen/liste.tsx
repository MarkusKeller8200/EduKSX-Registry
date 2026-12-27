import { Head } from '@inertiajs/react';
import {
    Badge,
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
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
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
            <div data-print="hide">
                <PageBand
                    title={title}
                    back={{
                        href: `/verwaltung/einschulungen/${round.id}/klasseneinteilung/uebersicht`,
                        label: 'Übersicht je Schulhaus und Klasse',
                    }}
                    badges={
                        <>
                            <Badge variant="outline">{round.name}</Badge>
                            <Badge variant="outline">
                                <HouseLabel name={sekClass.house} />
                            </Badge>
                            <Badge variant="outline">
                                {kinder(students.length)}
                            </Badge>
                            {sekClass.division ? (
                                <Badge variant="outline">
                                    {`Abteilung ${sekClass.division}`}
                                </Badge>
                            ) : null}
                        </>
                    }
                    actions={
                        <Button
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            Drucken
                        </Button>
                    }
                >
                    {`${round.name}, ${kinder(students.length)}${sekClass.division ? `, Klasse der Abteilung ${sekClass.division}` : ''}. Vertraulich – nur für den internen Gebrauch.`}
                </PageBand>
            </div>
            <PageSection
                title="Kinder der Klasse"
                description="Vertraulich – nur für den internen Gebrauch."
                panel={false}
            >
                <TablePanel>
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
                                        <TableCell>
                                            {s.primary_school}
                                        </TableCell>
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
                </TablePanel>
            </PageSection>
        </AdminLayout>
    );
}
