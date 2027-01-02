import { useCallback, useEffect, useRef, useState } from 'react';
import { postFile } from '@/lib/post-pdf';
import { postJson } from '@/lib/post-json';
import { isStepUpRequest, requestStepUp } from '@/lib/step-up';

/** Zeile: ein Feld je Spalte; Spalten und Bezeichnungen kommen vom Server (StudentTable, StaffTable) */
export type PersonRow = { id: string } & Record<string, string | number | null>;

export type PersonColumn = {
    key: string;
    label: string;
    type: 'text' | 'date' | 'number';
    /** in der Vorgabe sichtbar */
    main: boolean;
};

export type PersonTable = { columns: PersonColumn[]; rows: PersonRow[] };

const XLSX =
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

const FAILED = 'Das hat nicht geklappt. Bitte versuchen Sie es nochmals.';

const problem = (status: number): string =>
    status === 429
        ? 'Zu viele Anfragen. Bitte in einer Minute nochmals.'
        : status === 401 || status === 419
          ? 'Die Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und melden Sie sich wieder an.'
          : status === 404
            ? 'Diese Liste ist nicht mehr verfügbar. Bitte laden Sie die Seite neu.'
            : status === 403
              ? 'Dafür fehlt Ihnen die Berechtigung.'
              : FAILED;

/** Liste beim Öffnen laden; ein Wechsel der Adresse (Einschulung) verwirft die alte. */
export function usePersonTable(url: string) {
    const [state, setState] = useState<{
        url: string;
        table: PersonTable | null;
        error: string | null;
    } | null>(null);
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
        let stale = false;
        postJson<PersonTable>(url)
            .then(({ ok, status, data }) => {
                if (!stale) {
                    setState(
                        ok && data !== null
                            ? { url, table: data, error: null }
                            : { url, table: null, error: problem(status) },
                    );
                }
            })
            .catch(() => {
                if (!stale) {
                    setState({ url, table: null, error: FAILED });
                }
            });

        return () => {
            stale = true;
        };
    }, [url, attempt]);
    const current = state?.url === url ? state : null;

    return {
        table: current?.table ?? null,
        error: current?.error ?? null,
        loading: current === null,
        retry: () => {
            setState(null);
            setAttempt((n) => n + 1);
        },
    };
}

type Answer<T> = { ok: boolean; status: number; data: T | null };

/**
 * Abruf mit neuer Bestätigung: Der Server fragt jedes Mal nach dem zweiten Faktor (423). Nach der Bestätigung holt die Seite
 * selbst ab, weil dabei nichts geändert wird. `null`: abgebrochen.
 */
async function confirmed<T>(
    send: () => Promise<Answer<T>>,
    description: string,
): Promise<Answer<T> | null> {
    const first = await send();
    if (first.status !== 423 || !isStepUpRequest(first.data)) {
        return first;
    }
    if (!(await requestStepUp({ ...first.data, reading: description }))) {
        return null;
    }
    const second = await send();

    // bei EduKSX-Ident «Ich habe bestätigt» gewählt, ohne es getan zu haben
    return second.status === 423
        ? { ok: false, status: 423, data: null }
        : second;
}

const NOT_CONFIRMED =
    'Die Bestätigung ist nicht angekommen. Bitte versuchen Sie es nochmals.';

/** So lange bleiben geschützte Angaben sichtbar */
const VISIBLE_MS = 10 * 60 * 1000;

/**
 * Geschützte Angaben nur im Arbeitsspeicher der Seite: weg nach zehn Minuten (nach Uhrzeit), beim Ausblenden, beim Wechsel von
 * Einschulung oder Register und beim Verlassen der Seite.
 */
export function useProtectedTable(
    url: string,
    what = 'AHV-Nummer und besondere Angaben wie Allergien oder Konfession sind besonders schützenswert.',
) {
    const [state, setState] = useState<{
        url: string;
        table: PersonTable;
        until: number;
    } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const wanted = useRef(url);
    const hide = useCallback(() => setState(null), []);

    useEffect(() => {
        wanted.current = url;

        return () => {
            wanted.current = '';
            setState(null);
        };
    }, [url]);
    useEffect(() => {
        if (state === null) {
            return;
        }
        const check = () => {
            if (Date.now() >= state.until) {
                hide();
            }
        };
        const timer = window.setInterval(check, 5000);
        // auch aus dem Seiten-Cache des Browsers kommt nichts zurück
        window.addEventListener('pagehide', hide);
        document.addEventListener('visibilitychange', check);

        return () => {
            window.clearInterval(timer);
            window.removeEventListener('pagehide', hide);
            document.removeEventListener('visibilitychange', check);
        };
    }, [state, hide]);

    const show = async () => {
        setBusy(true);
        setError(null);
        try {
            const answer = await confirmed(
                () => postJson<PersonTable>(url),
                `${what} Jeder Abruf wird protokolliert.`,
            );
            if (answer?.ok && answer.data !== null) {
                if (wanted.current === url) {
                    setState({
                        url,
                        table: answer.data,
                        until: Date.now() + VISIBLE_MS,
                    });
                }
            } else if (answer !== null) {
                setError(
                    answer.status === 423
                        ? NOT_CONFIRMED
                        : problem(answer.status),
                );
            }
        } catch {
            setError(FAILED);
        }
        setBusy(false);
    };

    return {
        table: state?.url === url ? state.table : null,
        error,
        busy,
        show,
        hide,
    };
}

/** Excel-Datei holen und speichern; Meldung bei einem Fehler, `true` nach dem Speichern, `null` beim Abbrechen. */
export async function exportPersons(
    url: string,
    body: Record<string, boolean | string[]>,
): Promise<true | string | null> {
    const send = async (): Promise<Answer<unknown>> => {
        const result = await postFile(url, body, XLSX);

        return {
            ok: result.ok,
            status: result.status,
            data: result.data ?? { message: result.message },
        };
    };
    const answer = await confirmed(
        send,
        'Die Datei enthält Personendaten. Jeder Export wird protokolliert.',
    );
    if (answer === null) {
        return null;
    }

    return (
        answer.ok ||
        (answer.status === 423 ? NOT_CONFIRMED : problem(answer.status))
    );
}
