import { router } from '@inertiajs/react';
import { createCoreMailClient, MailProblem } from '@eduksx/ui';
import type { MailClient, MailConnectionInput } from '@eduksx/ui';

/** Bestätigungsseite der Administration (frischer zweiter Faktor, Auflage 85). */
export const STEP_UP_PATH = '/admin/bestaetigen';

/**
 * Client für die Verbindungen des E-Mail-Versands (#107, #108): `createCoreMailClient` von `@eduksx/ui` gegen die
 * Endpunkte von registry (`admin.mail.*`), dazu die Antworten der Middleware von registry:
 *
 * - 423 (zweiter Faktor nicht frisch): zur Bestätigungsseite; danach führt sie zurück zu den Einstellungen und die
 *   Aktion wird wiederholt (nichts wird automatisch nachgeholt).
 * - 401 (abgemeldet) und 419 (Sitzung bzw. CSRF-Token abgelaufen): Seite neu laden, damit die Anmeldung greift.
 *
 * Der Fehler wird trotzdem weitergegeben, damit die Komponente eine Meldung zeigt.
 */
export function createRegistryMailClient(
    endpoint: string,
    navigate: {
        stepUp: () => void;
        reload: () => void;
    } = {
        stepUp: () => router.visit(STEP_UP_PATH),
        reload: () => window.location.reload(),
    },
    inner: MailClient = createCoreMailClient(endpoint),
): MailClient {
    function guard<A extends unknown[], R>(
        call: (...args: A) => Promise<R>,
    ): (...args: A) => Promise<R> {
        return async (...args: A) => {
            try {
                return await call(...args);
            } catch (error) {
                if (error instanceof MailProblem) {
                    if (error.status === 423) {
                        navigate.stepUp();
                        throw new MailProblem(
                            423,
                            'Bitte die Aktion mit dem Code aus der Authenticator-App bestätigen und danach wiederholen.',
                            'step_up',
                        );
                    }
                    if (error.status === 401 || error.status === 419) {
                        navigate.reload();
                    }
                }
                throw error;
            }
        };
    }

    return {
        overview: guard(() => inner.overview()),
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
