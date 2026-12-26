import { Button, Field, Input } from '@eduksx/ui';

/** Standardwerte aus Administration › Einstellungen je Terminfeld (#562); null = keiner. */
export type DefaultDates = Record<string, string | null>;

/** Ersetzt nur Felder des Formulars, für die ein Standardwert besteht; gespeichert wird nichts. */
export function withDefaults<T extends object>(
    data: T,
    defaults: DefaultDates,
): T {
    const result = { ...data } as Record<string, unknown>;
    for (const [key, value] of Object.entries(defaults)) {
        if (value !== null && key in result) {
            result[key] = value;
        }
    }
    return result as T;
}

/** «Standardwerte einsetzen» in den Bearbeitungsdialogen (#562). */
export function ApplyDefaultsButton({ onClick }: { onClick: () => void }) {
    return (
        <div className="flex flex-col items-start gap-1">
            <Button variant="outline" onClick={onClick}>
                Standardwerte einsetzen
            </Button>
            <p className="text-sm text-muted-foreground">
                Füllt die Termine aus Einstellungen › Stufenübertritt ein;
                Termine ohne Standardwert bleiben. Gespeichert wird erst mit
                «Speichern».
            </p>
        </div>
    );
}

/** Felder einer Einschulung (Story B1), gemeinsam für «Neue Einschulung» und «Bearbeiten». */
export type RoundFormData = {
    school_year_start: string;
    name: string;
    submission_due_on: string;
    second_submission_due_on: string;
    links_valid_until_on: string;
    placement_requests_due_on: string;
    reminder_days_before: string;
};

