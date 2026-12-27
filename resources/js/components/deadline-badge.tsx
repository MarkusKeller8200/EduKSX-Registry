import { Badge } from '@eduksx/ui';
import { Clock } from '@eduksx/ui/lucide';

/** Kennzeichnet eine Frist im Terminplan auch als Text, nicht nur mit Farbe. */
export function DeadlineBadge() {
    return (
        <Badge variant="warning">
            <Clock className="size-3" aria-hidden />
            Frist
        </Badge>
    );
}
