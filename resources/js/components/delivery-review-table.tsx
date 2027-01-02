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
import type { DeliveryReviewRow } from '@/types/accounts';
import { formatDate } from '@/types/shared';

const STATUS: Record<DeliveryReviewRow['status'], string> = {
    pending: 'offen',
    approved: 'freigegeben',
    rejected: 'abgelehnt',
    expired: 'verfallen',
    ended: 'beendet',
};

/**
 * Freigaben geschützter Angaben (#1031): mit `base` bestätigen oder ablehnen (Rollenanträge), mit `onEnd` zurückziehen oder beenden
 * (Schulgemeinde). Die Regeln prüft der Server.
 */
export default function DeliveryReviewTable({
    caption,
    reviews,
    base,
    onEnd,
}: {
    caption: string;
    reviews: DeliveryReviewRow[];
    base?: string;
    onEnd?: (review: DeliveryReviewRow) => void;
}) {
    const send = (review: DeliveryReviewRow, step: string) =>
        router.post(
            `${base}/${review.id}/${step}`,
            {},
            { preserveScroll: true },
        );

    return (
        <Table scrollLabel={caption}>
            <TableCaption>{caption}</TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Konto</TableHead>
                    <TableHead>Lieferung</TableHead>
                    <TableHead>Angaben</TableHead>
                    <TableHead>Geschäft</TableHead>
                    <TableHead>Beantragt von</TableHead>
                    <TableHead>Stand</TableHead>
                    <TableHead>Aktion</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {reviews.length === 0 ? (
                    <TableEmpty colSpan={7}>Keine Freigaben.</TableEmpty>
                ) : (
                    reviews.map((review) => (
                        <TableRow key={review.id}>
                            <TableHead scope="row">{review.name}</TableHead>
                            <TableCell>
                                {review.municipality
                                    ? `${review.municipality}, ${review.round}`
                                    : review.round}
                            </TableCell>
                            <TableCell>
                                <ul>
                                    {review.groups.map((group) => (
                                        <li key={group}>{group}</li>
                                    ))}
                                </ul>
                            </TableCell>
                            <TableCell>{review.reference}</TableCell>
                            <TableCell>{review.requester_name}</TableCell>
                            <TableCell>
                                {STATUS[review.status]}
                                {review.status === 'pending'
                                    ? `, bis ${formatDate(review.expires_at)}`
                                    : null}
                            </TableCell>
                            <TableCell>
                                <div className="flex flex-wrap gap-2">
                                    {base && review.can_approve ? (
                                        <Button
                                            size="sm"
                                            aria-label={`Freigabe für ${review.name} bestätigen`}
                                            onClick={() =>
                                                send(review, 'bestaetigen')
                                            }
                                        >
                                            Bestätigen
                                        </Button>
                                    ) : null}
                                    {base && review.approve_blocked ? (
                                        <p className="max-w-xs text-sm text-muted-foreground">
                                            {review.approve_blocked}
                                        </p>
                                    ) : null}
                                    {base && review.can_reject ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={`Freigabe für ${review.name} ablehnen`}
                                            onClick={() =>
                                                send(review, 'ablehnen')
                                            }
                                        >
                                            Ablehnen
                                        </Button>
                                    ) : null}
                                    {onEnd &&
                                    (review.can_end || review.can_reject) ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={`${review.can_end ? 'Freigabe beenden' : 'Antrag zurückziehen'}: ${review.name}`}
                                            onClick={() => onEnd(review)}
                                        >
                                            {review.can_end
                                                ? 'Beenden …'
                                                : 'Zurückziehen …'}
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
