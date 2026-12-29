import { Badge } from '@eduksx/ui';
import { CalendarCheck, CalendarDays, Eye, EyeOff } from '@eduksx/ui/lucide';
import {
    ChosenOption,
    codeLabel,
    Facts,
    ResultLine,
} from '@/components/form-facts';
import type { Fact } from '@/components/form-facts';
import type { TransitionFormProps } from '@/types/transition-form';
import { formatDate } from '@/types/shared';

/**
 * Datenansicht des Übertrittsformulars nach dem Abschluss oder nach der Frist (#919): dieselben Angaben wie im Formular, als
 * Text statt als gesperrte Felder.
 */

const date = (value: string): string => (value ? formatDate(value) : '');
const join = (...parts: string[]): string =>
    parts.filter((part) => part !== '').join(' ');

export function PersonalView({ form }: { form: TransitionFormProps }) {
    const p = form.personal;

    return (
        <Facts
            items={[
                { label: 'Name', value: p.family_name },
                { label: 'Vorname', value: p.given_name },
                { label: 'Geburtsdatum', value: date(p.born_on) },
                ...(form.origin_visible
                    ? [
                          {
                              label: 'Nationalität',
                              value: codeLabel('region', p.nationality_code),
                          },
                      ]
                    : []),
                {
                    label: 'Erstsprache',
                    value: codeLabel('language', p.first_language_code),
                },
                { label: 'Adresse', value: p.street_address },
                { label: 'Wohnort', value: join(p.postal_code, p.locality) },
                { label: 'Telefon', value: p.phone },
                {
                    label: 'Personalien geprüft und bestätigt',
                    value: p.reviewed ? 'Ja' : 'Nein',
                },
            ]}
        />
    );
}

export function SchoolingView({ form }: { form: TransitionFormProps }) {
    const s = form.schooling;

    return (
        <Facts
            items={[
                { label: 'Schulgemeinde', value: form.municipality },
                { label: 'Schulhaus', value: form.student.school },
                { label: 'Klasse', value: form.student.class },
                { label: 'Eintrittsdatum', value: date(s.entry_on) },
                {
                    label: 'Eintritt in den Kindergarten',
                    value: date(s.kindergarten_entry_on),
                },
                { label: 'Externe Schule', value: s.external_school },
                {
                    label: 'Schulort im Vorjahr',
                    value: s.previous_school_location,
                },
                {
                    label: 'Schule und Unterricht geprüft und bestätigt',
                    value: s.reviewed ? 'Ja' : 'Nein',
                },
            ]}
        />
    );
}

/** Vor- und Nachnamen der erfassten Personen, für die Kurzfassung. */
export function guardianNames(
    guardians: TransitionFormProps['guardians'],
): string {
    return (['1', '2'] as const)
        .map((p) => join(guardians[p].first_name, guardians[p].last_name))
        .filter((name) => name !== '')
        .join(' und ');
}

export function GuardiansView({ form }: { form: TransitionFormProps }) {
    const persons = (['1', '2'] as const).filter((p) => {
        const g = form.guardians[p];

        // auch eine Person ohne Namen, sobald sonst etwas erfasst ist
        return (
            join(
                g.first_name,
                g.last_name,
                g.email,
                g.mobile_phone,
                g.relationship_type,
            ) !== ''
        );
    });
    if (persons.length === 0) {
        return <p className="text-sm">Keine Personen erfasst.</p>;
    }

    return persons.map((p) => {
        const g = form.guardians[p];

        return (
            <section
                key={p}
                aria-label={join(g.first_name, g.last_name) || `Person ${p}`}
                className="rounded-md border border-border p-4"
            >
                <Facts
                    items={[
                        { label: 'Name', value: g.last_name },
                        { label: 'Vorname', value: g.first_name },
                        {
                            label: 'Beziehung zum Kind',
                            value: form.relationships.find(
                                (r) => r.value === g.relationship_type,
                            )?.label,
                        },
                        {
                            label: 'Erziehungsberechtigt',
                            value: form.authorities.find(
                                (a) => a.value === g.authority,
                            )?.label,
                        },
                        { label: 'E-Mail', value: g.email },
                        { label: 'Mobile', value: g.mobile_phone },
                    ]}
                />
            </section>
        );
    });
}

