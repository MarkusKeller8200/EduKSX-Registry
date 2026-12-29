import { useForm, usePage } from '@inertiajs/react';
import type { InertiaFormProps } from '@inertiajs/react';
import { Checkbox, Field, FieldRow, Input } from '@eduksx/ui';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { hasChanges } from '@/lib/form-changes';

export type Municipality = {
    id: string;
    name: string;
    contact_email: string;
    domain: string;
    invite_domain: string | null;
    teacher_email_domains: string;
    teacher_domains_effective: string[];
    /** Kürzel für «Aus Escola laden» (#896) */
    escola_key: string;
    contact_phone: string;
    postal_name: string;
    postal_street: string;
    postal_locality: string;
    /** Funktionsadressen der Schulleitungen, kommagetrennt */
    school_head_emails: string;
    has_agreement: boolean;
    agreement_signed_on: string;
    agreement_location: string;
    platform_id: string;
    archived: boolean;
    sort_order: number;
    lock_version: number;
    can_delete: boolean;
};

/** Eingaben des Formulars aus dem gespeicherten Stand */
export function formValues(municipality: Municipality) {
    return {
        name: municipality.name,
        contact_email: municipality.contact_email,
        domain: municipality.domain,
        teacher_email_domains: municipality.teacher_email_domains,
        escola_key: municipality.escola_key,
        contact_phone: municipality.contact_phone,
        postal_name: municipality.postal_name,
        postal_street: municipality.postal_street,
        postal_locality: municipality.postal_locality,
        school_head_emails: municipality.school_head_emails,
        has_agreement: municipality.has_agreement,
        agreement_signed_on: municipality.agreement_signed_on,
        agreement_location: municipality.agreement_location,
        platform_id: municipality.platform_id,
        archived: municipality.archived,
        sort_order: String(municipality.sort_order),
        lock_version: municipality.lock_version,
    };
}

export type DetailSection =
    | 'stammdaten'
    | 'kontakt'
    | 'anschrift'
    | 'vereinbarung';

const SECTIONS: Record<
    DetailSection,
    { title: string; description: string; fields: string[] }
> = {
    stammdaten: {
        title: 'Stammdaten bearbeiten',
        description: 'Name und Domains der Schulgemeinde.',
        fields: [
            'name',
            'domain',
            'teacher_email_domains',
            'escola_key',
            'platform_id',
            'sort_order',
        ],
    },
    kontakt: {
        title: 'Kontakt bearbeiten',
        description:
            'Nur Funktionsadresse und Funktionsnummer, keine persönlichen Angaben.',
        fields: ['contact_email', 'contact_phone', 'school_head_emails'],
    },
    anschrift: {
        title: 'Anschrift für Briefe bearbeiten',
        description:
            'Empfänger und Adresse der Schulverwaltung, für Briefe aus Vorlagen. Keine Namen von Personen.',
        fields: ['postal_name', 'postal_street', 'postal_locality'],
    },
    vereinbarung: {
        title: 'Unterzeichnung erfassen',
        description:
            'Datum und Ablageort der unterzeichneten Vereinbarung. Kein Upload.',
        fields: ['has_agreement', 'agreement_signed_on', 'agreement_location'],
    },
};

