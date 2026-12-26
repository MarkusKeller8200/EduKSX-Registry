import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    buttonClasses,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { SaveButton } from '@/components/save-button';

type School = {
    id: string;
    name: string;
    municipality: string;
    house_id: string | null;
};

type HouseOption = { id: string; name: string; archived: boolean };

type Props = {
    round: { id: string; name: string; status: string };
    schools: School[];
    houses: HouseOption[];
};

/**
 * Regel «Primarschulhaus → Sek-Schulhaus» je Einschulung (#223, Kontrollpunkt 1.5): optional. «Kinder einteilen»
 * schlägt bei Kindern ohne Einteilung das Sek-Schulhaus vor; gespeichert wird nur, was die Verwaltung dort wählt.
 */
export default function SchoolHouseRules({ round, schools, houses }: Props) {
    const { features } = usePage<{
        features?: Record<string, boolean> | null;
    }>().props;
    const closed = round.status === 'closed';
    const form = useForm<{ rules: Record<string, string> }>({
        rules: Object.fromEntries(schools.map((s) => [s.id, s.house_id ?? ''])),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const withRule = schools.filter((s) => s.house_id !== null).length;
    const changed = schools.some(
        (s) => (form.data.rules[s.id] ?? '') !== (s.house_id ?? ''),
    );

    return (
        <AdminLayout>
            <Head
                title={`Regel Primarschulhaus → Sek-Schulhaus – ${round.name}`}
            />
            <PageBand
                title="Regel Primarschulhaus → Sek-Schulhaus"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <Badge variant="outline">
                        {`${withRule} von ${schools.length} mit Regel`}
                    </Badge>
                }
                actions={
                    <>
                        {features?.class_assignment === true ? (
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Zur Klasseneinteilung
                            </Link>
                        ) : null}
                        {!closed ? (
                            <SaveButton
                                changed={changed}
                                loading={form.processing}

                                onClick={() =>
                                    form.put(
                                        `/verwaltung/einschulungen/${round.id}/schulhaus-regeln`,
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Speichern
                            </SaveButton>
                        ) : null}
                    </>
                }
            >
                Optional: Für Kinder eines Primarschulhauses wird beim Einteilen
                das gewählte Sek-Schulhaus vorgeschlagen.
            </PageBand>
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Regeln sind nur noch
                    lesbar.
                </Alert>
            ) : null}
            {errors.rules ? (
                <Alert variant="destructive" announce>
                    {errors.rules}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Sek-Schulhaus je Primarschulhaus"
                panel={false}
                description={
                    <>
                        <p>
                            Aufgeführt sind die Primarschulhäuser mit Klassen in
                            dieser Einschulung.
                        </p>
                        <SectionNote>
                            Nur ein Vorschlag: Unter «Kinder einteilen»
                            erscheint er bei Kindern ohne Einteilung. Eingeteilt
                            wird erst, wenn Sie dort zuteilen.
                        </SectionNote>
                    </>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Regeln je Primarschulhaus">
                        <TableCaption>
                            Vorgeschlagenes Sek-Schulhaus je Primarschulhaus
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">
                                    Primarschulhaus
                                </TableHead>
                                <TableHead scope="col">Schulgemeinde</TableHead>
                                <TableHead scope="col">Sek-Schulhaus</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {schools.length === 0 ? (
                                <TableEmpty colSpan={3}>
                                    Noch keine Primarklassen in dieser
                                    Einschulung.
                                </TableEmpty>
                            ) : (
                                schools.map((school) => (
                                    <TableRow key={school.id}>
                                        <TableHead scope="row">
                                            {school.name}
                                        </TableHead>
                                        <TableCell>
                                            {school.municipality}
                                        </TableCell>
                                        <TableCell>
                                            <NativeSelect
                                                className="min-w-56"
                                                aria-label={`Sek-Schulhaus für ${school.name}`}
                                                disabled={closed}
                                                value={
                                                    form.data.rules[
                                                        school.id
                                                    ] ?? ''
                                                }
                                                onChange={(e) =>
                                                    form.setData('rules', {
                                                        ...form.data.rules,
                                                        [school.id]:
                                                            e.target.value,
                                                    })
                                                }
                                            >
                                                <option value="">
                                                    keine Regel
                                                </option>
                                                {houses
                                                    .filter(
                                                        (h) =>
                                                            !h.archived ||
                                                            h.id ===
                                                                school.house_id,
                                                    )
                                                    .map((h) => (
                                                        <option
                                                            key={h.id}
                                                            value={h.id}
                                                        >
                                                            {h.archived
                                                                ? `${h.name} (archiviert, schlägt nichts vor)`
                                                                : h.name}
                                                        </option>
                                                    ))}
                                            </NativeSelect>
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