export function PreliminaryTalkView({ form }: { form: TransitionFormProps }) {
    const shared =
        form.preliminary_talk_shared && form.preliminary_talk_planned_on !== '';
    const items: Fact[] = [
        // mit dem Datum des Gesprächs löscht die Registry das geplante (#744)
        ...(form.preliminary_talk_on === ''
            ? [
                  {
                      label: 'Geplant am',
                      value: date(form.preliminary_talk_planned_on),
                      icon: CalendarDays,
                      empty: 'Nicht erfasst',
                  },
              ]
            : []),
        {
            label: 'Stattgefunden am',
            value: date(form.preliminary_talk_on),
            icon: CalendarCheck,
            empty: 'Nicht erfasst',
        },
        ...(form.parent_preinfo !== null && form.preliminary_talk_on === ''
            ? [
                  {
                      label: 'Datum im Elternzugang',
                      value: shared ? 'Sichtbar' : 'Nicht sichtbar',
                      icon: shared ? Eye : EyeOff,
                  },
              ]
            : []),
    ];

    return <Facts items={items} columns={2} />;
}

function Levels({
    form,
    stage,
}: {
    form: TransitionFormProps;
    stage: 'ze1' | 'ze2';
}) {
    return form.school_model.subjects.map((subject) => (
        <ChosenOption
            key={subject.value}
            label={`Anforderungsstufe ${subject.label}`}
            options={form.school_model.levels}
            value={form[stage].levels[subject.value] ?? ''}
        />
    ));
}

export function Decision1View({ form }: { form: TransitionFormProps }) {
    const registrations = [
        form.ze1.is_registered_gymnasium ? 'Gymnasium' : '',
        form.ze1.is_registered_private_school ? 'Privatschule' : '',
        form.ze1.is_registered_sport_school ? 'Sportschule' : '',
    ].filter((label) => label !== '');

    return (
        <>
            <p className="text-sm">Grundlage ist die Gesamtbeurteilung.</p>
            <div className="flex flex-wrap gap-x-8 gap-y-4">
                <ChosenOption
                    label="Abteilung"
                    options={form.school_model.divisions}
                    value={form.ze1.division}
                />
                <Levels form={form} stage="ze1" />
            </div>
            <Facts
                items={[
                    { label: 'Ort', value: form.ze1.decided_place },
                    { label: 'Datum', value: date(form.ze1.decided_on) },
                    ...(form.school_form
                        ? [
                              {
                                  label: 'Anmeldungen',
                                  value: registrations.join(', '),
                                  empty: 'Keine',
                              },
                          ]
                        : []),
                    ...(form.forms_v8
                        ? [
                              {
                                  label: 'Weitere Beilagen',
                                  value: form.ze1.has_attachments
                                      ? 'Vorhanden'
                                      : 'Keine',
                              },
                          ]
                        : []),
                ]}
            />
        </>
    );
}

/** Wer am Gespräch war; bei nur einer erfassten Person braucht es die Angabe nicht (#831). */
function Attendance({
    persons,
    present,
}: {
    persons: { position: number; label: string }[];
    present: number[];
}) {
    if (persons.length < 2) {
        return null;
    }
    const attended = persons.filter((p) => present.includes(p.position));

    return (
        <div className="flex flex-col items-start gap-1">
            <p className="text-sm text-muted-foreground">Am Gespräch dabei</p>
            {attended.length > 0 ? (
                <p className="font-semibold">
                    {attended.map((p) => p.label).join(' · ')}
                </p>
            ) : (
                <>
                    <p>{persons.map((p) => p.label).join(' · ')}</p>
                    <Badge variant="warning">Teilnahme nicht erfasst</Badge>
                </>
            )}
        </div>
    );
}

const declaration = (place: string, on: string): string | undefined => {
    const text = [place, date(on)].filter((part) => part !== '').join(', ');

    return text === '' ? undefined : `Erklärung · ${text}`;
};

