import { Alert } from '@eduksx/ui';
import { formatDate } from '@/types/shared';
import type { RoundStatistics } from '@/types/statistics';

/** Hinweis, dass die Zahlen vor der Löschung der Kinder festgehalten wurden (#615). */
export function ArchivedNotice({
    statistics,
}: {
    statistics: RoundStatistics;
}) {
    return statistics.archived_on ? (
        <Alert variant="info">
            Die Zahlen wurden am {formatDate(statistics.archived_on)}{' '}
            festgehalten. Danach werden die Daten der Kinder gelöscht; die
            Zahlen bleiben und ändern sich nicht mehr.
            {statistics.missing?.length
                ? ` Nicht mehr zu ermitteln: ${statistics.missing.join(', ')}.`
                : null}
        </Alert>
    ) : null;
}
