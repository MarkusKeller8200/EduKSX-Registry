import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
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
    has_agreement: boolean;
    agreement_signed_on: string;
    agreement_location: string;
    platform_id: string;
    archived: boolean;
    sort_order: number;
    lock_version: number;
    can_delete: boolean;
};

/**
 * Schulen erfassen › Gemeinde (#44, #158, Auflage 97): Name, Domain für Konten, Funktionsadresse und -telefon,
 * Reihenfolge, Plattform-ID, Archiviert; Vereinbarung ohne Upload. Importprofil als Unterseite.
 */
export default function SchoolShow({
    municipality,
}: {
    municipality: Municipality;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [confirmDelete, setConfirmDelete] = useState(false);
    const base = `/verwaltung/schulen/${municipality.id}`;
    const form = useForm({
        name: municipality.name,
        contact_email: municipality.contact_email,
        domain: municipality.domain,
        teacher_email_domains: municipality.teacher_email_domains,
        contact_phone: municipality.contact_phone,
        has_agreement: municipality.has_agreement,
        agreement_signed_on: municipality.agreement_signed_on,
        agreement_location: municipality.agreement_location,
        platform_id: municipality.platform_id,
        archived: municipality.archived,
        sort_order: String(municipality.sort_order),
        lock_version: municipality.lock_version,
    });

    return (
        <AdminLayout>
            <Head title={`Schulen erfassen – ${municipality.name}`} />
            <PageBand
                title={municipality.name}
                back={{
                    href: '/verwaltung/schulen',
                    label: 'Zurück zu Schulen erfassen',
                }}
                badges={
                    municipality.archived ? (
                        <Badge variant="outline">Archiviert</Badge>
                    ) : null
                }
                actions={
                    <Link
                        href={`${base}/importprofil`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Importprofil
                    </Link>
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
                    form.put(base, { preserveScroll: true });
                }}
            >
                <PageSection
                    number={1}
                    id="angaben"
                    title="Gemeinde"
                    description="Name und Domains der Gemeinde."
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
                        hint={`Adressen der Klassenlehrpersonen dieser Gemeinde (Mitteilungen, Adressänderung, Prüfliste der Einladungen) nur aus diesen Domains oder einer Subdomain, zusätzlich zur Domain oben und zur Domain der Funktions-E-Mail. Kommagetrennt, z. B. schule-beispiel.ch, primar-beispiel.ch. Keine Freemail-Domain. ${
                            municipality.teacher_domains_effective.length > 0
                                ? `Heute erlaubt: ${municipality.teacher_domains_effective.join(', ')}.`
                                : 'Heute ist keine Domain hinterlegt: Klassenlehrpersonen dieser Gemeinde erhalten keine Mitteilungen, und ihre Adresse lässt sich nicht ändern.'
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
                </PageSection>
                <PageSection
                    number={2}
                    title="Kontakt"
                    description="Nur Funktionsadresse und Funktionsnummer, keine persönlichen Angaben."
                >
                    <Field
                        label="Funktions-E-Mail"
                        error={form.errors.contact_email}
                        hint="Nur Funktionsadresse (z. B. schulverwaltung@…), keine persönliche Adresse."
                    >
                        <Input
                            type="email"
                            value={form.data.contact_email}
                            onChange={(e) =>
                                form.setData('contact_email', e.target.value)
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
                                form.setData('contact_phone', e.target.value)
                            }
                        />
                    </Field>
                </PageSection>
                <PageSection
                    number={3}
                    title="Vereinbarung"
                    description="Ohne Upload: nur Datum und Ablageort."
                    columns={1}
                >
                    <Checkbox
                        label="Vereinbarung mit der Primarschulgemeinde unterzeichnet"
                        checked={form.data.has_agreement}
                        onChange={(e) =>
                            form.setData('has_agreement', e.target.checked)
                        }
                    />
                    {form.data.has_agreement ? (
                        <>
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
                        </>
                    ) : null}
                </PageSection>
                <PageSection
                    number={4}
                    title="Weitere Angaben"
                    description="Plattform-ID, Reihenfolge in Listen und Archiv."
                >
                    <Field
                        label="Plattform-ID"
                        error={form.errors.platform_id}
                        hint="Kennung der Gemeinde in EduKSX-Connect und EduKSX-Ident. Ohne sie gelten Funktionen aus EduKSX-Ident für diese Gemeinde nicht."
                    >
                        <Input
                            value={form.data.platform_id}
                            onChange={(e) =>
                                form.setData('platform_id', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Reihenfolge" error={form.errors.sort_order}>
                        <Input
                            type="number"
                            min={0}
                            max={9999}
                            value={form.data.sort_order}
                            onChange={(e) =>
                                form.setData('sort_order', e.target.value)
                            }
                        />
                    </Field>
                    <Checkbox
                        label="Archiviert (keine neuen Importe)"
                        checked={form.data.archived}
                        onChange={(e) =>
                            form.setData('archived', e.target.checked)
                        }
                    />
                </PageSection>
                <div className="flex justify-end">
                    <Button type="submit" loading={form.processing}>
                        Speichern
                    </Button>
                </div>
            </form>

            {municipality.can_delete ? (
                <PageSection
                    id="loeschen"
                    title="Löschen"
                    description="Möglich, weil die Gemeinde keine Schulen und keine Importe hat."
                    panel={false}
                >
                    <div>
                        <Button
                            variant="destructive"
                            onClick={() => setConfirmDelete(true)}
                        >
                            Gemeinde löschen
                        </Button>
                    </div>
                </PageSection>
            ) : null}
            <AlertDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title="Gemeinde löschen?"
                description="Möglich, weil die Gemeinde keine Schulen und keine Importe hat."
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
