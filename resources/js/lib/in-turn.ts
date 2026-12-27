let last: Promise<unknown> = Promise.resolve();

/**
 * Anfragen des Dokumenteneingangs nacheinander: Beide Register teilen sich die Sitzung, und ein zweiter Besuch von Inertia
 * bräche den laufenden ab. So geht keine Prüfung verloren, wenn während eines Stapels einzelne Blätter erfasst werden.
 */
export function inTurn<T>(job: () => Promise<T>): Promise<T> {
    const next = last.then(job, job);
    last = next.catch(() => undefined);

    return next;
}
