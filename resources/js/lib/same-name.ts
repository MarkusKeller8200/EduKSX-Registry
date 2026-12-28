const words = (name: string): string[] =>
    name
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLocaleLowerCase('de-CH')
        .replace(/ß/g, 'ss')
        .split(/[^\p{L}]+/u)
        .filter(Boolean);

/**
 * Passt ein eingetippter Name zur erwarteten Person (#857)? Reihenfolge, Gross- und Kleinschreibung und Akzente zählen nicht; ein
 * Teil des Namens oder eine Initiale genügt. Nur für einen Hinweis, nie als Sperre. Ohne erfassten Namen gibt es nichts zu vergleichen.
 */
export function sameName(typed: string, expected: string): boolean {
    const known = words(expected);

    const given = words(typed);

    return (
        known.length === 0 ||
        (given.length > 0 &&
            given.every((word) =>
                known.some(
                    (part) =>
                        part === word ||
                        (word.length === 1 && part[0] === word),
                ),
            ))
    );
}
