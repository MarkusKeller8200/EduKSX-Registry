import { Head, Link, usePage } from '@inertiajs/react';
import {
    Badge,
    Button,
    Card,
    PrintHeader,
    Progress,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowRight,
    Lock,
    Printer,
    School,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import {
    AssignmentFigures,
    assignmentPath,
} from '@/components/assignment-parts';
import { SeatsBar } from '@/components/house-class-parts';
import { HouseLabel } from '@/components/house-label';
import { PictureHero } from '@/components/picture-hero';
import AdminLayout from '@/layouts/admin-layout';
import { houseMark } from '@/lib/house-colors';
import type { HouseColor } from '@/lib/house-colors';
import { classCount } from '@/lib/house-seats';
import { learners } from '@/lib/learners';
import { formatDate } from '@/types/shared';
import type { SharedProps } from '@/types/shared';

type ClassRow = {
    id: string;
    name: string;
    division: string | null;
    count: number;
    /** Plätze; null ohne «Zuteilung lesen» (Auflage 2065) oder nicht festgelegt */
    seats: number | null;
    by_division: Record<string, number> | null;
};

type HouseRow = {
    id: string;
    name: string;
    archived: boolean;
    /** anderes Schulhaus (#439): nur Gesamtzahl; sonst null */
    elsewhere: number | null;
    /** Klassenlisten mit Namen */
    can_list: boolean;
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
 * Stand der Einteilung (#31, K4, #755): Anzahlen für alle mit «Einschulungen lesen»; Verteilung nach Abteilung, Plätze,
 * Fortschritt und «Zuteilung offen» nur mit «Zuteilung lesen» (Server liefert sonst null, Auflagen 524, 527, 2065).
 * Klassenlisten mit Namen nur mit «Einteilen» (Auflage 525). Druckansicht über den Browser.
 */
export default function ClassAssignmentOverview(props: Props) {
    const { round, houses, totals, can_list } = props;
    const classic = useStil() === 'klassisch';
    const path = assignmentPath(round.id);
    const total =
        totals.unassigned === null
            ? null
            : totals.with_class + totals.house_only + totals.unassigned;
    const percent = total ? Math.floor((totals.with_class / total) * 100) : 0;

    return (
        <AdminLayout>
            <Head title={`Stand der Einteilung – ${round.name}`} />
            <PrintHeader
                title={`Stand der Einteilung – ${round.name} (vertraulich)`}
            />
            {/* Kopf nur am Bildschirm; im Druck steht der PrintHeader */}
            <div data-print="hide" className="contents">
                <PictureHero
                    eyebrow={round.name}
                    title="Stand der Einteilung"
                    page="assignment_state"
                    back={{
                        href: `/verwaltung/einschulungen/${round.id}`,
                        label: 'Zur Einschulung',
                    }}
                />
            </div>
            <AssignmentFigures
                counts={totals}
                path={can_list ? path : undefined}
            />
            <section
                aria-label="Fortschritt"
                className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border border-border bg-card px-4 py-4 text-card-foreground shadow-card sm:px-6"
            >
                {total ? (
                    <Progress
                        className="min-w-60 flex-1 [&_span]:text-base [&_span]:font-semibold"
                        label={`${percent} % mit Klasse`}
                        value={totals.with_class}
                        max={total}
                        showValue={false}
                    />
                ) : null}
                <div className="mr-auto">
                    <Badge variant="outline">
                        {round.completed_at
                            ? 'Einteilung abgeschlossen'
                            : 'Einteilung offen'}
                    </Badge>
                    {round.completed_at ? (
                        <p className="mt-1 text-sm">
                            {`am ${formatDate(round.completed_at)} durch ${round.completed_by ?? '–'}`}
                        </p>
                    ) : null}
                </div>
                <Button
                    variant="outline"
                    data-print="hide"
                    onClick={() => window.print()}
                >
                    <Printer className="size-4" aria-hidden />
                    Drucken
                </Button>
            </section>
            {houses.some((h) => h.elsewhere !== null) ? (
                <p className="text-sm">
                    Kennzahlen und Klassen gelten für Ihr Schulhaus und für
                    Lernende ohne Schulhaus. Andere Schulhäuser erscheinen nur
                    mit der Gesamtzahl.
                </p>
            ) : null}
            {totals.placement_open ? (
                <p className="text-sm">
                    {`Zuteilung noch offen: ${learners(totals.placement_open)}. Sie sind in den Zahlen oben nicht enthalten.`}
                </p>
            ) : null}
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
            ) : classic ? (
                <HouseTables {...props} />
            ) : (
                <HouseCards {...props} />
            )}
            {totals.unassigned ? (
                <section
                    aria-label="Ohne Schulhaus"
                    className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-value-amber-border bg-value-amber-soft px-4 py-4 text-foreground sm:px-6"
                >
                    <TriangleAlert
                        className="size-6 shrink-0 text-value-amber-foreground"
                        aria-hidden
                    />
                    <p className="mr-auto text-lg font-semibold">
                        {`${learners(totals.unassigned)} ohne Schulhaus`}
                    </p>
                    {can_list ? (
                        <Link
                            href={`${path}?state=unassigned`}
                            data-print="hide"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Lernende einteilen
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                    ) : null}
                </section>
            ) : null}
            <p className="flex items-center gap-2 border-t border-border pt-4 text-sm text-muted-foreground">
                <Lock className="size-4 shrink-0" aria-hidden />
                Vertraulich · Nur für den internen Gebrauch
            </p>
        </AdminLayout>
    );
}

/** Farbe eines Schulhauses aus den gemeinsamen Angaben */
function useHouseColor(): (id: string) => HouseColor {
    const { secondaryHouses } = usePage<SharedProps>().props;

    return (id) => secondaryHouses?.find((h) => h.id === id)?.color ?? 'teal';
}

function ClassName({ row, link }: { row: ClassRow; link: boolean }) {
    return link ? (
        <Link
            href={`/verwaltung/sek-klassen/${row.id}/liste`}
            className="underline underline-offset-4"
        >
            {row.name}
        </Link>
    ) : (
        row.name
    );
}

/** Verteilung «A 12, B 3», nur wenn sie mehr sagt als die Abteilung der Klasse */
function mix(row: ClassRow): string | null {
    const parts = Object.entries(row.by_division ?? {}).filter(
        ([, n]) => n > 0,
    );

    return parts.length === 0 ||
        (parts.length === 1 && parts[0][0] === row.division)
        ? null
        : parts.map(([d, n]) => `${d} ${n}`).join(', ');
}

/** Stil «Campus»: je Schulhaus eine Karte in seiner Farbe */
function HouseCards({ houses, divisions }: Props) {
    const colorOf = useHouseColor();
    const largest = Math.max(
        1,
        ...houses.flatMap((h) => h.classes.map((c) => c.count)),
    );

    return (
        // Balken auch auf Papier in Farbe
        <div className="grid items-start gap-6 lg:grid-cols-2 print:grid-cols-1 print:[print-color-adjust:exact]">
            {houses.map((house) => (
                <Card
                    key={house.id}
                    role="group"
                    aria-labelledby={`stand-${house.id}`}
                    className="flex min-w-0 break-inside-avoid flex-col gap-4 p-4 sm:p-5"
                >
                    <div className="flex items-center gap-4">
                        <School
                            className="size-12 shrink-0"
                            strokeWidth={1.5}
                            style={{ color: houseMark(colorOf(house.id)) }}
                            aria-hidden
                        />
                        <div className="min-w-0">
                            <h2
                                id={`stand-${house.id}`}
                                className="font-title text-2xl font-bold wrap-anywhere"
                            >
                                {house.name}
                            </h2>
                            <p>
                                {house.elsewhere === null
                                    ? `${house.with_class} mit Klasse · ${house.house_only} ohne Klasse`
                                    : `${learners(house.elsewhere)} eingeteilt · anderes Schulhaus`}
                                {house.archived ? ' · archiviert' : ''}
                            </p>
                        </div>
                    </div>
                    {house.elsewhere !== null ? null : house.classes.length ===
                      0 ? (
                        <p className="text-sm">
                            Keine Klassen in dieser Einschulung.
                        </p>
                    ) : (
                        <Table scrollLabel={`Klassen – ${house.name}`}>
                            <TableCaption className="sr-only">{`Lernende je Klasse – ${house.name}`}</TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Klasse</TableHead>
                                    {divisions ? (
                                        <TableHead scope="col">
                                            Abteilung
                                        </TableHead>
                                    ) : null}
                                    <TableHead scope="col" numeric>
                                        Lernende
                                    </TableHead>
                                    <TableHead scope="col" className="w-1/2">
                                        {divisions ? (
                                            'Plätze'
                                        ) : (
                                            <span className="sr-only">
                                                Vergleich
                                            </span>
                                        )}
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {house.classes.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableHead scope="row">
                                            <ClassName
                                                row={c}
                                                link={house.can_list}
                                            />
                                        </TableHead>
                                        {divisions ? (
                                            <TableCell>
                                                {c.division ?? 'gemischt'}
                                                {mix(c) ? (
                                                    <span className="block text-sm text-muted-foreground">
                                                        {mix(c)}
                                                    </span>
                                                ) : null}
                                            </TableCell>
                                        ) : null}
                                        <TableCell numeric>{c.count}</TableCell>
                                        <TableCell>
                                            {divisions ? (
                                                <SeatsBar
                                                    assigned={c.count}
                                                    seats={c.seats}
                                                    color={colorOf(house.id)}
                                                />
                                            ) : (
                                                <span
                                                    aria-hidden
                                                    className="block h-2.5 rounded-full"
                                                    style={{
                                                        width: `${(c.count / largest) * 100}%`,
                                                        backgroundColor:
                                                            houseMark(
                                                                colorOf(
                                                                    house.id,
                                                                ),
                                                            ),
                                                    }}
                                                />
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </Card>
            ))}
        </div>
    );
}

/** Stil «Klassisch»: je Schulhaus eine Tabelle mit allen Abteilungen */
function HouseTables({ houses, divisions }: Props) {
    const colorOf = useHouseColor();
    const columns = 2 + (divisions ? divisions.length + 1 : 0);

    return (
        <>
            {houses.map((house) => (
                <section
                    key={house.id}
                    className="flex min-w-0 break-inside-avoid flex-col gap-2 rounded-lg border border-border bg-card p-4"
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
                        {house.elsewhere === null
                            ? `${classCount(house.class_count)}, ${learners(house.with_class)} mit Klasse, ${house.house_only} nur Schulhaus (Klasse noch offen)`
                            : `${learners(house.elsewhere)} eingeteilt, anderes Schulhaus`}
                    </p>
                    {house.elsewhere === null ? (
                        <Table scrollLabel={`Übersicht – ${house.name}`}>
                            <TableCaption>{`Lernende je Klasse – ${house.name}`}</TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Klasse</TableHead>
                                    <TableHead scope="col" numeric>
                                        Lernende
                                    </TableHead>
                                    {divisions ? (
                                        <TableHead scope="col">
                                            Plätze
                                        </TableHead>
                                    ) : null}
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
                                                <ClassName
                                                    row={c}
                                                    link={house.can_list}
                                                />
                                                {c.division ? (
                                                    <span className="block text-xs text-muted-foreground">
                                                        {`Klasse der Abteilung ${c.division}`}
                                                    </span>
                                                ) : null}
                                            </TableHead>
                                            <TableCell numeric>
                                                {c.count}
                                            </TableCell>
                                            {divisions ? (
                                                <TableCell>
                                                    <SeatsBar
                                                        assigned={c.count}
                                                        seats={c.seats}
                                                        color={colorOf(
                                                            house.id,
                                                        )}
                                                    />
                                                </TableCell>
                                            ) : null}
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
                                        {divisions ? <TableCell /> : null}
                                        {divisions?.map((d) => (
                                            <TableCell key={d} numeric>
                                                {house.classes.reduce(
                                                    (sum, c) =>
                                                        sum +
                                                        (c.by_division?.[d] ??
                                                            0),
                                                    0,
                                                )}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                </TableFooter>
                            ) : null}
                        </Table>
                    ) : null}
                </section>
            ))}
        </>
    );
}
