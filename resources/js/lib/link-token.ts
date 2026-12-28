/**
 * Token aus dem persönlichen Link einer E-Mail (`#t=registry_…`, Auflagen 4, 734, 2219). `app.tsx` nimmt es aus der Adresse, bevor Inertia
 * startet: Inertia merkt sich sonst die ganze Adresse und schreibt das Token danach wieder in Adresszeile und Verlauf.
 */
let token: string | null = null;

export function takeLinkToken(): void {
    const value = new URLSearchParams(window.location.hash.slice(1)).get('t');
    if (value?.startsWith('registry_')) {
        token = value;
        window.history.replaceState(
            null,
            '',
            window.location.pathname + window.location.search,
        );
    }
}

export const linkToken = (): string | null => token;

/** Nach dem Lesen vergessen: Die Seite braucht es höchstens selbst noch. */
export function forgetLinkToken(): void {
    token = null;
}
