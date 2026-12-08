import { Head, Link, useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import AdminLayout from '@/layouts/admin-layout';

type ProfileField = {
    key: string;
    label: string;
    group: string;
    column: string;
};

/**
 * Schulen erfassen › Gemeinde › Importprofil (#44, #158, Auflage 97): Spaltennamen der Liste je Feld, keine Werte.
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
            <p>
                <Link
                    href={base}
                    className="text-sm underline underline-offset-4"
                >
                    Zurück zu {municipality.name}
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                Importprofil {municipality.name}
            </h1>
            <section aria-labelledby="profil" className="flex flex-col gap-3">
                <h2 id="profil" className="sr-only">
                    Spalten je Feld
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
        </AdminLayout>
    );
}
