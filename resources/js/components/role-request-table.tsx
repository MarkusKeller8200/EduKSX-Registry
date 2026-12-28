import { router } from '@inertiajs/react';
import {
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
import { REQUEST_STATUS, type RoleRequestRow } from '@/types/accounts';
import { formatDate } from '@/types/shared';

/**
 * Anträge auf sensible Rollen (U32): bestätigen nur eine zweite Person (nicht antragstellend, nicht Zielperson),
 * ablehnen bzw. zurückziehen auch die antragstellende Person. Die Regeln prüft der Server.
 */
export default function RoleRequestTable({
    caption,
    requests,
    showTarget = true,
}: {
    caption: string;
    requests: RoleRequestRow[];
    showTarget?: boolean;
}) {
    const columns = showTarget ? 7 : 6;

    return (
        <Table scrollLabel={caption}>
            <TableCaption>{caption}</TableCaption>
            <TableHeader>
                <TableRow>
                    {showTarget ? <TableHead>Konto</TableHead> : null}
                    <TableHead>Rolle</TableHead>
                    <TableHead>Auftrag</TableHead>
                    <TableHead>Beantragt von</TableHead>
                    <TableHead>Gültig bis</TableHead>
                    <TableHead>Stand</TableHead>
                    <TableHead>Aktion</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {requests.length === 0 ? (
                    <TableEmpty colSpan={columns}>Keine Anträge.</TableEmpty>
                ) : (
                    requests.map((request) => (
                        <TableRow key={request.id}>
                            {showTarget ? (
                                <TableCell>{request.target_name}</TableCell>
                            ) : null}
                            <TableCell>{request.role_label}</TableCell>
                            <TableCell>{request.mandate_reference}</TableCell>
                            <TableCell>{request.requester_name}</TableCell>
                            <TableCell>
                                {formatDate(request.expires_at)}
                            </TableCell>
                            <TableCell>
                                {REQUEST_STATUS[request.status]}
                            </TableCell>
                            <TableCell>
                                <div className="flex flex-wrap gap-2">
                                    {request.can_approve ? (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    `/admin/rollenantraege/${request.id}/bestaetigen`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Bestätigen
                                        </Button>
                                    ) : null}
                                    {request.approve_blocked ? (
                                        <p className="max-w-xs text-sm text-muted-foreground">
                                            {request.approve_blocked} Eine
                                            andere Person mit diesem Recht kann
                                            den Antrag bestätigen.
                                        </p>
                                    ) : null}
                                    {request.can_reject ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    `/admin/rollenantraege/${request.id}/ablehnen`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Ablehnen
                                        </Button>
                                    ) : null}
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
