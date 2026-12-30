import { Head, router, useForm } from '@inertiajs/react';
import { AUTHORITY_HINT } from '@/lib/guardian-authority';
import {
    FormActions,
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    ErrorSummary,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { PageSection } from '@/components/page-layout';
import { PrimaryBand } from '@/components/primary-band';
import PrimaryLayout from '@/layouts/primary-layout';
import { StickyActions } from '@/components/sticky-actions';

type StudentField =
    | 'family_name'
    | 'given_name'
    | 'born_on'
    | 'external_ref'
    | 'nationality_code'
    | 'first_language_code'
    | 'street_address'
    | 'postal_code'
    | 'locality'
    | 'phone';

type Guardian = {
    /** erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877) */
    authority: string;
    /** Stand beim Öffnen der Seite; eine Einschränkung lockert nur die Sekundarschule (#937) */
    saved_authority: string | null;
    relationship: string;
    last_name: string;
    first_name: string;
    email: string;
    mobile_phone: string;
    address_released: boolean;
    hidden: ('authority' | 'email' | 'mobile_phone')[];
};

type GuardianText = Exclude<
    keyof Guardian,
    'hidden' | 'address_released' | 'saved_authority'
>;

type Props = {
    round: { id: string; name: string };
    municipality: string;
    classes: { id: string; name: string; school: string }[];
    student: {
        id: string;
        lock_version: number;
        guardians_version: string;
        deletable: boolean;
        from_import: boolean;
        class_id: string | null;
        class_locked: boolean;
        values: Record<StudentField, string | null>;
        /** Felder mit einem Wert von anderer Seite: nicht sichtbar, nicht änderbar (RS9) */
        hidden: StudentField[];
        hidden_guardians: number;
        guardians: {
            authority: string | null;
            relationship: string;
            last_name: string;
            first_name: string | null;
            email: string | null;
            mobile_phone: string | null;
            address_released: boolean;
            hidden: ('authority' | 'email' | 'mobile_phone')[];
        }[];
    } | null;
    relationships: { value: string; label: string }[];
    authorities: { value: string; label: string }[];
    labels: Record<StudentField, string>;
};

const EMPTY_GUARDIAN: Guardian = {
    authority: 'parental',
    saved_authority: null,
    relationship: '',
    last_name: '',
    first_name: '',
    email: '',
    mobile_phone: '',
    address_released: false,
    hidden: [],
};

const GUARDIAN_LABELS: Record<GuardianText, string> = {
    authority: 'Erziehungsberechtigt',
    relationship: 'Beziehung zum Kind',
    last_name: 'Name',
    first_name: 'Vorname',
    email: 'E-Mail',
    mobile_phone: 'Mobile',
};

const HINTS: Partial<Record<StudentField, string>> = {
    external_ref: 'Zum Beispiel die Escola-ID. Keine AHV-Nummer.',
    nationality_code: 'Name des Landes oder Code, z. B. CH.',
    first_language_code: 'Name der Sprache oder Code, z. B. de.',
};

const PERSONAL: StudentField[] = [
    'family_name',
    'given_name',
    'born_on',
    'external_ref',
];

const MORE: StudentField[] = [
    'nationality_code',
    'first_language_code',
    'street_address',
    'postal_code',
    'locality',
    'phone',
];

const ADDRESS: StudentField[] = ['street_address', 'postal_code', 'locality'];

const MAX: Record<StudentField, number> = {
    family_name: 100,
    given_name: 100,
    born_on: 10,
    external_ref: 64,
    nationality_code: 60,
    first_language_code: 60,
    street_address: 200,
    postal_code: 10,
    locality: 100,
    phone: 40,
};

const HIDDEN_HINT =
    'Diese Angabe hat die Sekundarschule ergänzt oder geändert, oder sie stammt aus einer früheren Lieferung. Ändern kann sie nur die Sekundarschule.';

const id = (field: string) => `f-${field.replaceAll('.', '-')}`;

const guardianHidden = (g: Guardian, name: GuardianText) =>
    (name === 'authority' || name === 'email' || name === 'mobile_phone') &&
    g.hidden.includes(name);

/**
 * Kind von Hand erfassen oder bearbeiten (#180, Entscheid D1): eigene Seite mit den Abschnitten Personalien, weitere
 * Angaben, Erziehungsberechtigte (zweite Person über Knopf) und Klasse; Fehlerzusammenfassung oben. Beim Bearbeiten
 * zeigt die Seite nur die selbst erfassten, unveränderten Angaben dieses Kindes (Entscheid D2, RS9). AHV-Nummer, Geschlecht und ISR ergänzt die
 * Schulverwaltung über «BISTA nachtragen» (Entscheid D3).
 */
export default function PrimaryStudent({
    round,
    municipality,
    classes,
    student,
    relationships,
    authorities,
    labels,
}: Props) {
    const base = `/primar/einschulungen/${round.id}`;
    const hiddenGuardians = student?.hidden_guardians ?? 0;
    const initialGuardians: Guardian[] =
        student !== null && student.guardians.length > 0
            ? student.guardians.map((g) => ({
                  authority: g.authority ?? '',
                  saved_authority: g.authority,
                  relationship: g.relationship,
                  last_name: g.last_name,
                  first_name: g.first_name ?? '',
                  email: g.email ?? '',
                  mobile_phone: g.mobile_phone ?? '',
                  address_released: g.address_released,
                  hidden: g.hidden,
              }))
            : hiddenGuardians > 0
              ? []
              : [{ ...EMPTY_GUARDIAN }];
    const values = student?.values;
    const form = useForm({
        family_name: values?.family_name ?? '',
        given_name: values?.given_name ?? '',
        born_on: values?.born_on ?? '',
        external_ref: values?.external_ref ?? '',
        nationality_code: values?.nationality_code ?? '',
        first_language_code: values?.first_language_code ?? '',
        street_address: values?.street_address ?? '',
        postal_code: values?.postal_code ?? '',
        locality: values?.locality ?? '',
        phone: values?.phone ?? '',
        class_id: student?.class_id ?? '',
        guardians: initialGuardians,
        lock_version: student?.lock_version ?? 0,
        guardians_version: student?.guardians_version ?? null,
    });
    const [attempt, setAttempt] = useState(0);
    const [deleting, setDeleting] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;
    const title =
        student === null
            ? 'Kind erfassen'
            : `Kind bearbeiten: ${values?.family_name ?? ''} ${values?.given_name ?? ''}`;

    const label = (field: string): string => {
        const match = /^guardians\.(\d)\.(\w+)$/.exec(field);
        if (match !== null) {
            return `Erziehungsberechtigte Person ${Number(match[1]) + 1}: ${GUARDIAN_LABELS[match[2] as GuardianText] ?? match[2]}`;
        }

        return (
            labels[field as StudentField] ??
            (field === 'class_id' ? 'Klasse' : field)
        );
    };
    const summary = Object.entries(errors)
        .filter(
            ([field, message]) =>
                message !== undefined &&
                field !== 'delivery' &&
                field !== 'student',
        )
        .map(([field, message]) => ({
            field: id(field),
            message: `${label(field)}: ${message ?? ''}`,
        }));

    const setGuardian = (index: number, field: GuardianText, value: string) =>
        form.setData(
            'guardians',
            form.data.guardians.map((g, i) =>
                i === index
                    ? {
                          ...g,
                          [field]: value,
                          // der Haken gilt nur für diese Person
                          address_released:
                              g.address_released &&
                              !['last_name', 'first_name', 'email'].includes(
                                  field,
                              ),
                      }
                    : g,
            ),
        );

    // neue Adresse des Kindes: Der Haken «Darf die Adresse sehen» braucht es neu
    const setStudentField = (name: StudentField, value: string) =>
        form.setData((data) => ({
            ...data,
            [name]: value,
            guardians: ADDRESS.includes(name)
                ? data.guardians.map((g) => ({ ...g, address_released: false }))
                : data.guardians,
        }));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setAttempt((a) => a + 1);
        const options = { preserveScroll: true };
        if (student === null) {
            form.post(`${base}/kinder`, options);
        } else {
            form.put(`${base}/kinder/${student.id}`, options);
        }
    };

    const isHidden = (name: StudentField) =>
        student?.hidden.includes(name) ?? false;
    const field = (name: StudentField) => (
        <Field
            key={name}
            id={id(name)}
            label={labels[name]}
            hint={isHidden(name) ? HIDDEN_HINT : HINTS[name]}
            error={errors[name]}
            className={name === 'street_address' ? 'sm:col-span-2' : undefined}
            required={
                name === 'family_name' ||
                name === 'given_name' ||
                name === 'born_on'
            }
        >
            <Input
                type={
                    name === 'born_on'
                        ? 'date'
                        : name === 'phone'
                          ? 'tel'
                          : 'text'
                }
                autoComplete="off"
                maxLength={MAX[name]}
                readOnly={isHidden(name)}
                value={isHidden(name) ? 'Nicht sichtbar' : form.data[name]}
                onChange={(e) => setStudentField(name, e.target.value)}
            />
        </Field>
    );

    /** Gespeicherte Stufe der Person (0 = erziehungsberechtigt), in der Reihenfolge der Auswahl */
    const savedLevel = (g: Guardian) =>
        Math.max(
            0,
            authorities.findIndex((a) => a.value === g.saved_authority),
        );

    const restricted = form.data.guardians.some((g) => savedLevel(g) > 0);

    return (
        <PrimaryLayout>
            <Head
                title={student === null ? 'Kind erfassen' : 'Kind bearbeiten'}
            />
            <PrimaryBand
                page="primary_student"
                title={title}
                back={{
                    href: `${base}/kinder`,
                    label: 'Zurück zu den Lernenden',
                }}
                round={round.name}
                municipality={municipality}
            />
            <ErrorSummary errors={summary} attempt={attempt} />
            {errors.delivery !== undefined ? (
                <Alert variant="destructive">{errors.delivery}</Alert>
            ) : null}
            {errors.student !== undefined ? (
                <Alert variant="destructive">{errors.student}</Alert>
            ) : null}
            <form onSubmit={submit} className="flex flex-col gap-6" noValidate>
                <PageSection
                    number={1}
                    title="Personalien"
                    description={
                        <p>
                            Pflichtfelder sind mit * markiert. AHV-Nummer,
                            Geschlecht und ISR erfassen Sie danach in der Liste
                            über «Nachtragen».
                        </p>
                    }
                >
                    {PERSONAL.map(field)}
                </PageSection>

                <PageSection
                    number={2}
                    title="Weitere Angaben"
                    description={
                        <p>
                            Freiwillig. Die Angaben füllen das
                            Übertrittsformular vor.
                        </p>
                    }
                >
                    {MORE.map(field)}
                </PageSection>

                <PageSection
                    number={3}
                    title="Erziehungsberechtigte"
                    description={<p>Bis zu zwei Personen.</p>}
                >
                    {hiddenGuardians > 0 ? (
                        <Alert variant="info" className="sm:col-span-2">
                            {hiddenGuardians === 1
                                ? 'Eine erziehungsberechtigte Person ist schon erfasst, aber hier nicht sichtbar.'
                                : 'Zwei erziehungsberechtigte Personen sind schon erfasst, aber hier nicht sichtbar.'}{' '}
                            Ändern kann das nur die Sekundarschule.
                        </Alert>
                    ) : null}
                    {form.data.guardians.map((g, index) => (
                        <fieldset
                            key={index}
                            className="grid gap-4 sm:col-span-2 sm:grid-cols-2"
                        >
                            <legend className="mb-3 text-sm font-medium">
                                Person {index + 1}
                            </legend>
                            <Field
                                id={id(`guardians.${index}.authority`)}
                                label="Erziehungsberechtigt"
                                className="sm:col-span-2"
                                hint={
                                    savedLevel(g) > 0
                                        ? `${AUTHORITY_HINT} Diese Einschränkung aufheben oder die Person ersetzen kann nur die Sekundarschule.`
                                        : AUTHORITY_HINT
                                }
                                error={errors[`guardians.${index}.authority`]}
                            >
                                <NativeSelect
                                    placeholder={
                                        guardianHidden(g, 'authority')
                                            ? 'Von der Sekundarschule festgelegt'
                                            : undefined
                                    }
                                    disabled={guardianHidden(g, 'authority')}
                                    value={g.authority}
                                    onChange={(e) =>
                                        setGuardian(
                                            index,
                                            'authority',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {authorities.map((a, level) => (
                                        <option
                                            key={a.value}
                                            value={a.value}
                                            // eine gespeicherte Einschränkung lockert nur die Sekundarschule (#937)
                                            disabled={level < savedLevel(g)}
                                        >
                                            {a.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id={id(`guardians.${index}.relationship`)}
                                label="Beziehung zum Kind"
                                error={
                                    errors[`guardians.${index}.relationship`]
                                }
                            >
                                <NativeSelect
                                    placeholder="Bitte wählen"
                                    value={g.relationship}
                                    onChange={(e) =>
                                        setGuardian(
                                            index,
                                            'relationship',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {relationships.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            {(
                                [
                                    'last_name',
                                    'first_name',
                                    'email',
                                    'mobile_phone',
                                ] as const
                            ).map((name) => (
                                <Field
                                    key={name}
                                    id={id(`guardians.${index}.${name}`)}
                                    label={GUARDIAN_LABELS[name]}
                                    hint={
                                        guardianHidden(g, name)
                                            ? HIDDEN_HINT
                                            : undefined
                                    }
                                    error={errors[`guardians.${index}.${name}`]}
                                >
                                    <Input
                                        type={
                                            name === 'email'
                                                ? 'email'
                                                : name === 'mobile_phone'
                                                  ? 'tel'
                                                  : 'text'
                                        }
                                        autoComplete="off"
                                        maxLength={
                                            name === 'email'
                                                ? 254
                                                : name === 'mobile_phone'
                                                  ? 40
                                                  : 100
                                        }
                                        readOnly={guardianHidden(g, name)}
                                        value={
                                            guardianHidden(g, name)
                                                ? 'Nicht sichtbar'
                                                : g[name]
                                        }
                                        onChange={(e) =>
                                            setGuardian(
                                                index,
                                                name,
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            ))}
                            <div className="sm:col-span-2">
                                <Checkbox
                                    label="Darf die Adresse des Kindes im Elternzugang sehen"
                                    hint="Nur nötig, wenn die Person nicht beim Kind wohnt. Sie sieht dann Strasse, PLZ und Ort. Bitte nur ankreuzen, wenn Sorgerecht und Obhut geklärt sind, im Zweifel nicht. Ein Schutz der Kontaktangaben geht immer vor. Ändert die Adresse später, braucht es den Haken neu."
                                    checked={g.address_released}
                                    disabled={
                                        !g.address_released &&
                                        ADDRESS.some(isHidden)
                                    }
                                    onChange={(e) =>
                                        form.setData(
                                            'guardians',
                                            form.data.guardians.map((x, i) =>
                                                i === index
                                                    ? {
                                                          ...x,
                                                          address_released:
                                                              e.target.checked,
                                                      }
                                                    : x,
                                            ),
                                        )
                                    }
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.data.guardians
                                        .slice(index)
                                        .some((other) => savedLevel(other) > 0)}
                                    onClick={() =>
                                        form.setData(
                                            'guardians',
                                            form.data.guardians.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                >
                                    Person {index + 1} entfernen
                                </Button>
                            </div>
                        </fieldset>
                    ))}
                    {form.data.guardians.length + hiddenGuardians < 2 ? (
                        <div className="sm:col-span-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    form.setData('guardians', [
                                        ...form.data.guardians,
                                        { ...EMPTY_GUARDIAN },
                                    ])
                                }
                            >
                                {form.data.guardians.length +
                                    hiddenGuardians ===
                                0
                                    ? 'Erziehungsberechtigte Person hinzufügen'
                                    : 'Zweite Person hinzufügen'}
                            </Button>
                        </div>
                    ) : null}
                </PageSection>

                <PageSection number={4} title="Klasse" columns={1}>
                    {student !== null && student.class_locked ? (
                        <Field
                            id={id('class_id')}
                            label="Klasse"
                            hint="Die Klasse ändert die Sekundarschule, weil die Einladung schon versendet ist."
                            error={errors.class_id}
                        >
                            <Input
                                readOnly
                                value={
                                    classes
                                        .filter(
                                            (c) => c.id === student.class_id,
                                        )
                                        .map(
                                            (c) => `${c.school}, ${c.name}`,
                                        )[0] ?? 'ohne Klasse'
                                }
                            />
                        </Field>
                    ) : (
                        <Field
                            id={id('class_id')}
                            label="Klasse"
                            hint="Ohne Klasse können Sie das Kind später in der Liste zuteilen. Neue Klassen erfassen Sie unter «Schulhäuser und Klassen»."
                            error={errors.class_id}
                        >
                            <NativeSelect
                                value={form.data.class_id}
                                onChange={(e) =>
                                    form.setData('class_id', e.target.value)
                                }
                            >
                                <option value="">ohne Klasse</option>
                                {classes.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.school}, {c.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                </PageSection>

                {/* meldet die Höhe der Leiste für den Knopf «Begriffe auf dieser Seite» (#725) */}
                <StickyActions>
                    <FormActions
                        sticky
                        saving={form.processing}
                        dirty={form.isDirty}
                        onCancel={() => router.visit(`${base}/kinder`)}
                        extra={
                            student?.deletable && !restricted ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDeleting(true)}
                                >
                                    Kind löschen …
                                </Button>
                            ) : null
                        }
                    />
                </StickyActions>
                {student !== null && (!student.deletable || restricted) ? (
                    <p className="text-sm text-muted-foreground">
                        {student.from_import
                            ? 'Lernende aus der hochgeladenen Liste lassen sich hier nicht löschen.'
                            : student.deletable
                              ? 'Ein Kind mit einer eingeschränkten Person kann nur die Sekundarschule löschen.'
                              : 'Die Arbeit am Übertritt hat schon begonnen; das Kind lässt sich nicht mehr löschen.'}
                    </p>
                ) : null}
            </form>

            <AlertDialog
                open={deleting}
                onOpenChange={(o) => setDeleting(o)}
                title="Kind löschen?"
                description="Das Kind wird mit seinen Erziehungsberechtigten und weiteren Angaben gelöscht."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (student !== null) {
                        router.delete(`${base}/kinder/${student.id}`, {
                            onFinish: () => setDeleting(false),
                        });
                    }
                }}
            />
        </PrimaryLayout>
    );
}
