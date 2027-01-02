/**
 * Erneute Bestätigung über der Seite (#584): Verlangt der Server beim Speichern den zweiten Faktor bzw. einen neuen Code,
 * antwortet er mit 423 und diesen Angaben. Die Seite bleibt mit allen Eingaben stehen, `StepUpDialog` fragt den Code ab.
 * Eingaben werden nirgends zwischengespeichert, und die Aktion wird nicht automatisch nachgeholt (KONZEPT-ADMIN AD8).
 */
export type StepUpRequest = {
    /** `code`: Authenticator-App; `ident`: bei EduKSX-Ident in einem neuen Tab; `mail`: Code per E-Mail (Rückseite);
     * `office`: Code der Sekundarschule am Telefon (Rückseite ohne Konto, #1044) */
    step_up: 'code' | 'ident' | 'mail' | 'office';
    /** Prüfadresse (POST) bzw. bei `ident` die Seite für den neuen Tab */
    url: string;
    /** nur `mail`: Code anfordern (POST) */
    send_url?: string;
    /** nur in der Seite gesetzt: Abruf ohne Änderung, den die Seite nach der Bestätigung selbst fortsetzt (#1029) */
    reading?: string;
};

type Listener = (
    request: StepUpRequest,
    done: (confirmed: boolean) => void,
) => void;

let listener: Listener | null = null;
let open: Promise<boolean> | null = null;

/** Nur für `StepUpDialog`: nimmt die Anfragen entgegen. */
export function onStepUp(next: Listener): () => void {
    listener = next;

    return () => {
        listener = null;
    };
}

export function isStepUpRequest(data: unknown): data is StepUpRequest {
    if (typeof data !== 'object' || data === null) {
        return false;
    }
    const { step_up: kind, url } = data as Record<string, unknown>;

    // nur eigene Pfade: `url` wird aufgerufen und bei `ident` verlinkt
    return (
        (kind === 'code' ||
            kind === 'ident' ||
            kind === 'mail' ||
            kind === 'office') &&
        typeof url === 'string' &&
        /^\/(?!\/)/.test(url)
    );
}

/** Fenster öffnen; `true` nach der Bestätigung, `false` beim Abbrechen. Ein schon offenes Fenster gilt mit. */
export function requestStepUp(request: StepUpRequest): Promise<boolean> {
    if (open !== null) {
        return open;
    }
    const show = listener;
    if (show === null) {
        return Promise.resolve(false);
    }
    open = new Promise<boolean>((resolve) => {
        show(request, (confirmed) => {
            open = null;
            resolve(confirmed);
        });
    });

    return open;
}

/** Gilt die Bestätigung noch? Sonst die Angaben für das Fenster; `null`: nicht feststellbar (abgemeldet, kein Netz). */
export async function stepUpStatus(): Promise<'fresh' | StepUpRequest | null> {
    try {
        const response = await fetch('/bestaetigen/stand', {
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'error',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (response.status === 204) {
            return 'fresh';
        }
        const data: unknown =
            response.status === 423 ? await response.json() : null;

        return isStepUpRequest(data) ? data : null;
    } catch {
        return null;
    }
}

/**
 * Stand abfragen und nur wenn nötig das Fenster öffnen. `fresh`: gilt schon, `confirmed`: eben bestätigt, `cancelled`:
 * abgebrochen, `unknown`: nicht feststellbar.
 */
export async function ensureStepUp(): Promise<
    'fresh' | 'confirmed' | 'cancelled' | 'unknown'
> {
    const status = await stepUpStatus();
    if (status === null) {
        return 'unknown';
    }
    if (status === 'fresh') {
        return 'fresh';
    }

    return (await requestStepUp(status)) ? 'confirmed' : 'cancelled';
}
