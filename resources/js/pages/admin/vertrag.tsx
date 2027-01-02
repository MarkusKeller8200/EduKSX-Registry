import { Head, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Field,
    Input,
    NativeSelect,
    Textarea,
    buttonClasses,
} from '@eduksx/ui';
import { StepUpAlert } from '@/components/mail-step-up';
import { PageBand, PageSection } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { TextLink } from '@/components/text-link';
import AdministrationLayout from '@/layouts/administration-layout';
import { afterSave } from '@/lib/after-save';

type ContractField = {
    key: string;
    section: string;
    label: string;
    hint: string;
    type: 'text' | 'lines' | 'number' | 'money';
    max: number;
    example: string;
};

type Person = {
    task: string;
    label: string;
    hint: string;
    has_phone: boolean;
    name: string;
    phone: string;
};

const BASE = '/admin/betriebsvertrag';

const DESCRIPTIONS: Record<string, string> = {
    operation:
        'Diese Angaben stehen in Anhang 2 und 3. Die Firma liefert sie. Prüfen Sie mit ihr auch, ob jede Massnahme in Anhang 3 zutrifft.',
    terms: 'Die Fristen sind vorgeschlagen. Die Beträge vereinbaren Schule und Firma.',
    fees: 'Die Schule zahlt eine Pauschale pro lernende Person. Weitere Leistungen zahlt sie nach Aufwand.',
};

/**
 * Administration › Betriebsvertrag (#1061): Angaben zum Vertrag mit der Firma, welche die Registry betreibt. Das Dokument entsteht
 * aus der Dokumentvorlage «Betriebsvertrag»; fehlt etwas, trägt es «Entwurf».
 */
