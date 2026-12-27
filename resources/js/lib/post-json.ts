/**
 * POST bzw. PUT mit JSON-Antwort für Schritte ausserhalb von Inertia (z. B. Escola-Sammellauf, #116): gleiche Herkunft,
 * CSRF-Schutz über das Cookie XSRF-TOKEN (Laravel), Antwort nie aus dem Zwischenspeicher.
 */
export type JsonResult<T> = {
    status: number;
    ok: boolean;
    data: T | null;
    /** Wartezeit nach zu vielen Anfragen (429), in Sekunden */
    retryAfter: number | null;
};

function xsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : '';
}

async function sendJson<T>(
    method: 'POST' | 'PUT',
    url: string,
    body: Record<string, unknown> | FormData,
): Promise<JsonResult<T>> {
    const form = body instanceof FormData;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            // bei Dateien setzt der Browser den Typ mit der Trennmarke
            ...(form ? {} : { 'Content-Type': 'application/json' }),
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: form ? body : JSON.stringify(body),
    });
    let data: T | null = null;
    try {
        data = (await response.json()) as T;
    } catch {
        data = null;
    }

    const wait = Number(response.headers.get('Retry-After'));

    return {
        status: response.status,
        ok: response.ok,
        data,
        retryAfter: wait > 0 ? wait : null,
    };
}

export const postJson = <T>(
    url: string,
    body: Record<string, unknown> | FormData = {},
): Promise<JsonResult<T>> => sendJson<T>('POST', url, body);

export const putJson = <T>(
    url: string,
    body: Record<string, unknown>,
): Promise<JsonResult<T>> => sendJson<T>('PUT', url, body);

/** GET mit JSON-Antwort, z. B. Einzelheiten beim Öffnen einer Detailansicht; nie aus dem Zwischenspeicher. */
export async function getJson<T>(url: string): Promise<T | null> {
    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        return response.ok ? ((await response.json()) as T) : null;
    } catch {
        return null;
    }
}
