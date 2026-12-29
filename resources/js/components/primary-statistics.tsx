import { Link, router } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Card,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import { ArrowRight, Presentation, School, Users } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import type { OverviewRound } from '@/components/overview-layout';
import { PictureHero } from '@/components/picture-hero';
import { FOCUS_RING } from '@/lib/focus';
import { ringShares } from '@/lib/ring-shares';

export type PrimarySummary = {
    municipality: string;
    classes: number;
    classes_with_teacher: number;
    students: number;
    unassigned: number;
    bista_incomplete: number;
    urls: Record<
        | 'students'
        | 'unassigned'
        | 'incomplete'
        | 'complete'
        | 'classes'
        | 'teachers',
        string
    >;
};

type Part = { label: string; value: number; color: string; href: string };

/** Statistik der Schulverwaltung Primar in «Campus» (#900): Kennzahlen als Karten, Ring und Tabelle, alle mit Link zur Liste. */
export function PrimaryStatistics({
    rounds,
    round,
    summary,
}: {
    rounds: OverviewRound[];
    round: OverviewRound;
    summary: PrimarySummary;
}) {
    const { urls } = summary;

    return (
        <>
            <PictureHero
                eyebrow={summary.municipality}
                title="Statistik"
                picture="municipality"
                badges={
                    rounds.length < 2 ? (
                        <Badge variant="outline">{round.name}</Badge>
                    ) : undefined
                }
                action={
                    rounds.length < 2 ? undefined : (
                        <NativeSelect
                            aria-label="Einschulung"
                            value={round.id}
                            onChange={(e) =>
                                router.get(
                                    '/primar/statistik',
                                    { einschulung: e.target.value },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {rounds.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </NativeSelect>
                    )
                }
            />

            <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Figure
                    label="Lernende"
                    value={summary.students}
                    href={urls.students}
                    icon={<Users />}
                    color="var(--chart-4)"
                />
                <Figure
                    label="Klassen"
                    value={summary.classes}
                    href={urls.classes}
                    icon={<School />}
                    color="var(--chart-3)"
                />
                <Figure
                    label="Klassen mit Klassenlehrperson"
                    value={`${summary.classes_with_teacher} von ${summary.classes}`}
                    href={urls.teachers}
                    icon={<Presentation />}
                    color="var(--chart-1)"
                />
            </ul>

            {summary.unassigned > 0 ? (
                <Alert variant="warning">
                    {summary.unassigned === 1
                        ? 'Eine lernende Person ist'
                        : `${summary.unassigned} Lernende sind`}{' '}
                    noch keiner Klasse zugeteilt.{' '}
                    <Link
                        href={urls.unassigned}
                        className={cn('underline', FOCUS_RING)}
                    >
                        Klasse zuteilen
                    </Link>
                </Alert>
            ) : null}

            {summary.students === 0 ? (
                <Alert variant="info">
                    Es sind noch keine Lernenden erfasst.{' '}
                    <Link
                        href={urls.students}
                        className={cn('underline', FOCUS_RING)}
                    >
                        Zur Liste der Lernenden
                    </Link>
                </Alert>
            ) : (
                <Card className="flex flex-col gap-5 p-4 sm:p-6">
                    <h2 className="font-title text-xl font-bold">
                        Angaben für die Bildungsstatistik
                    </h2>
                    <Ring
                        total={summary.students}
                        parts={[
                            {
                                label: 'Nichts nachzutragen',
                                value:
                                    summary.students - summary.bista_incomplete,
                                color: 'var(--chart-4)',
                                href: urls.complete,
                            },
                            {
                                label: 'Nachzutragen',
                                value: summary.bista_incomplete,
                                color: 'var(--chart-1)',
                                href: urls.incomplete,
                            },
                        ]}
                    />
                    <Link
                        href={urls.students}
                        className={cn(
                            'inline-flex w-fit items-center gap-2 font-medium text-link hover:underline',
                            FOCUS_RING,
                        )}
                    >
                        Zur Liste der Lernenden
                        <ArrowRight className="size-4" aria-hidden />
                    </Link>
                </Card>
            )}
        </>
    );
}

function Figure({
    label,
    value,
    href,
    icon,
    color,
}: {
    label: string;
    value: ReactNode;
    href: string;
    icon: ReactNode;
    color: string;
}) {
    return (
        <li className="flex">
            <Link
                href={href}
                className={cn(
                    'flex w-full items-center gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground transition-colors hover:border-ring sm:p-5',
                    FOCUS_RING,
                    'rounded-xl',
                )}
            >
                <span
                    aria-hidden
                    className="flex size-14 shrink-0 items-center justify-center rounded-xl [&_svg]:size-7"
                    style={{
                        color,
                        backgroundColor: `color-mix(in oklab, ${color} 14%, transparent)`,
                    }}
                >
                    {icon}
                </span>
                <span className="flex min-w-0 flex-col">
                    <span className="text-sm text-muted-foreground">
                        {label}
                    </span>
                    <span className="font-title text-3xl font-bold tabular-nums">
                        {value}
                    </span>
                </span>
            </Link>
        </li>
    );
}

const RADIUS = 80;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;

/** Der Ring ist Schmuck (`aria-hidden`): Anzahl und Anteil stehen in der Tabelle daneben. */
function Ring({ total, parts }: { total: number; parts: Part[] }) {
    const shares = ringShares(parts.map((p) => p.value));
    const visible = parts.filter((p) => p.value > 0).length;
    const gap = visible > 1 ? 3 : 0;
    const lengths = parts.map((p) => (p.value / total) * CIRCUMFERENCE);

    return (
        <div className="grid items-center gap-6 lg:grid-cols-[16rem_1fr] lg:gap-10">
            <svg
                viewBox="0 0 200 200"
                className="mx-auto w-full max-w-60"
                aria-hidden
            >
                <g transform="rotate(-90 100 100)">
                    {parts.map((part, i) =>
                        part.value > 0 ? (
                            <circle
                                key={part.label}
                                cx="100"
                                cy="100"
                                r={RADIUS}
                                fill="none"
                                stroke={part.color}
                                strokeWidth="28"
                                strokeDasharray={`${Math.max(lengths[i] - gap, 2)} ${CIRCUMFERENCE}`}
                                strokeDashoffset={
                                    -lengths
                                        .slice(0, i)
                                        .reduce((sum, l) => sum + l, 0)
                                }
                            >
                                <title>{`${part.label}: ${part.value} (${shares[i]})`}</title>
                            </circle>
                        ) : null,
                    )}
                </g>
                <text
                    x="100"
                    y="104"
                    textAnchor="middle"
                    className="fill-foreground font-title text-[2.25rem] font-bold"
                >
                    {total}
                </text>
                <text
                    x="100"
                    y="126"
                    textAnchor="middle"
                    className="fill-muted-foreground text-[0.9rem]"
                >
                    Lernende
                </text>
            </svg>
            <Table scrollLabel="Angaben für die Bildungsstatistik">
                <TableCaption className="sr-only">
                    Lernende nach Stand der Angaben, mit Anzahl und Anteil
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Status</TableHead>
                        <TableHead numeric>Anzahl</TableHead>
                        <TableHead numeric>Anteil</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {parts.map((part, i) => (
                        <TableRow key={part.label}>
                            <TableHead scope="row">
                                <Link
                                    href={part.href}
                                    className={cn(
                                        'inline-flex items-center gap-3 text-link hover:underline',
                                        FOCUS_RING,
                                    )}
                                >
                                    <span
                                        aria-hidden
                                        className="size-3.5 shrink-0 rounded-full"
                                        style={{ backgroundColor: part.color }}
                                    />
                                    {part.label}
                                </Link>
                            </TableHead>
                            <TableCell numeric>{part.value}</TableCell>
                            <TableCell numeric>{shares[i]}</TableCell>
                        </TableRow>
                    ))}
                </TableBody>
                <TableFooter>
                    <TableRow>
                        <TableHead scope="row">Gesamt</TableHead>
                        <TableCell numeric>{total}</TableCell>
                        <TableCell numeric>100 %</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </div>
    );
}