export function ParentTalkView({
    form,
    persons,
}: {
    form: TransitionFormProps;
    persons: { position: number; label: string }[];
}) {
    const d = form.ze1;
    const without =
        d.conversation_mode === 'waived'
            ? 'Kein Gespräch gewünscht. Alle Erziehungsberechtigten unterschreiben mit DeepSign.'
            : d.conversation_mode === 'correspondence'
              ? 'Auf dem Korrespondenzweg, ohne Gespräch.'
              : null;

    return (
        <>
            {without ? (
                <p>{without}</p>
            ) : (
                <>
                    <Facts
                        columns={2}
                        items={[
                            {
                                label: 'Stattgefunden am',
                                value: date(d.conversation_held_on),
                                empty: 'Nicht erfasst',
                            },
                            {
                                label: 'Gesprächsort',
                                value: d.conversation_place,
                            },
                        ]}
                    />
                    <Attendance
                        persons={persons}
                        present={d.guardians_present}
                    />
                </>
            )}
            <ResultLine
                good={d.parent_consent === 'agreed'}
                note={declaration(
                    d.parents_declared_place,
                    d.parents_declared_on,
                )}
            >
                {d.parent_consent === 'agreed'
                    ? 'Die Eltern sind einverstanden.'
                    : d.parent_consent === 'disagreed'
                      ? 'Die Eltern sind nicht einverstanden und verlangen eine Aussprache.'
                      : 'Erklärung der Eltern nicht erfasst.'}
            </ResultLine>
            <Facts
                items={[
                    ...(d.parent_consent === 'disagreed'
                        ? [
                              {
                                  label: 'Abteilung gemäss Wunsch der Eltern',
                                  value: form.school_model.divisions.find(
                                      (o) => o.value === d.parent_division,
                                  )?.label,
                                  empty: 'Keine Angabe',
                              },
                          ]
                        : []),
                    {
                        label: 'Bemerkung zum Gespräch',
                        value: d.conversation_remark,
                        empty: 'Keine',
                        wide: true,
                    },
                ]}
            />
        </>
    );
}

export function SecondTalkView({
    form,
    persons,
}: {
    form: TransitionFormProps;
    persons: { position: number; label: string }[];
}) {
    const d = form.ze2;

    return (
        <>
            <Facts
                columns={2}
                items={[
                    {
                        label: 'Zweites Gespräch am',
                        value: date(d.conversation_held_on),
                        empty: 'Nicht erfasst',
                    },
                    { label: 'Ort', value: d.conversation_place },
                    {
                        label: 'Lehrperson(en) Sekundarschule',
                        value: d.secondary_teacher_name,
                    },
                    {
                        label: 'E-Mail Lehrperson Sekundarschule',
                        value: d.secondary_teacher_email,
                    },
                    {
                        label: 'Schulleitung Primarschule',
                        value: d.school_head_name,
                    },
                    {
                        label: 'E-Mail Schulleitung Primarschule',
                        value: d.school_head_email,
                    },
                ]}
            />
            <Attendance persons={persons} present={d.guardians_present} />
            <Facts
                items={[
                    {
                        label: 'Aktennotiz zum Zweitgespräch',
                        value: d.file_note,
                        empty: 'Keine',
                        wide: true,
                    },
                ]}
            />
        </>
    );
}

export function Decision2View({ form }: { form: TransitionFormProps }) {
    const d = form.ze2;

    return (
        <>
            <div className="flex flex-wrap gap-x-8 gap-y-4">
                <ChosenOption
                    label="Antrag auf Abteilung"
                    options={form.school_model.divisions}
                    value={d.division}
                />
                <Levels form={form} stage="ze2" />
            </div>
            <Facts
                columns={2}
                items={[
                    { label: 'Ort', value: d.decided_place },
                    { label: 'Datum', value: date(d.decided_on) },
                ]}
            />
            <ResultLine good={d.parent_consent === 'agreed'}>
                {d.parent_consent === 'agreed'
                    ? 'Die Eltern sind einverstanden.'
                    : d.parent_consent === 'disagreed'
                      ? 'Die Eltern sind nicht einverstanden und verlangen einen Entscheid durch die Sekundarschulpflege.'
                      : 'Erklärung der Eltern nicht erfasst.'}
            </ResultLine>
        </>
    );
}

export function RemarksView({
    remarks,
}: {
    remarks: NonNullable<TransitionFormProps['remarks']>;
}) {
    return (
        <Facts
            columns={2}
            items={[
                {
                    label: 'Bemerkungen',
                    value: remarks.remarks,
                    empty: 'Keine',
                    wide: true,
                },
                { label: 'Ort', value: remarks.remarks_signed_place },
                { label: 'Datum', value: date(remarks.remarks_signed_on) },
            ]}
        />
    );
}