export function RoundFields({
    data,
    errors,
    setData,
    yearFixed = false,
}: {
    data: RoundFormData;
    errors: Partial<Record<keyof RoundFormData, string>>;
    setData: (key: keyof RoundFormData, value: string) => void;
    /** Schuljahr nach dem Eröffnen fest (#510) */
    yearFixed?: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <Field
                label="Schuljahr (Beginn)"
                hint={
                    yearFixed
                        ? 'Nach dem Eröffnen nicht mehr änderbar'
                        : 'Eintritt in die Sekundarstufe, z. B. 2027 für 2027/28'
                }
                error={errors.school_year_start}
                required
            >
                <Input
                    type="number"
                    inputMode="numeric"
                    min={2000}
                    max={2100}
                    value={data.school_year_start}
                    readOnly={yearFixed}
                    onChange={(e) =>
                        setData('school_year_start', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Bezeichnung"
                hint="Leer: «Einschulung SJ JJ/JJ»"
                error={errors.name}
            >
                <Input
                    maxLength={120}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            <Field
                label="Frist Zuteilungsentscheid 1"
                error={errors.submission_due_on}
                required
            >
                <Input
                    type="date"
                    value={data.submission_due_on}
                    onChange={(e) =>
                        setData('submission_due_on', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Frist Zuteilungsentscheid 2"
                error={errors.second_submission_due_on}
            >
                <Input
                    type="date"
                    value={data.second_submission_due_on}
                    onChange={(e) =>
                        setData('second_submission_due_on', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Links gültig bis"
                hint="Persönliche Links der Klassenlehrpersonen, höchstens 90 Tage"
                error={errors.links_valid_until_on}
                required
            >
                <Input
                    type="date"
                    value={data.links_valid_until_on}
                    onChange={(e) =>
                        setData('links_valid_until_on', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Frist Einteilungsgesuche"
                hint="Begründete Wünsche der Eltern an die Sekundarschule"
                error={errors.placement_requests_due_on}
            >
                <Input
                    type="date"
                    value={data.placement_requests_due_on}
                    onChange={(e) =>
                        setData('placement_requests_due_on', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Erinnerung (Tage vor der Frist)"
                hint="Klassenlehrpersonen mit offenen Formularen erhalten so viele Tage vor ihrer Frist eine E-Mail, einmal je Frist. Leer: keine automatische Erinnerung."
                error={errors.reminder_days_before}
            >
                <Input
                    type="number"
                    inputMode="numeric"
                    min={1}
                    max={30}
                    value={data.reminder_days_before}
                    onChange={(e) =>
                        setData('reminder_days_before', e.target.value)
                    }
                />
            </Field>
        </div>
    );
}

/** Terminplan nach Handreichung VSA (#66, U28): nur Termine, Reihenfolge als Hinweis (nicht blockierend). */
export type ScheduleFormData = {
    pre_information_on: string;
    template_sent_on: string;
    data_delivery_due_on: string;
    info_event_on: string;
    links_sent_on: string;
    preliminary_talk_due_on: string;
    assessment_due_on: string;
    second_talk_report_due_on: string;
    second_talks_from_on: string;
    signatures_due_on: string;
    board_meeting_on: string;
    attachments_due_on: string;
    decision_letters_on: string;
    gymnasium_exam_on: string;
    gymnasium_results_on: string;
    placement_from_on: string;
    placement_to_on: string;
    effective_on: string;
};

export const SCHEDULE_FIELDS: {
    key: keyof ScheduleFormData;
    label: string;
    hint: string;
}[] = [
    {
        key: 'pre_information_on',
        label: 'Vorinformation an Primarschulen und Lehrpersonen',
        hint: 'optional; Mitte Dezember im Jahr vor dem Schulbeginn',
    },
    {
        key: 'template_sent_on',
        label: 'Excel-Vorlage an die Primarschulverwaltungen',
        hint: 'optional; Link zur Plattform mit der Vorlage, z. B. Mitte Januar',
    },
    {
        key: 'data_delivery_due_on',
        label: 'Datenlieferung der Primarschulen bis',
        hint: 'optional; Liste im Portal hochgeladen, z. B. Ende Januar',
    },
    {
        key: 'info_event_on',
        label: 'Infoveranstaltung Eltern',
        hint: '6. Klasse, 1. Quartal',
    },
    {
        key: 'links_sent_on',
        label: 'Linkversand an die Klassenlehrpersonen',
        hint: 'optional; persönliche Links für die Formulare',
    },
    {
        key: 'preliminary_talk_due_on',
        label: 'Gespräch voraussichtliche Zuteilung bis',
        hint: 'Mitte Februar',
    },
    {
        key: 'assessment_due_on',
        label: 'Übertrittsempfehlung (Gesamtbeurteilung) bis',
        hint: 'schriftliche Übertrittsempfehlung der Klassenlehrperson, kein Entscheid; nicht in die Ferien legen',
    },
    {
        key: 'gymnasium_exam_on',
        label: 'Aufnahmeprüfung Gymnasium',
        hint: 'optional; Anfang März',
    },
    {
        key: 'gymnasium_results_on',
        label: 'Prüfungsentscheide Gymnasium bis',
        hint: 'optional; Ende März, der Kanton nennt kein genaues Datum',
    },
    {
        key: 'second_talk_report_due_on',
        label: 'Meldung Gespräche ohne Einigung bis',
        hint: 'optional, nach Vereinbarung mit den Primarschulen',
    },
    {
        key: 'second_talks_from_on',
        label: 'Zweitgespräche ab',
        hint: 'optional; dann darf die Frist ZE2 vor der Frist ZE1 liegen',
    },
    {
        key: 'signatures_due_on',
        label: 'Unterschriften der Eltern bis',
        hint: 'optional; vorher erhalten die Klassenlehrpersonen eine Erinnerung mit der Zahl der fehlenden Unterschriften',
    },
    {
        key: 'placement_from_on',
        label: 'Einteilung durch die Sekundarschule von',
        hint: 'optional; liegt in der Regel in den Frühlingsferien',
    },
    {
        key: 'placement_to_on',
        label: 'Einteilung durch die Sekundarschule bis',
        hint: 'optional; nicht vor «von»',
    },
    {
        key: 'board_meeting_on',
        label: 'Promotionssitzung der Schulpflege',
        hint: 'Mai/Juni, Entscheide bei Uneinigkeit',
    },
    {
        key: 'attachments_due_on',
        label: 'Abgabe Beilagen bis',
        hint: 'optional; Beilagen der Sek-Lehrpersonen zu den Zuteilungsbriefen',
    },
    {
        key: 'decision_letters_on',
        label: 'Versand Zuteilungsbriefe',
        hint: 'optional',
    },
    {
        key: 'effective_on',
        label: 'Wirksam ab',
        hint: 'Beginn des Schuljahres',
    },
];

export function ScheduleFields({
    data,
    errors,
    setData,
}: {
    data: ScheduleFormData;
    errors: Partial<Record<keyof ScheduleFormData, string>>;
    setData: (key: keyof ScheduleFormData, value: string) => void;
}) {
    return (
        <div className="flex flex-col gap-4">
            {SCHEDULE_FIELDS.map((field) => (
                <Field
                    key={field.key}
                    label={field.label}
                    hint={field.hint}
                    error={errors[field.key]}
                >
                    <Input
                        type="date"
                        value={data[field.key]}
                        onChange={(e) => setData(field.key, e.target.value)}
                    />
                </Field>
            ))}
        </div>
    );
}
