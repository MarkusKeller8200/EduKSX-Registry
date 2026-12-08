import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    buttonClasses,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import PrimaryLayout from '@/layouts/primary-layout';
import { formatDate } from '@/types/shared';

type Delivery = {
    round: { id: string; name: string };
    due_on: string;
    overdue: boolean;
    delivered_on: string | null;
    classes: number | null;
    students: number | null;
    upload_url: string;
};

/**
 * Startseite der Schulverwaltung einer Primarschulgemeinde (#111): Lieferaufträge der eigenen Gemeinde mit Frist und
 * Stand, «Liste hochladen». Stand immer als Text (WCAG 1.4.1).
 */
export default function PrimaryStart({
    municipality,
    deliveries,
}: {
    municipality: string | null;
    deliveries: Delivery[];
}) {
    return (
        <PrimaryLayout>
            <Head title="Listen für die Sekundarschule" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Listen für die Sekundarschule
            </h1>
            {municipality === null ? (
                <Alert variant="warning">
                    Ihre Gemeinde ist nicht mehr aktiv. Bitte wenden Sie sich an
                    die Sekundarschule.
                </Alert>
            ) : (
                <p>Gemeinde: {municipality}</p>
            )}
            {deliveries.some((d) => d.overdue) ? (
                <Alert variant="warning">
                    Bei mindestens einem Auftrag ist die Frist abgelaufen. Sie
                    können die Liste trotzdem hochladen.
                </Alert>
            ) : null}
            <Table scrollLabel="Ihre Einschulungen">
                <TableCaption>Ihre Einschulungen</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Einschulung</TableHead>
                        <TableHead>Frist</TableHead>
                        <TableHead>Stand</TableHead>
                        <TableHead>Aktion</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {deliveries.length === 0 ? (
                        <TableEmpty colSpan={4}>
                            Zurzeit gibt es keinen Auftrag. Sie erhalten eine
                            E-Mail, sobald die Sekundarschule Sie einlädt.
                        </TableEmpty>
                    ) : (
                        deliveries.map((d) => (
                            <TableRow key={d.round.id}>
                                <TableCell>{d.round.name}</TableCell>
                                <TableCell>
                                    {formatDate(d.due_on)}
                                    {d.overdue ? ' (abgelaufen)' : ''}
                                </TableCell>
                                <TableCell>
                                    {d.delivered_on !== null
                                        ? `Geliefert am ${formatDate(d.delivered_on)}, ${d.classes ?? 0} Klassen, ${d.students ?? 0} Kinder`
                                        : 'Offen'}
                                </TableCell>
                                <TableCell>
                                    <Link
                                        href={d.upload_url}
                                        className={buttonClasses({
                                            variant:
                                                d.delivered_on !== null
                                                    ? 'outline'
                                                    : 'default',
                                        })}
                                        aria-label={`${d.delivered_on !== null ? 'Liste erneut hochladen' : 'Liste hochladen'}: ${d.round.name}`}
                                    >
                                        {d.delivered_on !== null
                                            ? 'Liste erneut hochladen'
                                            : 'Liste hochladen'}
                                    </Link>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </PrimaryLayout>
    );
}
