import { Button, Field, Input } from '@eduksx/ui';
import { useState } from 'react';

/** Ohne leicht verwechselbare Zeichen (0/o, 1/l/i): Das Startpasswort wird am Telefon oder auf Papier übergeben. */
const ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

/** Zufälliges Startpasswort im Browser, 4 Gruppen zu 5 Zeichen (rund 99 Bit). Der Server gibt es nie zurück. */
function generatePassword(): string {
    const chars: string[] = [];
    const limit = 256 - (256 % ALPHABET.length);

    while (chars.length < 20) {
        for (const byte of crypto.getRandomValues(new Uint8Array(32))) {
            // Werte über dem letzten vollen Vielfachen verwerfen, sonst kämen einzelne Zeichen häufiger vor
            if (byte < limit && chars.length < 20) {
                chars.push(ALPHABET[byte % ALPHABET.length]);
            }
        }
    }

    return [0, 5, 10, 15]
        .map((start) => chars.slice(start, start + 5).join(''))
        .join('-');
}

/** Startpasswort eines direkt angelegten Kontos (#593): eingeben oder erzeugen, sichtbar zum Notieren. */
export function InitialPasswordField({
    value,
    onChange,
    error,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const [copied, setCopied] = useState(false);
    const change = (next: string) => {
        setCopied(false);
        onChange(next);
    };

    return (
        <div className="flex flex-col gap-2">
            <Field
                label="Startpasswort"
                error={error}
                hint="Mindestens 12 Zeichen. Bitte jetzt notieren und persönlich oder telefonisch übergeben, nicht per E-Mail. Registry zeigt es danach nicht mehr an."
                required
            >
                <Input
                    type="text"
                    autoComplete="off"
                    autoCapitalize="none"
                    spellCheck={false}
                    maxLength={128}
                    className="font-mono"
                    value={value}
                    onChange={(e) => change(e.target.value)}
                />
            </Field>
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => change(generatePassword())}
                >
                    Passwort erzeugen
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    disabled={value === ''}
                    onClick={() => {
                        navigator.clipboard?.writeText(value).then(
                            () => setCopied(true),
                            () => setCopied(false),
                        );
                    }}
                >
                    Kopieren
                </Button>
                <span role="status" className="text-sm text-muted-foreground">
                    {copied ? 'Kopiert' : ''}
                </span>
            </div>
        </div>
    );
}
