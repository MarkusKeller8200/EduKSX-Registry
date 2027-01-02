import { RadioGroup } from '@eduksx/ui';
import type { AccountAccess } from '@/types/accounts';

export const CHECK_MISSING =
    'Bitte angeben, wie Sie die Anfrage geprüft haben.';

/** Wie wurde die Anfrage zu einem geschützten Konto geprüft (KONZEPT-ANMELDUNG ZF11)? Steht im Sicherheitsprotokoll, ohne Nummer. */
export function RequestCheck({
    checks,
    value,
    onChange,
    error,
}: {
    checks: AccountAccess['checks'];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <div className="flex flex-col gap-2">
            <RadioGroup
                legend="Wie haben Sie die Anfrage geprüft?"
                name="check"
                required
                value={value}
                onChange={onChange}
                error={error}
                options={checks}
            />
            <p className="text-sm text-muted-foreground">
                Eine E-Mail, ein Anruf oder eine Sprachnachricht allein genügt
                nicht: Stimme und Bild lassen sich fälschen.
            </p>
        </div>
    );
}
