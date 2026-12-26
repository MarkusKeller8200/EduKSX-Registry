import { router } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { ensureStepUp } from '@/lib/step-up';

/** Angaben der Seiten «Verbindungen» und «Versand nach Mailart» (#107, #131, #315). */
export type MailProps = {
    endpoint: string;
    locked: boolean;
    /** zweiter Faktor frisch bestätigt (wie EnsureRecentTwoFactor) */
    step_up_fresh: boolean;
    /** Bestätigung mit Rückkehr zu dieser Seite */
    step_up_url: string;
    /** erlaubte Domains für Absender und Antwortadresse; leer = alle (Empfänger der Testmail frei, #320) */
    allowed_domains: string[];
    /** Vorschlag für den Empfänger der Testmail: Adresse der angemeldeten Person */
    test_recipient: string;
};

/**
 * Hinweis auf den zweiten Faktor vor Änderungen: bestätigen im Fenster über der Seite, Eingaben bleiben stehen (#584).
 * `url` ist der Rückfall über die eigene Seite.
 */
export function StepUpAlert({ url }: { url: string }) {
    const confirm = async () => {
        const result = await ensureStepUp();
        if (result === 'unknown') {
            router.visit(url);
        } else if (result !== 'cancelled') {
            router.reload();
        }
    };

    return (
        <Alert
            variant="warning"
            title="Zum Ändern zuerst mit dem zweiten Faktor bestätigen"
            action={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => void confirm()}
                >
                    Jetzt bestätigen
                </Button>
            }
        >
            Ihre Eingaben auf dieser Seite bleiben stehen.
        </Alert>
    );
}
