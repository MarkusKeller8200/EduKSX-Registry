import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Checkbox, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import type { SharedProps } from '@/types/shared';

type Municipality = {
    id: string;
    name: string;
    contact_email: string;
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

type ProfileField = {
    key: string;
    label: string;
    group: string;
    column: string;
};

/**
 * Administration › Primarschulgemeinden › Gemeinde (#44, Auflage 97): nur Funktionsadressen, Vereinbarung ohne Upload,
 * Import-Profil nur mit Spaltennamen.
 */
export default function OrganizationShow({
    municipality,
    profile,
}: {
    municipality: Municipality;
    profile: ProfileField[];
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [confirmDelete, setConfirmDelete] = useState(false);
    const base = `/admin/primarschulgemeinden/${municipality.id}`;
    const form = useForm({
        name: municipality.name,
        contact_email: municipality.contact_email,
        contact_phone: municipality.contact_phone,
        has_agreement: municipality.has_agreement,
        agreement_signed_on: municipality.agreement_signed_on,
        agreement_location: municipality.agreement_location,
        platform_id: municipality.platform_id,
        archived: municipality.archived,
        sort_order: String(municipality.sort_order),
        lock_version: municipality.lock_version,
    });
    const columns = useForm({
        columns: Object.fromEntries(
            profile.map((f) => [f.key, f.column]),
        ) as Record<string, string>,
        lock_version: municipality.lock_version,
    });
    const groups = Array.from(new Set(profile.map((f) => f.group)));

    return (
        <AdministrationLayout>
            <Head title={`Administration – ${municipality.name}`} />
            <p>
                <Link
                    href="/admin/primarschulgemeinden"
                    className="text-sm underline underline-offset-4"
                >
                    Zurück zu den Primarschulgemeinden
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                {municipality.name}
            </h1>
            <UserAdminTabs />
            {errors.lock_version || errors.municipality ? (
                <Alert variant="destructive">
                    {errors.lock_version ?? errors.municipality}
                </Alert>
            ) : null}

            <section aria-labelledby="angaben" className="flex flex-col gap-3">
                <h2 id="angaben" className="text-lg font-semibold">
                    Angaben
                </h2>
                <form
                    className="flex max-w-xl flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(base, { preserveScroll: true });
                    }}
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
                    <Field
                        label="Plattform-ID (Connect)"
                        error={form.errors.platform_id}
                        hint="Leer lassen, bis EduKSX-Connect die Gemeinde führt."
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
                    <div>
                        <Button type="submit" loading={form.processing}>
                            Speichern
                        </Button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="profil" className="flex flex-col gap-3">
                <h2 id="profil" className="text-lg font-semibold">
                    Import-Profil
                </h2>
                <p className="text-sm text-muted-foreground">
                    Spaltennamen der Liste dieser Gemeinde je Feld; der Import
                    schlägt die Zuordnung damit vor. Keine Werte.
                </p>
                <form
                    className="flex max-w-xl flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        columns.put(`${base}/import-profil`, {
                            preserveScroll: true,
                        });
                    }}
                >
                    {groups.map((group) => (
                        <fieldset key={group} className="flex flex-col gap-3">
                            <legend className="font-semibold">{group}</legend>
                            {profile
                                .filter((f) => f.group === group)
                                .map((f) => (
                                    <Field
                                        key={f.key}
                                        label={f.label}
                                        error={
                                            (
                                                columns.errors as Record<
                                                    string,
                                                    string
                                                >
                                            )[`columns.${f.key}`]
                                        }
                                    >
                                        <Input
                                            value={
                                                columns.data.columns[f.key] ??
                                                ''
                                            }
                                            maxLength={120}
                                            onChange={(e) =>
                                                columns.setData('columns', {
                                                    ...columns.data.columns,
                                                    [f.key]: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                ))}
                        </fieldset>
                    ))}
                    <div>
                        <Button type="submit" loading={columns.processing}>
                            Import-Profil speichern
                        </Button>
                    </div>
                </form>
            </section>

            {municipality.can_delete ? (
                <section
                    aria-labelledby="loeschen"
                    className="flex flex-col gap-3"
                >
                    <h2 id="loeschen" className="text-lg font-semibold">
                        Löschen
                    </h2>
                    <div>
                        <Button
                            variant="destructive"
                            onClick={() => setConfirmDelete(true)}
                        >
                            Gemeinde löschen
                        </Button>
                    </div>
                </section>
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
        </AdministrationLayout>
    );
}
