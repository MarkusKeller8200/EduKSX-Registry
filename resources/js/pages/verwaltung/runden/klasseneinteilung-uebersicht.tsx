import { Head, Link } from '@inertiajs/react';
import {
    Badge,
    Button,
    PrintHeader,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageBand } from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
import AdminLayout from '@/layouts/admin-layout';
import { kinder } from '@/lib/kinder';
import { formatDate } from '@/types/shared';

type ClassRow = {
    id: string;
    name: string;
    division: string | null;
    count: number;
    by_division: Record<string, number> | null;
};

type HouseRow = {
    id: string;
    name: string;
    archived: boolean;
    classes: ClassRow[];
    class_count: number;
    with_class: number;
    house_only: number;
    by_division: Record<string, number> | null;
};

type Props = {
    round: {
        id: string;
        name: string;
        completed_at: string | null;
        completed_by: string | null;
    };
    houses: HouseRow[];
    /** null ohne «Zuteilung lesen»: keine Spalten je Abteilung (Auflage 524) */
    divisions: string[] | null;
    totals: {
        /** null ohne «Zuteilung lesen»: sonst liesse sich «Zuteilung offen» errechnen (Auflage 527) */
        entering: number | null;
        with_class: number;
        house_only: number;
        /** null ohne «Zuteilung lesen» (Auflage 527) */
        unassigned: number | null;
        placement_open: number | null;
    };
    can_list: boolean;
};

/**
 * Übersicht je Schulhaus und Klasse (#31, K4): Kinderzahlen für alle mit «Einschulungen lesen»; Verteilung nach
 * Abteilung, Abteilung der Klasse und «Zuteilung offen» nur mit «Zuteilung lesen» (Server liefert sonst null,
 * Auflagen 524, 527). Klassenlisten mit Namen nur mit «Einteilen» (Auflage 525). Druckansicht über den Browser.
 */
export default function ClassAssignmentOverview({
    round,
    houses,
    divisions,
    totals,
    can_list,
}: Props) {
    const columns = 2 + (divisions?.length ?? 0);

    return (
        <AdminLayout>
            <Head title={`Übersicht Klasseneinteilung – ${round.name}`} />
            <PrintHeader
                title={`Übersicht Klasseneinteilung – ${round.name} (vertraulich)`}
            />
            {/* Kopfband nur am Bildschirm; im Druck steht der PrintHeader */}
            <div data-print="hide" className="contents">
                <PageBand
                    title="Übersicht je Schulhaus und Klasse"
                    back={{
                        href: `/verwaltung/einschulungen/${round.id}`,
                        label: round.name,
                    }}
                    badges={
                        <Badge variant="outline">
                            {round.completed_at
                                ? 'Einteilung abgeschlossen'
                                : 'Einteilung offen'}
                        </Badge>
                    }
                    actions={
                        <Button
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            Drucken
                        </Button>
                    }
                />
            </div>
            <p className="text-sm">
                Vertraulich – nur für den internen Gebrauch.
            </p>
            {round.completed_at ? (
                <p>{`Einteilung abgeschlossen am ${formatDate(round.completed_at)} durch ${round.completed_by ?? '–'}.`}</p>
            ) : (
                <p>Die Einteilung ist noch nicht abgeschlossen.</p>
            )}

            <section
                aria-labelledby="totals-heading"
                className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4"
            >
                <h2 id="totals-heading" className="text-lg font-semibold">
                    Gesamt
                </h2>
                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                    {totals.entering !== null ? (
                        <>
                            <dt>Eintretende Kinder</dt>
                            <dd className="font-semibold">{totals.entering}</dd>
                        </>
                    ) : null}
                    <dt>Mit Klasse eingeteilt</dt>
                    <dd className="font-semibold">{totals.with_class}</dd>
                    <dt>Nur Schulhaus, Klasse noch offen</dt>
                    <dd className="font-semibold">{totals.house_only}</dd>
                    {totals.unassigned !== null ? (
                        <>
                            <dt>Noch nicht eingeteilt</dt>
                            <dd className="font-semibold">
                                {totals.unassigned}
                            </dd>
                        </>
                    ) : null}
                    {totals.placement_open !== null ? (
                        <>
                            <dt>Zuteilung noch offen</dt>
                            <dd className="font-semibold">
                                {totals.placement_open}
                            </dd>
                        </>
                    ) : null}
                </dl>
            </section>

            {houses.length === 0 ? (
                <p>
                    Noch keine Schulhäuser der Sek erfasst.
                    {can_list ? (
                        <>
                            {' '}
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/sek-klassen`}
                                className="underline underline-offset-4"
                                data-print="hide"
                            >
                                Schulhäuser und Sek-Klassen erfassen
                            </Link>
                        </>
                    ) : null}
                </p>
            ) : null}
            {houses.map((house) => (
                <section
                    key={house.id}
                    className="flex break-inside-avoid flex-col gap-2 rounded-lg border border-border bg-card p-4"
                    aria-labelledby={`overview-${house.id}`}
                >
                    <h2
                        id={`overview-${house.id}`}
                        className="text-lg font-semibold"
                    >
                        <HouseLabel name={house.name} />{' '}
                        {house.archived ? (
                            <Badge variant="outline">archiviert</Badge>
                        ) : null}
                    </h2>
                    <p className="text-sm">
                        {`${house.class_count === 1 ? '1 Klasse' : `${house.class_count} Klassen`}, ${kinder(house.with_class)} mit Klasse, ${house.house_only} nur Schulhaus (Klasse noch offen)`}
                    </p>
                    <Table scrollLabel={`Übersicht – ${house.name}`}>
                        <TableCaption>{`Kinder je Klasse – ${house.name}`}</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Klasse</TableHead>
                                <TableHead scope="col" numeric>
                                    Kinder
                                </TableHead>
                                {divisions?.map((d) => (
                                    <TableHead key={d} scope="col" numeric>
                                        {`Abteilung ${d}`}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {house.classes.length === 0 ? (
                                <TableEmpty colSpan={columns}>
                                    Keine Klassen in dieser Einschulung.
                                </TableEmpty>
                            ) : (
                                house.classes.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableHead scope="row">
                                            {can_list ? (
                                                <Link
                                                    href={`/verwaltung/sek-klassen/${c.id}/liste`}
                                                    className="underline underline-offset-4"
                                                >
                                                    {c.name}
                                                </Link>
                                            ) : (
                                                c.name
                                            )}
                                            {c.division ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    {`Klasse der Abteilung ${c.division}`}
                                                </span>
                                            ) : null}
                                        </TableHead>
                                        <TableCell numeric>{c.count}</TableCell>
                                        {divisions?.map((d) => (
                                            <TableCell key={d} numeric>
                                                {c.by_division?.[d] ?? 0}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                        {house.classes.length > 0 ? (
                            <TableFooter>
                                <TableRow>
                                    <TableHead scope="row">
                                        Total mit Klasse
                                    </TableHead>
                                    <TableCell numeric>
                                        {house.with_class}
                                    </TableCell>
                                    {divisions?.map((d) => (
                                        <TableCell key={d} numeric>
                                            {house.classes.reduce(
                                                (sum, c) =>
                                                    sum +
                                                    (c.by_division?.[d] ?? 0),
                                                0,
                                            )}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            </TableFooter>
                        ) : null}
                    </Table>
                </section>
            ))}
        </AdminLayout>
    );
}
