import { Checkbox, DatePicker, Field, Input } from '@eduksx/ui';

export type SchoolDetailValues = {
    external_school: string;
    previous_school_location: string;
    entry_on: string;
    kindergarten_entry_on: string;
    reviewed: boolean;
};

const DATES = [
    ['entry_on', 'Eintrittsdatum'],
    ['kindergarten_entry_on', 'Eintritt in den Kindergarten'],
] as const;

const TEXTS = [
    ['external_school', 'Externe Schule'],
    ['previous_school_location', 'Schulort im Vorjahr'],
] as const;

/** «Schule und Unterricht» prüft die Klassenlehrperson, nicht die Eltern (#874). */
export function SchoolDetails({
    fixed,
    values,
    disabled,
    errors,
    onChange,
}: {
    fixed: {
        municipality: string;
        school: string | null;
        class: string | null;
    };
    values: SchoolDetailValues;
    disabled: boolean;
    errors: Record<string, string | undefined>;
    onChange: (values: SchoolDetailValues) => void;
}) {
    return (
        <>
            <dl className="grid gap-4 sm:grid-cols-3">
                {(
                    [
                        ['Schulgemeinde', fixed.municipality],
                        ['Schulhaus', fixed.school],
                        ['Klasse', fixed.class],
                    ] as const
                ).map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="font-medium">{value ?? '–'}</dd>
                    </div>
                ))}
            </dl>
            <div className="grid gap-4 sm:grid-cols-2">
                {DATES.map(([key, label]) => (
                    <Field
                        key={key}
                        label={label}
                        error={errors[`schooling.${key}`]}
                    >
                        <DatePicker
                            value={values[key] || null}
                            disabled={disabled}
                            onChange={(value) =>
                                onChange({ ...values, [key]: value ?? '' })
                            }
                        />
                    </Field>
                ))}
                {TEXTS.map(([key, label]) => (
                    <Field
                        key={key}
                        label={label}
                        error={errors[`schooling.${key}`]}
                    >
                        <Input
                            value={values[key]}
                            disabled={disabled}
                            maxLength={120}
                            onChange={(e) =>
                                onChange({ ...values, [key]: e.target.value })
                            }
                        />
                    </Field>
                ))}
            </div>
            <Checkbox
                label="Schule und Unterricht geprüft und bestätigt"
                checked={values.reviewed}
                disabled={disabled}
                onChange={(e) =>
                    onChange({ ...values, reviewed: e.target.checked })
                }
            />
        </>
    );
}
