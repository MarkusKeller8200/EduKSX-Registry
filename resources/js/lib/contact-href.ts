/** Adresse für das E-Mail-Programm; Zeichen wie «?» können darin keine weiteren Felder setzen. */
export function mailHref(address: string): string {
    return `mailto:${encodeURIComponent(address).replace(/%40/g, '@')}`;
}

/** Nummer zum Wählen, «+41 (0)44 …» ohne die Null; null, wenn es keine einzelne Nummer ist (höchstens 15 Ziffern, E.164). */
export function phoneHref(phone: string): string | null {
    const number = phone
        .replace(/^([\s(]*(?:\+|00)[\d\s()./-]*?)\(0\)/, '$1')
        .replace(/[^\d+]/g, '');

    return /^\+?\d{3,15}$/.test(number) ? `tel:${number}` : null;
}
