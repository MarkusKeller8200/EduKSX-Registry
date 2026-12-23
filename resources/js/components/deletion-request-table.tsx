import { router } from '@inertiajs/react';
import {
    AlertDialog,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import type { DeletionRequestRow } from '@/types/accounts';
import { formatDate } from '@/types/shared';

/** Anträge auf Löschung geschützter Konten (#436): bestätigen nur eine zweite Person; die Regeln prüft der Server. */
export default function DeletionRequestTable({
    requests,
}: {
    requests: DeletionRequestRow[];
}) {
    const [confirm, setConfirm] = useState<DeletionRequestRow | null>(null);
    const send = (request: DeletionRequestRow, step: string) =>
        router.post(
            `/admin/rollenantraege/loeschung/${request.id}/${step}`,
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Table scrollLabel="Anträge auf Löschung">
                <TableCaption>Offene Anträge auf Löschung</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Konto</TableHead>
                        <TableHead>Rolle</TableHead>
                        <TableHead>Geschäft</TableHead>
                        <TableHead>Beantragt von</TableHead>
                        <TableHead>Gültig bis</TableHead>
                        <TableHead>Aktion</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {requests.map((request) => (
                        <TableRow key={request.id}>
                            <TableHead scope="row">
                                {request.name}
                                {request.learner ? (
                                    <span className="block text-sm font-normal text-muted-foreground">
                                        Konto einer lernenden Person, ohne
                                        Wartezeit
                                    </span>
                                ) : null}
                            </TableHead>
                            <TableCell>{request.role_label}</TableCell>
                            <TableCell>{request.reference}</TableCell>
                            <TableCell>{request.requester_name}</TableCell>
                            <TableCell>
                                {formatDate(request.expires_at)}
                            </TableCell>
                            <TableCell>
                                <div className="flex flex-wrap gap-2">
                                    {request.can_confirm ? (
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            aria-label={`Löschung von ${request.name} bestätigen`}
                                            onClick={() => setConfirm(request)}
                                        >
                                            Löschung bestätigen
                                        </Button>
                                    ) : (
                                        <span className="text-sm text-muted-foreground">
                                            {request.block_reason}
                                        </span>
                                    )}
                                    {request.can_reject ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={`Löschung von ${request.name} ${request.is_own ? 'zurückziehen' : 'ablehnen'}`}
                                            onClick={() =>
                                                send(request, 'ablehnen')
                                            }
                                        >
                                            {request.is_own
                                                ? 'Zurückziehen'
                                                : 'Ablehnen'}
                                        </Button>
                                    ) : null}
                                </div>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
            <AlertDialog
                open={confirm !== null}
                onOpenChange={(value) => (value ? null : setConfirm(null))}
                title="Konto endgültig löschen?"
                description={`Das Konto von ${confirm?.name ?? ''} wird gelöscht. Das lässt sich nicht rückgängig machen.${confirm?.learner ? ' Beantragt als Konto einer lernenden Person; bitte vorher prüfen, dass das zutrifft.' : ''}${confirm?.last_org_admin ? ' Es ist das letzte mit der Verwaltung der Zuweisungen für das Sicherheitsprotokoll. Bitte vorher eine andere Person dafür bestimmen.' : ''}`}
                confirmLabel="Endgültig löschen"
                tone="destructive"
                onConfirm={() => {
                    if (confirm) {
                        send(confirm, 'bestaetigen');
                    }
                    setConfirm(null);
                }}
            />
        </>
    );
}
