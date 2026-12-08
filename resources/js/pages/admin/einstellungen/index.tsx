import { Head, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import { Alert, Button, Field, Input, MailConnections } from '@eduksx/ui';
import SettingsTabs from '@/components/settings-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import { createRegistryMailClient } from '@/lib/mail-client';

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
    source: 'default' | 'administration' | 'environment' | 'connection';
    source_label: string;
    locked: boolean;
};

type Group = { label: string; settings: Setting[] };

type Mail = { endpoint: string; locked: boolean };

/**
 * Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Vorgaben einer neuen Einschulung und Absender der
 * Mails. Gespeichert werden nur Abweichungen von der Vorgabe; jede Änderung steht im Sicherheitsprotokoll. Die Regeln
 * (Format, Bereich, Pflicht) prüft der Server.
 *
 * Abschnitt «E-Mail-Versand» (#107, #108) ausserhalb des Formulars: `MailConnections` von `@eduksx/ui` mit eigenen
 * Anfragen (JSON) an die Endpunkte von registry; Änderungen und Testmail verlangen eine frische Bestätigung.
 */
export default function SettingsIndex({
    groups,
    mail,
}: {
    groups: Group[];
    mail: Mail;
}) {
    const mailClient = useMemo(
        () => createRegistryMailClient(mail.endpoint),
        [mail.endpoint],
    );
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
            <section
                aria-labelledby="e-mail-versand"
                className="mt-10 flex flex-col gap-4"
            >
                <h2 id="e-mail-versand" className="text-lg font-semibold">
                    E-Mail-Versand
                </h2>
                {mail.locked ? null : (
                    <Alert variant="info" title="So versendet registry">
                        Ohne Standard-Verbindung gehen die E-Mails weiter über
                        die Einstellungen des Servers (MAIL_*) mit dem Absender
                        oben. Sobald eine Standard-Verbindung besteht, gehen
                        alle E-Mails über sie – auch bevor sie mit einer
                        Testmail geprüft ist; deshalb gleich nach dem Anlegen
                        prüfen. Absender, Antwortadresse und Empfänger der
                        Testmail nur aus den erlaubten Domains der Schule.
                        Änderungen und Testmail verlangen eine frische
                        Bestätigung mit dem zweiten Faktor.
                    </Alert>
                )}
                <MailConnections client={mailClient} />
            </section>
        </AdministrationLayout>
    );
}
