/**
 * Trennstellen für lange Namen von Schulhäusern (#859): «Sekundarschulhaus» trennt sich an den Wortfugen mit Trennstrich, auch wenn
 * der Browser kein deutsches Wörterbuch hat. Unsichtbar, solange der Name auf die Zeile passt. Nur zur Anzeige, nie in Feldern.
 */
export const softHyphens = (name: string): string =>
    name
        .replace(/(sekundar|primar|ober|real|berufs)(schul)/giu, '$1\u00AD$2')
        .replace(
            /(schul)(haus|anlage|zentrum|gemeinde|strasse)/giu,
            '$1\u00AD$2',
        );
