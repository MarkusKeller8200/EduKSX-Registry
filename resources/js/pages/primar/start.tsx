import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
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
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import PrimaryLayout from '@/layouts/primary-layout';
import { kinder } from '@/lib/kinder';
import { formatDate } from '@/types/shared';

type Delivery = {
    round: { id: string; name: string };
    due_on: string;
    overdue: boolean;
    delivered_on: string | null;
    classes: number | null;
    students: number | null;
    unassigned: number | null;
    bista_incomplete: number | null;
    completed_on: string | null;
    /** Frist samt 30 Tagen abgelaufen: geschlossen, bis die Sekundarschule eine neue Frist setzt */
    expired: boolean;
    completed_automatically: boolean;
    upload_url: string;
    students_url: string;
    classes_url: string;
};

/** Stand als Text (WCAG 1.4.1): offen, geliefert mit Zahlen, abgeschlossen. */
function status(d: Delivery): string {
    if (d.delivered_on === null) {
        return d.expired ? 'Nicht geliefert, Frist abgelaufen' : 'Offen';
    }
    const counts = `${d.classes === 1 ? '1 Klasse' : `${d.classes ?? 0} Klassen`}, ${kinder(d.students ?? 0)}`;
    if (d.completed_automatically || (d.completed_on === null && d.expired)) {
        return `Geschlossen nach Ablauf der Frist, ${counts}`;
    }
    if (d.completed_on !== null) {
        return `Abgeschlossen am ${formatDate(d.completed_on)}, ${counts}`;
    }
    const open: string[] = [];
    if ((d.unassigned ?? 0) > 0) {
        open.push(`${d.unassigned} ohne Klasse`);
    }
    if ((d.bista_incomplete ?? 0) > 0) {
        open.push(`${d.bista_incomplete} mit fehlenden BISTA-Angaben`);
    }

    return `Geliefert am ${formatDate(d.delivered_on)}, ${counts}${open.length > 0 ? ` (davon ${open.join(', ')})` : ''}; noch nicht abgeschlossen`;
}

/**
 * Startseite der Schulverwaltung einer Primarschulgemeinde (#111): Lieferaufträge der eigenen Gemeinde mit Frist und
 * Stand, «Klassenliste importieren» und nach dem Hochladen «Kinder prüfen» (#159 Teil B). Vor dem Hochladen «Von Hand
 * erfassen», immer «Schulhäuser und Klassen» (#180). Stand immer als Text (WCAG 1.4.1).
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
            <PageBand
                title="Listen für die Sekundarschule"
                badges={
                    municipality !== null ? (
                        <Badge variant="outline">
                            Schulgemeinde: {municipality}
                        </Badge>
                    ) : undefined
                }
            />
            {municipality === null ? (
                <Alert variant="warning">
                    Ihre Schulgemeinde ist nicht mehr aktiv. Bitte wenden Sie
                    sich an die Sekundarschule.
                </Alert>
            ) : null}
            {deliveries.some((d) => d.expired) ? (
                <Alert variant="info">
                    Mindestens eine Lieferung ist geschlossen, weil die Frist
                    seit mehr als 30 Tagen vorbei ist oder das Schuljahr
                    begonnen hat. Für Änderungen braucht es eine neue Frist der
                    Sekundarschule.
                </Alert>
            ) : null}
            {deliveries.some((d) => d.overdue && !d.expired) ? (
                <Alert variant="warning">
                    Bei mindestens einem Auftrag ist die Frist abgelaufen. Sie
                    können die Liste trotzdem hochladen.
                </Alert>
            ) : null}
            <PageSection title="Ihre Einschulungen" panel={false}>
                <TablePanel>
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
                                    Zurzeit gibt es keinen Auftrag. Sie erhalten
                                    eine E-Mail, sobald die Sekundarschule Sie
                                    einlädt.
                                </TableEmpty>
                            ) : (
                                deliveries.map((d) => (
                                    <TableRow key={d.round.id}>
                                        <TableCell>{d.round.name}</TableCell>
                                        <TableCell>
                                            {formatDate(d.due_on)}
                                            {d.overdue ? ' (abgelaufen)' : ''}
                                        </TableCell>
                                        <TableCell>{status(d)}</TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                <Link
                                                    href={d.students_url}
                                                    className={buttonClasses({
                                                        variant:
                                                            d.delivered_on !==
                                                                null &&
                                                            d.completed_on ===
                                                                null &&
                                                            !d.expired
                                                                ? 'default'
                                                                : 'outline',
                                                    })}
                                                    aria-label={`${d.delivered_on !== null ? 'Kinder prüfen' : 'Von Hand erfassen'}: ${d.round.name}`}
                                                >
                                                    {d.delivered_on !== null
                                                        ? 'Kinder prüfen'
                                                        : 'Von Hand erfassen'}
                                                </Link>
                                                <Link
                                                    href={d.classes_url}
                                                    className={buttonClasses({
                                                        variant: 'outline',
                                                    })}
                                                    aria-label={`Schulhäuser und Klassen: ${d.round.name}`}
                                                >
                                                    Schulhäuser und Klassen
                                                </Link>
                                                {d.expired ? null : (
                                                    <Link
                                                        href={d.upload_url}
                                                        className={buttonClasses(
                                                            {
                                                                variant:
                                                                    d.delivered_on !==
                                                                    null
                                                                        ? 'outline'
                                                                        : 'default',
                                                            },
                                                        )}
                                                        aria-label={`${d.delivered_on !== null ? 'Klassenliste erneut importieren' : 'Klassenliste importieren'}: ${d.round.name}`}
                                                    >
                                                        {d.delivered_on !== null
                                                            ? 'Klassenliste erneut importieren'
                                                            : 'Klassenliste importieren'}
                                                    </Link>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </PrimaryLayout>
    );
}
