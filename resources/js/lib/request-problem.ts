export type RequestProblem = { title: string; text: string };

/** «in 40 Sekunden», «in 5 Minuten» oder «später» */
export function waitText(seconds: number | null): string {
    if (seconds === null) {
        return 'später';
    }
    if (seconds <= 90) {
        return `in ${seconds === 1 ? '1 Sekunde' : `${seconds} Sekunden`}`;
    }
    const minutes = Math.ceil(seconds / 60);

    return minutes <= 90
        ? `in ${minutes} Minuten`
        : `in ${Math.ceil(minutes / 60)} Stunden`;
}

/** Text zu einer Ablehnung des Servers; null = andere Antwort */
export function requestProblem(
    status: number,
    retryAfter: number | null,
): RequestProblem | null {
    if (status === 429) {
        return {
            title: 'Zu viele Anfragen',
            text: `Zum Schutz des Zugangs ist die Anzahl Anfragen begrenzt. Ihre letzte Aktion wurde nicht ausgeführt. Bitte versuchen Sie es ${waitText(retryAfter)} nochmals.`,
        };
    }
    if (status === 403) {
        return {
            title: 'Keine Berechtigung',
            text: 'Mit Ihrem Zugang ist das nicht möglich. Es wurde nichts geändert. Wenn Sie den Zugriff brauchen, wenden Sie sich an die Sekundarschule.',
        };
    }

    return null;
}
