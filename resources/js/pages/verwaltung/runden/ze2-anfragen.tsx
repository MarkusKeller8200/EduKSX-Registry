import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type Status = 'open' | 'planned' | 'done' | 'cancelled';

type Request = {
    id: string;
    lock_version: number;
    student_id: string;
    name: string;
    class: string;
    school: string;
    class_teachers: string[];
    message: string;
    requested_at: string;
    status: Status;
    house: string | null;
    responsible: string[];
    plan: {
        secondary_teacher_name: string;
        scheduled_at: string | null;
        place: string | null;
    } | null;
};

const STATUS: Record<
    Status,
    { label: string; variant: 'warning' | 'info' | 'success' | 'outline' }
> = {
    open: { label: 'Offen', variant: 'warning' },
    planned: { label: 'Geplant', variant: 'info' },
    done: { label: 'Erledigt', variant: 'success' },
    cancelled: { label: 'Entfällt', variant: 'outline' },
};

function planLabel(plan: Request['plan']): string {
    if (!plan) {
        return '–';
    }
    const when = plan.scheduled_at
        ? formatDate(plan.scheduled_at)
        : 'Termin offen';

    return `${plan.secondary_teacher_name}, ${when}${plan.place ? `, ${plan.place}` : ''}`;
}

/**
 * Anfragen für Zweitgespräche (#229, Kontrollpunkte 22 und 23): Die Klassenlehrperson fragt beim Kind an, die
 * zuständige Schulleitung des Sek-Schulhauses (sonst die Verwaltung Sek) sieht die Anfrage hier. Planen auf
 * «Zuteilungsentscheid 2». Recht second_talks.write und Zuteilung lesen (Server).
 */
export default function SecondTalkRequests({
    round,
    requests,
}: {
    round: { id: string; name: string; status: string };
    requests: Request[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const closed = round.status === 'closed';
    const open = requests.filter((r) => r.status === 'open').length;

    const toggle = (request: Request, done: boolean) =>
        router.put(
            `/verwaltung/ze2-anfragen/${request.id}/erledigt`,
            { lock_version: request.lock_version, done },
            { preserveScroll: true },
        );

    return (
        <AdminLayout>
            <Head title={`Anfragen Zweitgespräch – ${round.name}`} />
            <PageBand
                title="Anfragen Zweitgespräch"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        <Badge variant={open > 0 ? 'warning' : 'outline'}>
                            {open === 1 ? '1 offen' : `${open} offen`}
                        </Badge>
                        <Badge variant="outline">
                            {requests.length === 1
                                ? '1 Anfrage'
                                : `${requests.length} Anfragen`}
                        </Badge>
                    </>
                }
                actions={
                    <Link
                        href={`/verwaltung/einschulungen/${round.id}/ze2`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Zweitgespräche planen
                    </Link>
                }
            />
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Anfragen sind nur
                    noch lesbar.
                </Alert>
            ) : null}
            {errors.lock_version || errors.second_talk_request ? (
                <Alert variant="destructive" announce>
                    {errors.lock_version ?? errors.second_talk_request}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Anfragen der Klassenlehrpersonen"
                panel={false}
                description={
                    <>
                        <p>
                            Klassenlehrpersonen fragen hier ein Zweitgespräch
                            an, wenn die Eltern dem Zuteilungsentscheid 1 nicht
                            zugestimmt haben. Zuständig ist die Schulleitung des
                            Sek-Schulhauses des Kindes; ohne Schulhaus oder
                            Schulleitung die Verwaltung Sek.
                        </p>
                        <SectionNote>
                            Sie sehen die Anfragen Ihres Schulhauses und jene
                            ohne zuständige Schulleitung. Lehrperson und Termin
                            teilen Sie unter «Zweitgespräche planen» zu; die
                            Anfrage gilt dann als geplant.
                        </SectionNote>
                    </>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Anfragen Zweitgespräch">
                        <TableCaption>Anfragen für Zweitgespräche</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Kind</TableHead>
                                <TableHead>Klasse (Primar)</TableHead>
                                <TableHead>Nachricht der KLP</TableHead>
                                <TableHead>Schulhaus Sek</TableHead>
                                <TableHead>Planung</TableHead>
                                <TableHead>Stand</TableHead>
                                <TableHead>Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {requests.length === 0 ? (
                                <TableEmpty colSpan={7}>
                                    Keine Anfragen.
                                </TableEmpty>
                            ) : (
                                requests.map((request) => (
                                    <TableRow key={request.id}>
                                        <TableCell>
                                            <div className="font-medium">
                                                {request.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                angefragt am{' '}
                                                {formatDate(
                                                    request.requested_at,
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div>{request.class}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {request.school}
                                                {request.class_teachers.length >
                                                0
                                                    ? ` · ${request.class_teachers.join(', ')}`
                                                    : ''}
                                            </div>
                                        </TableCell>
                                        <TableCell className="max-w-md whitespace-pre-line">
                                            {request.message}
                                        </TableCell>
                                        <TableCell>
                                            <div>
                                                {request.house ? (
                                                    <HouseLabel
                                                        name={request.house}
                                                    />
                                                ) : (
                                                    '–'
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {request.responsible.length > 0
                                                    ? request.responsible.join(
                                                          ', ',
                                                      )
                                                    : 'Verwaltung Sek'}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {planLabel(request.plan)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    STATUS[request.status]
                                                        .variant
                                                }
                                            >
                                                {STATUS[request.status].label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {!closed ? (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Anfrage für ${request.name} ${request.status === 'done' ? 'wieder öffnen' : 'als erledigt markieren'}`}
                                                    onClick={() =>
                                                        toggle(
                                                            request,
                                                            request.status !==
                                                                'done',
                                                        )
                                                    }
                                                >
                                                    {request.status === 'done'
                                                        ? 'Wieder öffnen'
                                                        : 'Erledigt'}
                                                </Button>
                                            ) : null}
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