export default function OperatingContract({
    sections,
    fields,
    values,
    providers,
    ends_on: endsOn,
    lock_version: lockVersion,
    people,
    school,
    problems,
    saved,
    step_up_fresh: fresh,
    step_up_url: stepUpUrl,
}: {
    sections: Record<string, string>;
    fields: ContractField[];
    values: Record<string, string>;
    providers: string;
    ends_on: string;
    lock_version: number;
    people: Person[];
    school: { name: string; street: string; locality: string };
    problems: { missing: string[]; open: string[] };
    saved: boolean;
    step_up_fresh: boolean;
    step_up_url: string;
}) {
    const form = useForm({
        details: values,
        providers,
        ends_on: endsOn,
        // Stand beim Öffnen der Seite, nicht jener der letzten Antwort: Nur so fällt eine fremde Änderung auf
        lock_version: lockVersion,
        people: Object.fromEntries(
            people.map((p) => [p.task, { name: p.name, phone: p.phone }]),
        ) as Record<string, { name: string; phone: string }>,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const count = problems.missing.length + problems.open.length;
    const setPerson = (
        task: string,
        change: { name?: string; phone?: string },
    ) =>
        form.setData('people', {
            ...form.data.people,
            [task]: { ...form.data.people[task], ...change },
        });
    const keys = Object.keys(sections);

    return (
        <AdministrationLayout>
            <Head title="Administration – Betriebsvertrag" />
            <PageBand
                title="Betriebsvertrag"
                badges={
                    count === 0 && saved ? (
                        <Badge variant="success">Vollständig</Badge>
                    ) : (
                        <Badge variant="warning">Entwurf</Badge>
                    )
                }
                actions={
                    <>
                        <a
                            href={`${BASE}/vertrag.pdf?vorschau=1`}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-32',
                            })}
                        >
                            Vorschau
                            <span className="sr-only">
                                {' '}
                                (PDF, öffnet in einem neuen Tab)
                            </span>
                        </a>
                        <a
                            href={`${BASE}/vertrag.pdf`}
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-32',
                            })}
                        >
                            PDF laden
                        </a>
                        <a
                            href={`${BASE}/vertrag.docx`}
                            className={buttonClasses({
                                variant: 'outline',
                                className: 'min-w-32',
                            })}
                        >
                            Word laden
                        </a>
                        <SaveButton
                            form="betriebsvertrag"
                            className="min-w-32"
                            changed={form.isDirty || !saved}
                            loading={form.processing}
                            disabled={!fresh}
                        />
                    </>
                }
            >
                Vertrag der Schule mit der Firma, welche die Registry betreibt.
                Den Text ändern Sie unter{' '}
                <TextLink href="/admin/mail/dokumente/vertrag-betrieb">
                    Dokumente
                </TextLink>
                .
            </PageBand>
            {fresh ? null : <StepUpAlert url={stepUpUrl} />}
            {errors.contract ? (
                <Alert variant="destructive" announce>
                    {errors.contract}
                </Alert>
            ) : null}
            {form.isDirty ? (
                <Alert variant="info">
                    Vorschau, PDF und Word zeigen den gespeicherten Stand.
                    Speichern Sie zuerst Ihre Änderungen.
                </Alert>
            ) : null}
            {count > 0 ? (
                <Alert
                    variant="warning"
                    title={
                        count === 1
                            ? 'Eine Angabe fehlt'
                            : `${count} Angaben fehlen`
                    }
                >
                    <p>Bis dahin trägt der Vertrag den Vermerk «Entwurf».</p>
                    <details className="mt-1">
                        <summary className="cursor-pointer underline">
                            Fehlende Angaben zeigen
                        </summary>
                        <ul className="mt-1 list-disc pl-5">
                            {[...problems.missing, ...problems.open].map(
                                (text) => (
                                    <li key={text}>{text}</li>
                                ),
                            )}
                        </ul>
                    </details>
                </Alert>
            ) : null}
            <form
                id="betriebsvertrag"
                noValidate
                className="contents"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(BASE, {
                        preserveScroll: true,
                        onSuccess: afterSave(
                            form,
                            (props) => props.lock_version as number,
                        ),
                    });
                }}
            >
                {keys.map((section, index) => (
                    <PageSection
                        key={section}
                        number={index + 1}
                        title={sections[section]}
                        description={
                            section === 'parties' ? (
                                <p>
                                    Name und Adresse der Schule kommen aus den{' '}
                                    <TextLink href="/admin/einstellungen">
                                        Einstellungen
                                    </TextLink>
                                    :{' '}
                                    {[
                                        school.name,
                                        school.street,
                                        school.locality,
                                    ]
                                        .filter((part) => part !== '')
                                        .join(', ') || 'noch nicht erfasst'}
                                    .
                                </p>
                            ) : (
                                DESCRIPTIONS[section]
                            )
                        }
                    >
                        {section === 'operation' ? (
                            <div className="sm:col-span-2">
                                <Field
                                    label="Wer beauftragt und bezahlt die technischen Dienstleister?"
                                    hint="Server, Sicherung und E-Mail. Die Ziffern 1, 8, 12 und 15 passen sich an."
                                    error={errors.providers}
                                >
                                    <NativeSelect
                                        value={form.data.providers}
                                        disabled={!fresh}
                                        onChange={(e) =>
                                            form.setData(
                                                'providers',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="school">
                                            Die Schule direkt
                                        </option>
                                        <option value="company">
                                            Die Firma
                                        </option>
                                    </NativeSelect>
                                </Field>
                            </div>
                        ) : null}
                        {fields
                            .filter((field) => field.section === section)
                            .map((field) => (
                                <div
                                    key={field.key}
                                    className={
                                        field.type === 'lines'
                                            ? 'sm:col-span-2'
                                            : 'sm:self-end'
                                    }
                                >
                                    <Field
                                        label={field.label}
                                        hint={field.hint || undefined}
                                        error={errors[`details.${field.key}`]}
                                    >
                                        {field.type === 'lines' ? (
                                            <Textarea
                                                rows={4}
                                                value={
                                                    form.data.details[field.key]
                                                }
                                                maxLength={field.max}
                                                disabled={!fresh}
                                                onChange={(e) =>
                                                    form.setData('details', {
                                                        ...form.data.details,
                                                        [field.key]:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        ) : (
                                            <Input
                                                inputMode={
                                                    field.type === 'number'
                                                        ? 'numeric'
                                                        : field.type === 'money'
                                                          ? 'decimal'
                                                          : undefined
                                                }
                                                value={
                                                    form.data.details[field.key]
                                                }
                                                maxLength={field.max}
                                                disabled={!fresh}
                                                onChange={(e) =>
                                                    form.setData('details', {
                                                        ...form.data.details,
                                                        [field.key]:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        )}
                                    </Field>
                                </div>
                            ))}
                        {section === 'terms' ? (
                            <Field
                                label="Ende des Vertrags"
                                hint="Nach einer Kündigung eintragen. 30 Tage danach löscht die Registry die Personen unten und die Angaben zur Firma. Ohne Datum löscht sie nichts."
                                error={errors.ends_on}
                            >
                                <Input
                                    type="date"
                                    value={form.data.ends_on}
                                    disabled={!fresh}
                                    onChange={(e) =>
                                        form.setData('ends_on', e.target.value)
                                    }
                                />
                            </Field>
                        ) : null}
                    </PageSection>
                ))}
                <PageSection
                    number={keys.length + 1}
                    title="Unterschriften und Kontakte"
                    description="Nur dienstliche Telefonnummern. Namen und Nummern sind verschlüsselt gespeichert, nur die Administration sieht sie. Ein leerer Name löscht den Eintrag. Fehlt das Präsidium oder die Leitung, bleibt auf der Linie Platz für den Namen."
                >
                    {people.map((person) => (
                        <fieldset
                            key={person.task}
                            className="flex min-w-0 flex-col gap-3 rounded-md border border-border p-3"
                        >
                            <legend className="px-1 text-sm font-semibold">
                                {person.label}
                            </legend>
                            <p className="text-sm text-muted-foreground">
                                {person.hint}
                            </p>
                            <Field
                                label="Vorname und Name"
                                error={errors[`people.${person.task}.name`]}
                            >
                                <Input
                                    value={form.data.people[person.task].name}
                                    maxLength={100}
                                    autoComplete="off"
                                    disabled={!fresh}
                                    onChange={(e) =>
                                        setPerson(person.task, {
                                            name: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                            {person.has_phone ? (
                                <Field
                                    label="Telefon"
                                    error={
                                        errors[`people.${person.task}.phone`]
                                    }
                                >
                                    <Input
                                        type="tel"
                                        value={
                                            form.data.people[person.task].phone
                                        }
                                        maxLength={40}
                                        autoComplete="off"
                                        disabled={!fresh}
                                        onChange={(e) =>
                                            setPerson(person.task, {
                                                phone: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            ) : null}
                        </fieldset>
                    ))}
                </PageSection>
            </form>
        </AdministrationLayout>
    );
}
