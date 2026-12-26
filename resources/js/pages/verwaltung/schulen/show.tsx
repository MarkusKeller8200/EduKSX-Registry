import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    FieldRow,
    Input,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import AgreementActions from '@/components/agreement-actions';
import type { Agreement } from '@/components/agreement-actions';
import {
    MunicipalityClasses,
    type SchoolClasses,
} from '@/components/municipality-classes';
import type { People } from '@/components/municipality-people';
import { PageBand, PageSection } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import AdminLayout from '@/layouts/admin-layout';
import type { SharedProps } from '@/types/shared';

type Municipality = {
    id: string;
    name: string;
    contact_email: string;
    domain: string;
    invite_domain: string | null;
    teacher_email_domains: string;
    teacher_domains_effective: string[];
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
function formValues(municipality: Municipality) {
    return {
        name: municipality.name,
        contact_email: municipality.contact_email,
        domain: municipality.domain,
        teacher_email_domains: municipality.teacher_email_domains,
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

/**
 * Schulgemeinde › Bearbeiten (#44, #158, Auflage 97): Name, Domain für Konten, Funktionsadresse und -telefon,
 * Anschrift für Briefe (#581), Archiviert; Vereinbarung ohne Upload. «Weitere Angaben» (Plattform-ID, Reihenfolge)
 * nur mit dem Schalter in den Einstellungen. Importprofil als Unterseite.
 */
export default function SchoolShow({
    municipality,
    show_details: showDetails,
    agreement,
    school_classes: schoolClasses,
    people,
}: {
    municipality: Municipality;
    agreement: Agreement;
    /** «Weitere Angaben» (Administration › Einstellungen › Primarschulgemeinden, Vorgabe aus) */
    show_details: boolean;
    school_classes: SchoolClasses;
    people: Record<string, People> | null;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [confirmArchive, setConfirmArchive] = useState(false);
    const base = `/verwaltung/schulen/${municipality.id}`;
    const form = useForm(formValues(municipality));
    // Danach gilt der gespeicherte Stand: Speichern ist wieder inaktiv, und die neue lock_version zählt (#596)
    const save = () =>
        form.put(base, {
            preserveScroll: true,
            onSuccess: (page) =>
                form.setData(
                    formValues(
                        (
                            page.props as unknown as {
                                municipality: Municipality;
                            }
                        ).municipality,
                    ),
                ),
        });

    return (
        <AdminLayout>
            <Head title={`Schulgemeinde – ${municipality.name}`} />
            <PageBand
                title={municipality.name}
                back={{
                    href: '/verwaltung/schulen',
                    label: 'Zurück zu Schulgemeinde',
                }}
                badges={
                    municipality.archived ? (
                        <Badge variant="outline">Archiviert</Badge>
                    ) : null
                }
                actions={
                    <>
                        <a
                            href="#schulhaeuser"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Schulhäuser und Klassen
                        </a>
                        <Link
                            href={`${base}/importprofil`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Importprofil
                        </Link>
                    </>
                }
            />
            {errors.lock_version || errors.municipality ? (
                <Alert variant="destructive">
                    {errors.lock_version ?? errors.municipality}
                </Alert>
            ) : null}

            <form
                className="flex flex-col gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    // Archivieren sperrt Konten: zuerst nachfragen
                    if (form.data.archived && !municipality.archived) {
                        setConfirmArchive(true);
                        return;
                    }
                    save();
                }}
            >
                <PageSection
                    number={1}
                    id="angaben"
                    title="Schulgemeinde"
                    description="Name, Domains und Stand der Schulgemeinde."
                    columns={1}
                >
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
                    <Checkbox
                        label="Archiviert"
                        hint="Keine neuen Importe; die Konten der Schulverwaltung dieser Schulgemeinde werden beim Archivieren gesperrt."
                        checked={form.data.archived}
                        onChange={(e) =>
                            form.setData('archived', e.target.checked)
                        }
                    />
                </PageSection>
                <PageSection
                    number={2}
                    title="Kontakt"
                    description="Nur Funktionsadresse und Funktionsnummer, keine persönlichen Angaben."
                    columns={1}
                >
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
                        hint="Für die Kopie von Briefen und Informationen an die Schulleitungen. Nur Funktionsadressen (z. B. schulleitung@…), mehrere mit Komma getrennt. Schulleitungen mit Namen stehen unten bei «Schulhäuser und 6. Klassen»."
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
                </PageSection>
                <PageSection
                    number={3}
                    title="Anschrift für Briefe"
                    description="Empfänger und Adresse der Schulverwaltung, für Briefe aus Vorlagen. Keine Namen von Personen."
                    columns={1}
                >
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
                </PageSection>
                <PageSection
                    number={4}
                    title="Vereinbarung"
                    description="Als PDF aus der Vorlage erzeugen, unterschreiben lassen und danach Datum und Ablageort eintragen. Kein Upload."
                    columns={1}
                >
                    <AgreementActions
                        base={base}
                        email={municipality.contact_email}
                        agreement={agreement}
                        unsaved={form.isDirty}
                        error={errors.agreement}
                    />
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
                </PageSection>
                {showDetails ? (
                    <PageSection
                        number={5}
                        title="Weitere Angaben"
                        description="Plattform-ID und Reihenfolge in Listen."
                        columns={1}
                    >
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
                    </PageSection>
                ) : null}
                <div className="flex justify-end">
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                    />
                </div>
            </form>

            <MunicipalityClasses
                base={base}
                data={schoolClasses}
                people={people}
                archived={municipality.archived}
            />

            <PageSection
                id="loeschen"
                title="Löschen"
                description={
                    municipality.can_delete
                        ? 'Möglich, weil die Schulgemeinde keine Schulhäuser und keine Importe hat.'
                        : `Nicht möglich, weil die Schulgemeinde Schulhäuser, Importe, Lieferaufträge oder Konten hat.${municipality.archived ? '' : ' Sie lässt sich oben archivieren.'}`
                }
                panel={false}
            >
                <div>
                    <Button
                        variant="destructive"
                        disabled={!municipality.can_delete}
                        onClick={() => setConfirmDelete(true)}
                    >
                        Schulgemeinde löschen
                    </Button>
                </div>
            </PageSection>
            <AlertDialog
                open={confirmArchive}
                onOpenChange={setConfirmArchive}
                title="Schulgemeinde archivieren?"
                description="Die Konten der Schulverwaltung dieser Schulgemeinde werden gesperrt, neue Importe sind nicht mehr möglich. Die übrigen Änderungen werden mitgespeichert."
                confirmLabel="Archivieren"
                tone="destructive"
                onConfirm={() => {
                    setConfirmArchive(false);
                    save();
                }}
            />
            <AlertDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title="Schulgemeinde löschen?"
                description="Möglich, weil die Schulgemeinde keine Schulhäuser und keine Importe hat."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    setConfirmDelete(false);
                    router.delete(base);
                }}
            />
        </AdminLayout>
    );
}
