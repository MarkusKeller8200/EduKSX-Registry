import { Head, useForm } from '@inertiajs/react';
import { Field, Input } from '@eduksx/ui';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { SaveButton } from '@/components/save-button';

type ProfileField = {
    key: string;
    label: string;
    group: string;
    column: string;
};

/**
 * Schulgemeinde › Bearbeiten › Importprofil (#44, #158, Auflage 97): Spaltennamen der Liste je Feld, keine Werte.
 * Eigene Unterseite, weil das Profil nur beim Import gebraucht wird.
 */
export default function SchoolImportProfile({
    municipality,
    profile,
}: {
    municipality: { id: string; name: string; lock_version: number };
    profile: ProfileField[];
}) {
    const base = `/verwaltung/schulen/${municipality.id}`;
    const columns = useForm({
        columns: Object.fromEntries(
            profile.map((f) => [f.key, f.column]),
        ) as Record<string, string>,
        lock_version: municipality.lock_version,
    });
    const groups = Array.from(new Set(profile.map((f) => f.group)));

    return (
        <AdminLayout>
            <Head title={`Importprofil – ${municipality.name}`} />
            <PageBand
                title={`Importprofil ${municipality.name}`}
                back={{ href: base, label: `Zurück zu ${municipality.name}` }}
                actions={
                    <SaveButton
                        changed={columns.isDirty}
                        type="submit"
                        form="import-profil"
                        loading={columns.processing}
                    >
                        Import-Profil speichern
                    </SaveButton>
                }
            >
                <strong className="font-medium text-foreground">
                    Hier müssen Sie nichts ausfüllen.
                </strong>{' '}
                Die Registry merkt sich beim Import, wie die Spalten in der
                Liste dieser Schulgemeinde heissen, sobald Sie die Zuordnung
                bestätigen, und schlägt sie beim nächsten Mal vor. Von Hand nur
                zum Korrigieren oder Vorgeben. Nur Spaltennamen, keine Angaben
                zu Kindern.
            </PageBand>
            <form
                id="import-profil"
                className="flex flex-col gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    columns.put(`${base}/import-profil`, {
                        preserveScroll: true,
                        // neuen Stand übernehmen, sonst meldet das nächste Speichern hier einen Konflikt
                        onSuccess: ({ props }) =>
                            columns.setData(
                                'lock_version',
                                (
                                    props as unknown as {
                                        municipality: { lock_version: number };
                                    }
                                ).municipality.lock_version,
                            ),
                    });
                }}
            >
                {groups.map((group, index) => (
                    <PageSection
                        key={group}
                        number={index + 1}
                        title={group}
                        description="Spaltenname in der Liste der Schulgemeinde."
                        columns={1}
                    >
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
                                            columns.data.columns[f.key] ?? ''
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
                    </PageSection>
                ))}
            </form>
        </AdminLayout>
    );
}