/** Felder eines Teils, für die Detailansicht und im Stil «Klassisch» direkt auf der Seite. */
export function MunicipalityFields({
    section,
    form,
    municipality,
    showDetails,
}: {
    section: DetailSection;
    form: InertiaFormProps<ReturnType<typeof formValues>>;
    municipality: Municipality;
    showDetails: boolean;
}) {
    // Schalter «escola_lists» (#896)
    const showEscola =
        usePage<{ show_escola?: boolean }>().props.show_escola === true;

    return (
        <>
            {section === 'stammdaten' ? (
                <>
                    <Field label="Name" error={form.errors.name} required>
                        <Input
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Domain"
                        error={form.errors.domain}
                        hint={`Nur Adressen dieser Domain (oder einer Subdomain) erhalten ein Konto der Schulverwaltung, z. B. schule-beispiel.ch. Keine Freemail-Domain.${municipality.domain === '' && municipality.invite_domain !== null ? ` Leer: es gilt die Domain der Funktions-E-Mail (${municipality.invite_domain}).` : ''}`}
                    >
                        <Input
                            value={form.data.domain}
                            maxLength={253}
                            autoCapitalize="none"
                            spellCheck={false}
                            onChange={(e) =>
                                form.setData(
                                    'domain',
                                    e.target.value.trim().toLowerCase(),
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail-Domains der Lehrpersonen"
                        error={form.errors.teacher_email_domains}
                        hint={`Adressen der Klassenlehrpersonen dieser Schulgemeinde (Mitteilungen, Adressänderung, Prüfliste der Einladungen) nur aus diesen Domains oder einer Subdomain, zusätzlich zur Domain oben und zur Domain der Funktions-E-Mail. Kommagetrennt, z. B. schule-beispiel.ch, primar-beispiel.ch. Keine Freemail-Domain. ${
                            municipality.teacher_domains_effective.length > 0
                                ? `Heute erlaubt: ${municipality.teacher_domains_effective.join(', ')}.`
                                : 'Heute ist keine Domain hinterlegt: Klassenlehrpersonen dieser Schulgemeinde erhalten keine Mitteilungen, und ihre Adresse lässt sich nicht ändern.'
                        }`}
                    >
                        <Input
                            value={form.data.teacher_email_domains}
                            maxLength={1000}
                            autoCapitalize="none"
                            spellCheck={false}
                            onChange={(e) =>
                                form.setData(
                                    'teacher_email_domains',
                                    e.target.value.toLowerCase(),
                                )
                            }
                        />
                    </Field>
                    {showEscola ? (
                        <Field
                            label="Kürzel für Escola"
                            error={form.errors.escola_key}
                            hint="Damit lädt die Primarschule ihre Klassenlisten direkt aus Escola. Das Kürzel vergibt, wer EduKSX-Connectors betreibt. Leer: Die Primarschule lädt die Liste als Datei hoch."
                        >
                            <Input
                                value={form.data.escola_key}
                                maxLength={40}
                                autoCapitalize="none"
                                spellCheck={false}
                                onChange={(e) =>
                                    form.setData(
                                        'escola_key',
                                        e.target.value.trim().toLowerCase(),
                                    )
                                }
                            />
                        </Field>
                    ) : null}
                    {showDetails ? (
                        <>
                            <FieldRow>
                                <Field
                                    label="Plattform-ID"
                                    error={form.errors.platform_id}
                                    hint="Kennung der Schulgemeinde in EduKSX-Connect. Für Funktionen aus EduKSX-Ident zählt die Kennung im jeweiligen Übertritt."
                                >
                                    <Input
                                        value={form.data.platform_id}
                                        onChange={(e) =>
                                            form.setData(
                                                'platform_id',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Reihenfolge"
                                    error={form.errors.sort_order}
                                >
                                    <Input
                                        type="number"
                                        min={0}
                                        max={9999}
                                        value={form.data.sort_order}
                                        onChange={(e) =>
                                            form.setData(
                                                'sort_order',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </FieldRow>
                        </>
                    ) : null}
                </>
            ) : null}
            {section === 'kontakt' ? (
                <>
                    <FieldRow>
                        <Field
                            label="Funktions-E-Mail"
                            error={form.errors.contact_email}
                            hint="Nur Funktionsadresse (z. B. schulverwaltung@…), keine persönliche Adresse."
                        >
                            <Input
                                type="email"
                                value={form.data.contact_email}
                                onChange={(e) =>
                                    form.setData(
                                        'contact_email',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Telefon (Funktionsnummer)"
                            error={form.errors.contact_phone}
                        >
                            <Input
                                type="tel"
                                value={form.data.contact_phone}
                                onChange={(e) =>
                                    form.setData(
                                        'contact_phone',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </FieldRow>
                    <Field
                        label="E-Mail der Schulleitungen"
                        error={form.errors.school_head_emails}
                        hint="Für die Kopie von Briefen und Informationen an die Schulleitungen. Nur Funktionsadressen (z. B. schulleitung@…), mehrere mit Komma getrennt. Schulleitungen mit Namen stehen bei «Schulhäuser und Klassen»."
                    >
                        <Input
                            value={form.data.school_head_emails}
                            maxLength={1000}
                            autoCapitalize="none"
                            spellCheck={false}
                            onChange={(e) =>
                                form.setData(
                                    'school_head_emails',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                </>
            ) : null}
            {section === 'anschrift' ? (
                <>
                    <Field
                        label="Empfänger"
                        error={form.errors.postal_name}
                        hint="Z. B. «Primarschulverwaltung Musterlingen». Leer: Es gilt der Name der Schulgemeinde."
                    >
                        <Input
                            value={form.data.postal_name}
                            maxLength={120}
                            onChange={(e) =>
                                form.setData('postal_name', e.target.value)
                            }
                        />
                    </Field>
                    <FieldRow>
                        <Field
                            label="Strasse und Nummer"
                            error={form.errors.postal_street}
                            hint="Oder Postfach."
                        >
                            <Input
                                value={form.data.postal_street}
                                maxLength={100}
                                onChange={(e) =>
                                    form.setData(
                                        'postal_street',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="PLZ und Ort"
                            error={form.errors.postal_locality}
                        >
                            <Input
                                value={form.data.postal_locality}
                                maxLength={100}
                                onChange={(e) =>
                                    form.setData(
                                        'postal_locality',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </FieldRow>
                </>
            ) : null}
            {section === 'vereinbarung' ? (
                <>
                    <Checkbox
                        label="Vereinbarung mit der Primarschulgemeinde unterzeichnet"
                        checked={form.data.has_agreement}
                        onChange={(e) =>
                            form.setData('has_agreement', e.target.checked)
                        }
                    />
                    {form.data.has_agreement ? (
                        <FieldRow>
                            <Field
                                label="Unterzeichnet am"
                                error={form.errors.agreement_signed_on}
                                required
                            >
                                <Input
                                    type="date"
                                    value={form.data.agreement_signed_on}
                                    onChange={(e) =>
                                        form.setData(
                                            'agreement_signed_on',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Ablageort"
                                error={form.errors.agreement_location}
                                hint="Wo die unterzeichnete Vereinbarung liegt: nur Pfad oder Geschäftsnummer, keine Personennamen; kein Upload."
                            >
                                <Input
                                    value={form.data.agreement_location}
                                    maxLength={200}
                                    onChange={(e) =>
                                        form.setData(
                                            'agreement_location',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </FieldRow>
                    ) : null}
                </>
            ) : null}
        </>
    );
}

/**
 * Detailansicht für die Angaben der Schulgemeinde (#44, #158, #581, Auflage 97), ein Teil nach dem anderen. Gesendet
 * wird immer der ganze gespeicherte Stand mit den Änderungen dieses Teils; `lock_version` meldet fremde Änderungen.
 */
export function useMunicipalitySheet({
    base,
    municipality,
    showDetails,
}: {
    base: string;
    municipality: Municipality;
    /** «Weitere Angaben» (Administration › Einstellungen › Primarschulgemeinden, Vorgabe aus) */
    showDetails: boolean;
}): { open: (section: DetailSection) => void; sheet: ReactNode } {
    const [section, setSection] = useState<DetailSection>('stammdaten');
    const [open, setOpen] = useState(false);
    const form = useForm(formValues(municipality));
    const { title, description, fields } = SECTIONS[section];

    return {
        open: (next) => {
            form.clearErrors();
            form.setData(formValues(municipality));
            setSection(next);
            setOpen(true);
        },
        sheet: (
            <EditSheet
                open={open}
                onClose={() => setOpen(false)}
                title={title}
                description={description}
                changed={hasChanges(form.data, formValues(municipality))}
                loading={form.processing}
                onSave={() =>
                    form.put(base, {
                        preserveScroll: true,
                        onSuccess: () => setOpen(false),
                    })
                }
            >
                <MunicipalityFields
                    section={section}
                    form={form}
                    municipality={municipality}
                    showDetails={showDetails}
                />
                <SheetError errors={form.errors} fields={fields} />
            </EditSheet>
        ),
    };
}
