import { Head, useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input } from '@eduksx/ui';
import SettingsTabs from '@/components/settings-tabs';
import AdministrationLayout from '@/layouts/administration-layout';

type Setting = {
    key: string;
    label: string;
    type: 'int' | 'text' | 'email' | 'bool' | 'choice' | 'url' | 'secret';
    hint: string;
    unit: string | null;
    min: number | null;
    max: number | null;
    required: boolean;
    value: string | number | boolean;
    default: string | number | boolean;
    source: 'default' | 'administration' | 'environment';
    source_label: string;
    locked: boolean;
};

type Group = { label: string; settings: Setting[] };

/**
 * Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Vorgaben einer neuen Einschulung und Absender der
 * Mails. Gespeichert werden nur Abweichungen von der Vorgabe; jede Änderung steht im Sicherheitsprotokoll. Die Regeln
 * (Format, Bereich, Pflicht) prüft der Server.
 */
export default function SettingsIndex({ groups }: { groups: Group[] }) {
    const initial: Record<string, string> = {};
    for (const group of groups) {
        for (const setting of group.settings) {
            initial[setting.key] = String(setting.value ?? '');
        }
    }
    const form = useForm<{ values: Record<string, string> }>({
        values: initial,
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <AdministrationLayout>
            <Head title="Administration – Einstellungen" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Einstellungen
            </h1>
            <SettingsTabs />
            {errors.values ? (
                <Alert variant="destructive">{errors.values}</Alert>
            ) : null}
            <form
                className="flex max-w-2xl flex-col gap-8"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put('/admin/einstellungen', { preserveScroll: true });
                }}
            >
                {groups.map((group, index) => (
                    <section
                        key={group.label}
                        aria-labelledby={`gruppe-${index}`}
                        className="flex flex-col gap-4"
                    >
                        <h2
                            id={`gruppe-${index}`}
                            className="text-lg font-semibold"
                        >
                            {group.label}
                        </h2>
                        {group.settings.map((setting) => (
                            <Field
                                key={setting.key}
                                label={
                                    setting.unit
                                        ? `${setting.label} (${setting.unit})`
                                        : setting.label
                                }
                                error={errors[setting.key]}
                                hint={`${setting.hint} Stand: ${setting.source_label}${
                                    setting.source !== 'default' &&
                                    String(setting.default) !== ''
                                        ? `; Vorgabe ${String(setting.default)}`
                                        : ''
                                }.`}
                                required={setting.required}
                            >
                                <Input
                                    type={
                                        setting.type === 'int'
                                            ? 'number'
                                            : setting.type === 'email'
                                              ? 'email'
                                              : 'text'
                                    }
                                    min={setting.min ?? undefined}
                                    max={
                                        setting.type === 'int'
                                            ? (setting.max ?? undefined)
                                            : undefined
                                    }
                                    maxLength={
                                        setting.type === 'int'
                                            ? undefined
                                            : (setting.max ?? undefined)
                                    }
                                    readOnly={setting.locked}
                                    value={form.data.values[setting.key] ?? ''}
                                    onChange={(e) =>
                                        form.setData('values', {
                                            ...form.data.values,
                                            [setting.key]: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        ))}
                    </section>
                ))}
                <div>
                    <Button type="submit" loading={form.processing}>
                        Speichern
                    </Button>
                </div>
            </form>
        </AdministrationLayout>
    );
}
