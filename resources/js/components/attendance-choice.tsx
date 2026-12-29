import { Alert, Checkbox } from '@eduksx/ui';
import { useId } from 'react';

type Person = { position: number; label: string };

/**
 * Wer von zwei erfassten Personen am Gespräch dabei war (#831, U129): bestimmt nur, wessen Unterschriften es braucht. Kein Grund und
 * keine Angabe zu weiteren Anwesenden (Auflagen 2243, 2248).
 */
export function AttendanceChoice({
    persons,
    present,
    disabled,
    error,
    onChange,
}: {
    persons: Person[];
    present: number[];
    disabled: boolean;
    error?: string;
    onChange: (present: number[]) => void;
}) {
    const id = useId();
    if (persons.length < 2) {
        return null;
    }

    return (
        <fieldset
            className="flex flex-col gap-2"
            aria-invalid={error ? true : undefined}
            aria-describedby={error ? `${id}-hint ${id}-error` : `${id}-hint`}
        >
            <legend className="text-sm font-medium">
                Wer war am Gespräch dabei?
            </legend>
            <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                Nur ankreuzen, wer da war. Keine Gründe in die Bemerkungen
                schreiben. Diese Personen unterschreiben; die Angabe dient nur
                dazu, die nötigen Unterschriften zu bestimmen. Bitte sagen Sie
                das den Eltern.
            </p>
            {persons.map((person) => (
                <Checkbox
                    key={person.position}
                    label={person.label}
                    checked={present.includes(person.position)}
                    disabled={disabled}
                    onChange={(e) =>
                        onChange(
                            persons
                                .map((p) => p.position)
                                .filter((p) =>
                                    p === person.position
                                        ? e.target.checked
                                        : present.includes(p),
                                ),
                        )
                    }
                />
            ))}
            {error ? (
                <p
                    id={`${id}-error`}
                    className="text-sm text-destructive"
                    role="alert"
                >
                    {error}
                </p>
            ) : null}
            {present.length === 1 ? (
                <Alert variant="info">
                    Es genügt die Unterschrift dieser Person. Bitte informieren
                    Sie die andere erfasste Person über das Gespräch und die
                    Zuteilung.
                </Alert>
            ) : null}
        </fieldset>
    );
}
