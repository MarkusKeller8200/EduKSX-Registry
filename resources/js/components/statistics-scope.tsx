import { Alert } from '@eduksx/ui';

/** Schulleitung: welche Kinder die Zahlen enthalten (#439 H4) */
export function StatisticsScope({
    ownHouses,
    archiveHidden,
}: {
    ownHouses: boolean;
    archiveHidden: boolean;
}) {
    if (archiveHidden) {
        return (
            <Alert variant="info">
                Die Daten dieser Einschulung sind gelöscht. Die festgehaltenen
                Zahlen gelten für die ganze Schule, darum sieht sie nur die
                Verwaltung.
            </Alert>
        );
    }

    return ownHouses ? (
        <p className="text-sm text-muted-foreground">
            Die Zahlen enthalten nur Kinder Ihres Schulhauses und Kinder ohne
            Schulhaus.
        </p>
    ) : null;
}
