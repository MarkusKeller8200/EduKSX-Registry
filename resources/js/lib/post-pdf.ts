/**
 * POST mit PDF als Antwort (z. B. Brief des Elternzugangs mit neuem Code, #224): Der Code entsteht beim Erzeugen und
 * wird nicht gespeichert, darum kein GET-Link. Gleiche Herkunft, CSRF-Schutz über das Cookie XSRF-TOKEN, Antwort nie
 * aus dem Zwischenspeicher. Das PDF wird im Browser als Datei gespeichert; Fehler kommen als JSON (422).
 */
export type PdfResult = {
    ok: boolean;
    message: string | null;
    /** 0 ohne Antwort */
    status: number;
    /** Antwort als JSON bei einem Fehler, z. B. die Angaben zur erneuten Bestätigung */
    data?: unknown;
};

function xsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : '';
}

export async function postPdf(
    url: string,
    body: Record<string, unknown>,
    filename: string,
): Promise<PdfResult> {
    return postFile(url, body, 'application/pdf', filename);
}

/** Hinweis zur Datei aus dem Kopf der Antwort (URL-kodiert), z. B. was darin fehlt. */
const decoded = (header: string | null): string | null => {
    try {
        return header === null ? null : decodeURIComponent(header);
    } catch {
        return null;
    }
};

/** Wie `postPdf` für andere Dateiarten; ohne `filename` gilt der Name aus der Antwort. */
export async function postFile(
    url: string,
    body: Record<string, unknown>,
    type: string,
    filename?: string,
): Promise<PdfResult> {
    let response: Response;
    try {
        response = await fetch(url, {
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
    } catch {
        return { ok: false, message: null, status: 0 };
    }
    if (
        !response.ok ||
        !(response.headers.get('Content-Type') ?? '').includes(type)
    ) {
        let message: string | null = null;
        let json: unknown;
        try {
            json = await response.json();
            const data = json as {
                message?: string;
                errors?: Record<string, string[]>;
            };
            message =
                Object.values(data.errors ?? {})[0]?.[0] ??
                data.message ??
                null;
        } catch {
            message = null;
        }

        return { ok: false, message, status: response.status, data: json };
    }
    const blob = await response.blob();
    const href = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = href;
    link.download =
        filename ??
        /filename="([^"]+)"/.exec(
            response.headers.get('Content-Disposition') ?? '',
        )?.[1] ??
        '';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(href), 60_000);

    return {
        ok: true,
        message: decoded(response.headers.get('X-Message')),
        status: response.status,
    };
}

/** PDF zum Anzeigen holen, mit `body` (JSON) als POST. Gibt bei einem Fehler die Meldung zurück oder null. */
export async function fetchPdf(
    url: string,
    body: string | null,
    signal?: AbortSignal,
): Promise<Blob | string | null> {
    try {
        const response = await fetch(url, {
            method: body === null ? 'GET' : 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            signal: signal ?? null,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(body === null
                    ? {}
                    : {
                          'Content-Type': 'application/json',
                          'X-XSRF-TOKEN': xsrfToken(),
                      }),
            },
            body,
        });
        if (response.ok) {
            return await response.blob();
        }
        const data = (await response.json()) as {
            message?: string;
            errors?: Record<string, string[]>;
        };

        return Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? null;
    } catch {
        return null;
    }
}
