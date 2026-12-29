import { Link } from '@inertiajs/react';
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
import { needsClosing } from '@/lib/rounds';
import type { RoundSummary } from '@/lib/rounds';
import { formatDate } from '@/types/shared';

/** Schuljahre als Tabelle, Stil «Klassisch». */
export function RoundsTable({
    title,
    rounds,
    empty,
}: {
    title: string;
    rounds: RoundSummary[];
    empty?: string;
}) {
    return (
        <Table scrollLabel={title}>
            <TableCaption className="sr-only">{title}</TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Einschulung</TableHead>
                    <TableHead>Schuljahr</TableHead>
                    <TableHead>Frist ZE1</TableHead>
                    <TableHead>Zugänge gültig bis</TableHead>
                    <TableHead numeric>Klassen</TableHead>
                    <TableHead numeric>Lernende</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>Ablauf</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rounds.length === 0 ? (
                    <TableEmpty colSpan={8}>{empty}</TableEmpty>
                ) : (
                    rounds.map((round) => (
                        <TableRow key={round.id}>
                            <TableCell>
                                <Link
                                    href={`/verwaltung/einschulungen/${round.id}`}
                                    className="underline underline-offset-4"
                                >
                                    {round.name}
                                </Link>
                            </TableCell>
                            <TableCell>{round.school_year}</TableCell>
                            <TableCell>
                                {formatDate(round.submission_due_on)}
                            </TableCell>
                            <TableCell>
                                {formatDate(round.links_valid_until_on)}
                            </TableCell>
                            <TableCell numeric>{round.classes_count}</TableCell>
                            <TableCell numeric>
                                {round.students_count ?? (
                                    <>
                                        <span aria-hidden>–</span>
                                        <span className="block text-xs text-muted-foreground">
                                            Übertrittsdaten gelöscht
                                        </span>
                                    </>
                                )}
                            </TableCell>
                            <TableCell>
                                {round.status_label}
                                {needsClosing(round)
                                    ? ' – bitte abschliessen'
                                    : null}
                            </TableCell>
                            <TableCell>
                                <Link
                                    href={`/verwaltung/einschulungen/${round.id}/ablauf`}
                                    aria-label={`Ablauf von ${round.name}`}
                                    className="underline underline-offset-4"
                                >
                                    Ablauf
                                </Link>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
