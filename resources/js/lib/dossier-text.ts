/** Kontaktangaben, die der Server dieser Rolle nicht liefert (#999, Auflage 2520) */
export const CONTACTS_HIDDEN = 'geschützt, sichtbar für die Schulverwaltung';

export const CONTACTS_HIDDEN_SHEET =
    'Das Blatt zeigt geschützte Kontaktangaben. Öffnen kann es die Schulverwaltung.';

export const CONTACTS_HIDDEN_DATA_SHEET =
    'Das Blatt «Personaldaten» zeigt geschützte Kontaktangaben. Öffnen kann es die Schulverwaltung.';

/** Briefe mit geschützten Kontaktangaben (#1012, Auflage 2523) */
export const CONTACTS_HIDDEN_LETTER =
    'Die Kontaktangaben sind geschützt. Den Brief erstellt die Administration.';

const plain = (name: string) =>
    name
        .normalize('NFC')
        .trim()
        .replace(/\s+/g, ' ')
        .toLocaleLowerCase('de-CH');

/** Eingegebener Nachname gleich wie der erfasste? Gross- und Kleinschreibung und doppelte Leerzeichen zählen nicht. */
export const sameName = (typed: string, name: string): boolean =>
    plain(typed) !== '' && plain(typed) === plain(name);

/** Anfangsbuchstaben für die runde Marke, z. B. «LM» */
export const initials = (
    given: string | null | undefined,
    family: string | null | undefined,
): string =>
    [given, family]
        .map((part) => (part ?? '').trim().slice(0, 1))
        .join('')
        .toLocaleUpperCase('de-CH');
