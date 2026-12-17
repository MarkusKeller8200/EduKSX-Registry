import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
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
} from '@eduksx/ui';
import { useState } from 'react';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import type { ParentAccessStatus } from '@/types/parent-access';
import { formatDate } from '@/types/shared';

type Access = ParentAccessStatus & {
    id: string;
    class_name: string;
    student: string;
    person: string;
    position: number;
    failed_attempts: number;
    revoked: boolean;
};

/** Rückfrage je Aktion; den Vermerk «kein Elternzugang» entfernt nur die Verwaltung (Auflage 755). */
const DIALOG: Record<
    'unlock' | 'revoke' | 'allow',
    {
        title: string;
        confirm: string;
        action: string;
        text: (person: string) => string;
    }
> = {
    unlock: {
        title: 'Zugang entsperren?',
        confirm: 'Entsperren',
        action: 'entsperren',
        text: (person) =>
            `${person} kann sich danach wieder mit Link und Code anmelden. Die Fehlversuche beginnen bei 0.`,
    },
    revoke: {
        title: 'Zugang widerrufen?',
        confirm: 'Widerrufen',
        action: 'widerrufen',
        text: (person) =>
            `Link und Code von ${person} gelten danach nicht mehr. Eine laufende Anmeldung endet sofort.`,
    },
    allow: {
        title: 'Vermerk entfernen?',
        confirm: 'Vermerk entfernen',
        action: 'vermerk-entfernen',
        text: (person) =>
            `${person} kann danach wieder einen Elternzugang erhalten. Bitte vorher klären, ob der Grund für den Vermerk weggefallen ist.`,
    },
};

/**
 * Elternzugänge einer Einschulung (#224 E1c, O7): Stand je Zugang; Entsperren und Entfernen des Vermerks
 * «kein Elternzugang» nur hier, Widerrufen auch hier. Recht
 * parent_access.write (Sekretariat, Administration), Aktionen verlangen einen frischen zweiten Faktor (Server). Keine
 * Adressen.
 */
export default function ParentAccesses({
    round,
    accesses,
}: {
    round: { id: string; name: string; status: string };
    accesses: Access[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [pending, setPending] = useState<{
        kind: 'unlock' | 'revoke' | 'allow';
        access: Access;
    } | null>(null);
    const locked = accesses.filter((a) => a.locked).length;

    return (
        <AdminLayout>
            <Head title={`Elternzugänge – ${round.name}`} />
            <PageBand
                title="Elternzugänge"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            {accesses.length === 1
                                ? '1 Zugang'
                                : `${accesses.length} Zugänge`}
                        </Badge>
                        {locked > 0 ? (
                            <Badge variant="warning">{`${locked} gesperrt`}</Badge>
                        ) : null}
                    </>
                }
            />
            {errors.parent_access ? (
                <Alert variant="destructive" announce>
                    {errors.parent_access}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Zugänge"
                panel={false}
                description={
                    <>
                        <p>
                            Zugänge der Eltern, die eine Klassenlehrperson
                            angelegt hat. Nach 10 falschen Codes ist ein Zugang
                            gesperrt; entsperren kann nur die Verwaltung.
                        </p>
                        <SectionNote>
                            Entsperren und Widerrufen verlangen eine frische
                            Bestätigung mit dem zweiten Faktor. Beim Abschluss
                            der Einschulung werden alle Zugänge gelöscht.
                        </SectionNote>
                    </>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Elternzugänge">
                        <TableCaption>{`Elternzugänge – ${round.name}`}</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Klasse</TableHead>
                                <TableHead scope="col">Kind</TableHead>
                                <TableHead scope="col">Person</TableHead>
                                <TableHead scope="col">Stand</TableHead>
                                <TableHead scope="col">
                                    Zuletzt angemeldet
                                </TableHead>
                                <TableHead scope="col">Aktionen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {accesses.length === 0 ? (
                                <TableEmpty colSpan={6}>
                                    Noch keine Elternzugänge.
                                </TableEmpty>
                            ) : (
                                accesses.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell>{a.class_name}</TableCell>
                                        <TableCell>{a.student}</TableCell>
                                        <TableCell>{a.person}</TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    a.locked
                                                        ? 'warning'
                                                        : 'secondary'
                                                }
                                            >
                                                {a.label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(a.last_used_on)}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                {a.locked ? (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`Zugang von ${a.person} entsperren`}
                                                        onClick={() =>
                                                            setPending({
                                                                kind: 'unlock',
                                                                access: a,
                                                            })
                                                        }
                                                    >
                                                        Entsperren
                                                    </Button>
                                                ) : null}
                                                {a.no_access ? (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`Vermerk «kein Elternzugang» für ${a.person} entfernen`}
                                                        onClick={() =>
                                                            setPending({
                                                                kind: 'allow',
                                                                access: a,
                                                            })
                                                        }
                                                    >
                                                        Vermerk entfernen
                                                    </Button>
                                                ) : null}
                                                {a.link_active || a.has_code ? (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`Zugang von ${a.person} widerrufen`}
                                                        onClick={() =>
                                                            setPending({
                                                                kind: 'revoke',
                                                                access: a,
                                                            })
                                                        }
                                                    >
                                                        Widerrufen
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => (open ? null : setPending(null))}
                title={pending ? DIALOG[pending.kind].title : ''}
                description={
                    pending
                        ? DIALOG[pending.kind].text(pending.access.person)
                        : ''
                }
                confirmLabel={pending ? DIALOG[pending.kind].confirm : ''}
                tone={pending?.kind === 'revoke' ? 'destructive' : 'default'}
                onConfirm={() => {
                    if (pending) {
                        router.post(
                            `/verwaltung/elternzugaenge/${pending.access.id}/${DIALOG[pending.kind].action}`,
                            {},
                            { preserveScroll: true },
                        );
                    }
                    setPending(null);
                }}
            />
        </AdminLayout>
    );
}
