/** AHV-Nummer beim Tippen gliedern: 756.1234.5678.97 */
export function formatNumber(text: string): string {
    const digits = text.replace(/\D/g, '').slice(0, 13);

    return [
        digits.slice(0, 3),
        digits.slice(3, 7),
        digits.slice(7, 11),
        digits.slice(11),
    ]
        .filter((part) => part !== '')
        .join('.');
}

/** Stand der Eingabe; die Prüfziffer folgt EAN-13. Verbindlich prüft der Server (SocialSecurityNumber im Core). */
export function numberState(
    text: string,
): 'incomplete' | 'country' | 'check_digit' | 'valid' {
    const digits = text.replace(/\D/g, '');
    if (digits.length >= 3 && !digits.startsWith('756')) {
        return 'country';
    }
    if (digits.length < 13) {
        return 'incomplete';
    }
    const sum = Array.from(digits.slice(0, 12)).reduce(
        (total, digit, index) => total + Number(digit) * (index % 2 ? 3 : 1),
        0,
    );

    return (10 - (sum % 10)) % 10 === Number(digits[12])
        ? 'valid'
        : 'check_digit';
}
