/**
 * POST mit JSON-Antwort für Schritte ausserhalb von Inertia (z. B. Escola-Sammellauf, #116): gleiche Herkunft,
 * CSRF-Schutz über das Cookie XSRF-TOKEN (Laravel), Antwort nie aus dem Zwischenspeicher.
 */
export type JsonResult<T> = {
    status: number;
    ok: boolean;
    data: T | null;
};

function xsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : '';
}

export async function postJson<T>(
    url: string,
    body: Record<string, unknown> = {},
): Promise<JsonResult<T>> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });
    let data: T | null = null;
    try {
        data = (await response.json()) as T;
    } catch {
        data = null;
    }

    return { status: response.status, ok: response.ok, data };
}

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
