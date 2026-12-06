import { Field, Input, NativeSelect, Textarea } from '@eduksx/ui';

/** Auswahlwerte der Schullaufbahn (App\Career\CareerEventType, SchoolLevel; Abteilung A/B/C). */
export type CareerOptions = {
    types: { value: string; label: string }[];
    levels: { value: string; label: string; max_grade: number }[];
    divisions: string[];
};

export type CareerEventFormData = {
    event_type: string;
    occurred_on: string;
    school_level: string;
    grade: string;
    division: string;
    origin_school: string;
    destination_school: string;
    note: string;
};

export const emptyCareerEvent = (today: string): CareerEventFormData => ({
    event_type: 'promotion',
    occurred_on: today,
    school_level: 'secondary',
    grade: '1',
    division: '',
    origin_school: '',
    destination_school: '',
    note: '',
});

/**
 * Felder eines Ereignisses der Schullaufbahn (#32), gemeinsam für «Erfassen» und «Bearbeiten». Abteilung und Bemerkung
 * nur mit Recht career_events.read_sensitive (`sensitive`); beim Austritt keine Stufe.
 */
export function CareerEventFields({
    data,
    errors,
    setData,
    options,
    sensitive,
    fixedType,
}: {
    data: CareerEventFormData;
    errors: Partial<Record<keyof CareerEventFormData, string>>;
    setData: (key: keyof CareerEventFormData, value: string) => void;
    options: CareerOptions;
    sensitive: boolean;
    /** fest vorgegebene Art (z. B. Eintritt beim Erfassen einer Person) */
    fixedType?: string;
}) {
    const type = fixedType ?? data.event_type;
    const isExit = type === 'exit';
    const level = options.levels.find((l) => l.value === data.school_level);
    const grades = Array.from({ length: level?.max_grade ?? 6 }, (_, i) =>
        String(i + 1),
    );

    return (
        <div className="flex flex-col gap-4">
            {fixedType === undefined ? (
                <Field label="Ereignis" error={errors.event_type} required>
                    <NativeSelect
                        value={data.event_type}
                        onChange={(e) => setData('event_type', e.target.value)}
                    >
                        {options.types.map((t) => (
                            <option key={t.value} value={t.value}>
                                {t.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
            <Field
                label="Datum"
                hint="Das Schuljahr ergibt sich aus dem Datum (Beginn 1. August)"
                error={errors.occurred_on}
                required
            >
                <Input
                    type="date"
                    value={data.occurred_on}
                    onChange={(e) => setData('occurred_on', e.target.value)}
                />
            </Field>
            {isExit ? null : (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Stufe danach"
                        error={errors.school_level}
                        required
                    >
                        <NativeSelect
                            value={data.school_level}
                            onChange={(e) => {
                                setData('school_level', e.target.value);
                                setData('grade', '1');
                                if (e.target.value !== 'secondary') {
                                    setData('division', '');
                                }
                            }}
                        >
                            {options.levels.map((l) => (
                                <option key={l.value} value={l.value}>
                                    {l.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Jahrgang" error={errors.grade} required>
                        <NativeSelect
                            value={data.grade}
                            onChange={(e) => setData('grade', e.target.value)}
                        >
                            {grades.map((g) => (
                                <option key={g} value={g}>
                                    {g}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>
            )}
            {sensitive && !isExit && data.school_level === 'secondary' ? (
                <Field
                    label="Abteilung"
                    hint="Besonders schützenswert; Lesen wird protokolliert"
                    error={errors.division}
                >
                    <NativeSelect
                        value={data.division}
                        onChange={(e) => setData('division', e.target.value)}
                    >
                        <option value="">–</option>
                        {options.divisions.map((d) => (
                            <option key={d} value={d}>
                                Abteilung {d}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Herkunft (Schule)"
                    hint="Name der Regelschule bzw. «andere Schule»; keine Sonderschul-, Heim- oder Klinikangaben"
                    error={errors.origin_school}
                >
                    <Input
                        maxLength={120}
                        value={data.origin_school}
                        onChange={(e) =>
                            setData('origin_school', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Ziel (Schule)"
                    hint="Name der Regelschule bzw. «andere Schule»; keine Sonderschul-, Heim- oder Klinikangaben"
                    error={errors.destination_school}
                >
                    <Input
                        maxLength={120}
                        value={data.destination_school}
                        onChange={(e) =>
                            setData('destination_school', e.target.value)
                        }
                    />
                </Field>
            </div>
            {sensitive ? (
                <Field
                    label="Bemerkung"
                    hint="Höchstens 500 Zeichen, keine Gesundheitsangaben; besonders schützenswert"
                    error={errors.note}
                >
                    <Textarea
                        maxLength={500}
                        rows={3}
                        value={data.note}
                        onChange={(e) => setData('note', e.target.value)}
                    />
                </Field>
            ) : null}
        </div>
    );
}
