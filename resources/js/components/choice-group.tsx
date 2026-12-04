import { cn } from '@eduksx/ui';

/**
 * Optionsgruppe (UI-Plan §5, Lücke in @eduksx/ui 0.1): fieldset/legend mit nativen Radioknöpfen, grosse Flächen
 * (≥ 44 px), Auswahl mit Rahmen und Häkchen, nicht nur Farbe.
 */
export function ChoiceGroup({
    legend,
    name,
    value,
    options,
    onChange,
    error,
    disabled = false,
}: {
    legend: string;
    name: string;
    value: string;
    options: { value: string; label: string }[];
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
}) {
    const errorId = error ? `${name}-error` : undefined;

    return (
        <fieldset
            className="flex flex-col gap-2"
            aria-describedby={errorId}
            aria-invalid={error ? true : undefined}
        >
            <legend className="mb-1 text-sm font-medium">{legend}</legend>
            <div className="flex flex-wrap gap-2">
                {options.map((option) => {
                    const checked = value === option.value;

                    return (
                        <label
                            key={option.value}
                            className={cn(
                                'flex min-h-11 min-w-11 cursor-pointer items-center gap-2 rounded-md border px-4 py-2 text-sm',
                                checked
                                    ? 'border-2 border-foreground font-semibold'
                                    : 'border-input',
                                disabled && 'cursor-not-allowed opacity-60',
                            )}
                        >
                            <input
                                type="radio"
                                name={name}
                                value={option.value}
                                checked={checked}
                                disabled={disabled}
                                onChange={() => onChange(option.value)}
                            />
                            {option.label}
                            {checked ? <span aria-hidden="true">✓</span> : null}
                        </label>
                    );
                })}
            </div>
            {error ? (
                <p id={errorId} className="text-sm text-destructive">
                    {error}
                </p>
            ) : null}
        </fieldset>
    );
}
