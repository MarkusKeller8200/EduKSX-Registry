import { router } from '@inertiajs/react';
import { MailProblem } from '@eduksx/ui';
import { createCoreMailClient } from '@eduksx/ui/core';
import type { MailClient, MailConnectionInput } from '@eduksx/ui';
import { ensureStepUp } from '@/lib/step-up';

/** Bestätigungsseite der Administration (frischer zweiter Faktor, Auflage 85). */
export const STEP_UP_PATH = '/admin/bestaetigen';

/**
 * Pfad ohne Schrägstrich am Ende (Abfrage bleibt). `createCoreMailClient` ruft Übersicht und Anlegen als `…/` auf;
 * Apache (public/.htaccess) leitet solche Pfade mit 301 um, und aus POST würde dabei GET – das Anlegen scheiterte
 * ohne Meldung. Ohne Regex (CodeQL: polynomielle Laufzeit).
 */
export function withoutTrailingSlash(url: string): string {
    const cut = [url.indexOf('?'), url.indexOf('#')]
        .filter((i) => i >= 0)
        .reduce((a, b) => Math.min(a, b), url.length);
    let path = url.slice(0, cut);
    while (path.length > 1 && path.endsWith('/')) {
        path = path.slice(0, -1);
    }

    return path + url.slice(cut);
}

/** `fetch` für `createCoreMailClient`: Zeichenketten-URLs ohne Schrägstrich am Pfadende. */
export const registryMailFetch: typeof fetch = (input, init) =>
    fetch(
        typeof input === 'string' ? withoutTrailingSlash(input) : input,
        init,
    );

export type RegistryMailClientOptions = {
    /** 423 (zweiter Faktor nicht frisch): Fenster über der Seite, Rückfall Bestätigungsseite */
    stepUp?: () => void;
    /** 401/419: Seite neu laden */
    reload?: () => void;
    /** nach jeder erfolgreichen Änderung (anlegen, ändern, löschen, Standard, aktiv, Testmail) */
    onChanged?: () => void;
    /** innerer Client (Tests); Vorgabe `createCoreMailClient` mit `registryMailFetch` */
    inner?: MailClient;
};

/**
 * Client für die Verbindungen des E-Mail-Versands (#107, #108): `createCoreMailClient` von `@eduksx/ui` gegen die
 * Endpunkte von registry (`admin.mail.*`), mit eigenem `fetch` ohne Schrägstrich am Pfadende, dazu die Antworten der
 * Middleware von registry:
 *
 * - 423 (zweiter Faktor nicht frisch): Bestätigung im Fenster über der Seite, die Eingaben im Dialog bleiben stehen
 *   (#584); danach wiederholt die Person die Aktion (nichts wird automatisch nachgeholt).
 * - 401 (abgemeldet) und 419 (Sitzung bzw. CSRF-Token abgelaufen): Seite neu laden, damit die Anmeldung greift.
 * - Nach jeder erfolgreichen Änderung `onChanged` (die Seite lädt dann ihre Angaben nach, z. B. die Absendersperre).
 *
 * Der Fehler wird trotzdem weitergegeben, damit die Komponente eine Meldung zeigt.
 */
export function createRegistryMailClient(
    endpoint: string,
    options: RegistryMailClientOptions = {},
): MailClient {
    const stepUp =
        options.stepUp ??
        (() =>
            void ensureStepUp().then((result) => {
                if (result === 'unknown') {
                    router.visit(STEP_UP_PATH);
                }
            }));
    const reload = options.reload ?? (() => window.location.reload());
    const onChanged = options.onChanged ?? (() => undefined);
    const inner =
        options.inner ??
        createCoreMailClient(endpoint, { fetch: registryMailFetch });

    function guard<A extends unknown[], R>(
        call: (...args: A) => Promise<R>,
        changes = true,
    ): (...args: A) => Promise<R> {
        return async (...args: A) => {
            try {
                const result = await call(...args);
                if (changes) {
                    onChanged();
                }

                return result;
            } catch (error) {
                if (error instanceof MailProblem) {
                    if (error.status === 423) {
                        stepUp();
                        throw new MailProblem(
                            423,
                            'Bitte die Aktion mit dem Code aus der Authenticator-App bestätigen und danach wiederholen.',
                            'step_up',
                        );
                    }
                    if (error.status === 401 || error.status === 419) {
                        reload();
                    }
                }
                throw error;
            }
        };
    }

    return {
        overview: guard(() => inner.overview(), false),
        create: guard((input: MailConnectionInput) => inner.create(input)),
        update: guard((id: string, input: MailConnectionInput) =>
            inner.update(id, input),
        ),
        remove: guard((id: string) => inner.remove(id)),
        makeDefault: guard((id: string) => inner.makeDefault(id)),
        setActive: guard((id: string, active: boolean) =>
            inner.setActive(id, active),
        ),
        test: guard((id: string, to: string) => inner.test(id, to)),
    };
}
