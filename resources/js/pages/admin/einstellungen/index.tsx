import { Head, router, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import {
    Alert,
    Button,
    Checkbox,
    Field,
    Input,
    MailConnections,
    Textarea,
} from '@eduksx/ui';
import { ChoiceGroup } from '@/components/choice-group';
import MailRoutes from '@/components/mail-routes';
import type { MailRoute, MailRouteOption } from '@/components/mail-routes';
import SettingsTabs from '@/components/settings-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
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
    /** Auswahl bei Typ choice */
    options: { value: string; label: string }[];
    required: boolean;
    /** mehrzeilig (Textfeld), z. B. Vorlage der Einladung (#157) */
    multiline?: boolean;
    value: string | number | boolean;
    default: string | number | boolean;
    source: 'default' | 'administration' | 'environment' | 'connection';
    source_label: string;
    locked: boolean;
};

type Group = { label: string; settings: Setting[] };

type Mail = {
    endpoint: string;
    locked: boolean;
    /** zweiter Faktor frisch bestätigt (wie EnsureRecentTwoFactor) */
    step_up_fresh: boolean;
    /** Bestätigung mit Rückkehr zum Abschnitt «E-Mail-Versand» */
    step_up_url: string;
    /** erlaubte Domains für Absender, Antwortadresse und Testmail; leer = alle */
    allowed_domains: string[];
    /** Vorschlag für den Empfänger der Testmail: Adresse der angemeldeten Person */
    test_recipient: string;
    /** Bezeichnung der Gruppe mit dem Absender aus den Einstellungen */
    sender_group: string;
    /** Versand nach Mailart (#131) */
    routes: MailRoute[];
    route_options: MailRouteOption[];
    routes_url: string;
};

/** Teile der Seite, die nach einer Änderung am E-Mail-Versand neu geladen werden (Absendersperre). */
const RELOAD_AFTER_MAIL_CHANGE = ['groups', 'mail'];

/**
 * Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Rubrik «Stufenübertritt» (Tage als TT.MM., #313)
 * und Absender der Mails. Gespeichert werden nur Abweichungen von der Vorgabe; jede Änderung steht im Sicherheitsprotokoll. Die Regeln
 * (Format, Bereich, Pflicht) prüft der Server.
 *
 * Abschnitt «E-Mail-Versand» (#107, #108) ausserhalb des Formulars: `MailConnections` von `@eduksx/ui` mit eigenen
 * Anfragen (JSON) an die Endpunkte von registry; Änderungen und Testmail verlangen eine frische Bestätigung. Nach jeder
 * Änderung lädt die Seite `groups` und `mail` nach; das Formular wird dann mit den neuen Werten aufgebaut.
 */
export default function SettingsIndex({
    groups,
    mail,
}: {
    groups: Group[];
    mail: Mail;
}) {
    const mailClient = useMemo(
        () =>
            createRegistryMailClient(mail.endpoint, {
                onChanged: () =>
                    router.reload({ only: RELOAD_AFTER_MAIL_CHANGE }),
            }),
        [mail.endpoint],
    );
    // Formular neu aufbauen, wenn sich Werte oder Sperren ändern (z. B. Absender nach einer Testmail)
    const formKey = JSON.stringify(
        groups.map((group) =>
            group.settings.map((s) => [s.key, s.value, s.locked, s.source]),
        ),
    );

    return (
        <AdministrationLayout>
            <Head title="Administration – Einstellungen" />
            <SettingsForm key={formKey} groups={groups} />
            <PageSection
                id="e-mail-versand"
                number={groups.length + 1}
                title="E-Mail-Versand"
                description={
                    mail.locked ? undefined : (
                        <>
                            <p className="font-medium text-foreground">
                                So verschickt die Registry E-Mails
                            </p>
                            <ul className="flex list-disc flex-col gap-2 pl-5">
                                <li>
                                    Die Meldung «Versand noch nicht
                                    eingerichtet» betrifft nur die Verbindungen.
                                    Bis eine Standard-Verbindung geprüft ist,
                                    verschickt die Registry weiter über die
                                    Server-Einstellung (MAIL_*) mit dem Absender
                                    aus <span>«{mail.sender_group}»</span>.
                                </li>
                                <li>
                                    Erst eine erfolgreiche Testmail schaltet die
                                    Standard-Verbindung frei; jede Änderung
                                    verlangt eine neue Testmail.
                                </li>
                                <li>
                                    Ändern und Testmail nur mit frisch
                                    bestätigtem zweitem Faktor.
                                </li>
                                <li>
                                    Absender, Antwortadresse und Empfänger der
                                    Testmail:{' '}
                                    {mail.allowed_domains.length > 0
                                        ? `nur ${mail.allowed_domains.join(', ')}`
                                        : 'alle Domains (keine Einschränkung eingestellt)'}
                                    .
                                </li>
                            </ul>
                        </>
                    )
                }
                panel={false}
            >
                {mail.locked || mail.step_up_fresh ? null : (
                    <Alert
                        variant="warning"
                        title="Zum Ändern zuerst mit dem zweiten Faktor bestätigen"
                        action={
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.visit(mail.step_up_url)}
                            >
                                Jetzt bestätigen
                            </Button>
                        }
                    >
                        Danach geht es zurück zu diesem Abschnitt.
                    </Alert>
                )}
                <MailConnections
                    client={mailClient}
                    testRecipient={mail.test_recipient}
                />
                <MailRoutes
                    key={JSON.stringify([mail.routes, mail.route_options])}
                    routes={mail.routes}
                    options={mail.route_options}
                    url={mail.routes_url}
                    disabled={mail.locked || !mail.step_up_fresh}
                />
            </PageSection>
        </AdministrationLayout>
    );
}

function SettingsForm({ groups }: { groups: Group[] }) {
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
        <>
            <PageBand
                title="Einstellungen"
                actions={
                    groups.length > 0 ? (
                        <Button
                            type="submit"
                            form="einstellungen"
                            loading={form.processing}
                        >
                            Einstellungen speichern
                        </Button>
                    ) : null
                }
            />
            <SettingsTabs />
            {errors.values ? (
                <Alert variant="destructive">{errors.values}</Alert>
            ) : null}
            <form
                id="einstellungen"
                className="flex flex-col gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put('/admin/einstellungen', { preserveScroll: true });
                }}
            >
                {groups.map((group, index) => (
                    <PageSection
                        key={group.label}
                        id={`gruppe-${index}`}
                        number={index + 1}
                        title={group.label}
                        columns={1}
                    >
                        {group.settings.map((setting) => {
                            const update = (value: string) =>
                                form.setData('values', {
                                    ...form.data.values,
                                    [setting.key]: value,
                                });
                            // Sek-Modell (#124): Schalter und Auswahl
                            if (setting.type === 'bool') {
                                return (
                                    <div
                                        key={setting.key}
                                        className="flex flex-col gap-1"
                                    >
                                        <Checkbox
                                            label={setting.label}
                                            checked={
                                                form.data.values[
                                                    setting.key
                                                ] === 'true'
                                            }
                                            disabled={setting.locked}
                                            onChange={(e) =>
                                                update(
                                                    e.target.checked
                                                        ? 'true'
                                                        : 'false',
                                                )
                                            }
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            <SettingHint setting={setting} />
                                        </p>
                                        {errors[setting.key] ? (
                                            <p className="text-sm text-destructive">
                                                {errors[setting.key]}
                                            </p>
                                        ) : null}
                                    </div>
                                );
                            }
                            if (setting.type === 'choice') {
                                return (
                                    <div
                                        key={setting.key}
                                        className="flex flex-col gap-1"
                                    >
                                        <ChoiceGroup
                                            legend={setting.label}
                                            name={setting.key}
                                            value={
                                                form.data.values[setting.key] ??
                                                ''
                                            }
                                            options={setting.options}
                                            disabled={setting.locked}
                                            error={errors[setting.key]}
                                            onChange={update}
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            <SettingHint setting={setting} />
                                        </p>
                                    </div>
                                );
                            }

                            return (
                                <Field
                                    key={setting.key}
                                    label={
                                        setting.unit
                                            ? `${setting.label} (${setting.unit})`
                                            : setting.label
                                    }
                                    error={errors[setting.key]}
                                    hint={<SettingHint setting={setting} />}
                                    required={setting.required}
                                >
                                    {setting.multiline === true ? (
                                        <Textarea
                                            rows={14}
                                            maxLength={setting.max ?? undefined}
                                            readOnly={setting.locked}
                                            value={String(
                                                form.data.values[setting.key] ??
                                                    '',
                                            )}
                                            onChange={(e) =>
                                                update(e.target.value)
                                            }
                                        />
                                    ) : (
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
                                            value={
                                                form.data.values[setting.key] ??
                                                ''
                                            }
                                            onChange={(e) =>
                                                update(e.target.value)
                                            }
                                        />
                                    )}
                                </Field>
                            );
                        })}
                    </PageSection>
                ))}
            </form>
        </>
    );
}

/** Hinweis eines Felds mit Stand; Absender der Standard-Verbindung ohne «Vorgabe», mit Verweis auf den Abschnitt. */
function SettingHint({ setting }: { setting: Setting }) {
    if (setting.source === 'connection') {
        return (
            <>
                {setting.hint} Stand: {setting.source_label}.{' '}
                <a href="#e-mail-versand" className="underline">
                    Zum Abschnitt «E-Mail-Versand»
                </a>
            </>
        );
    }

    const text = `${setting.hint} Stand: ${setting.source_label}${
        setting.source !== 'default' &&
        String(setting.default) !== '' &&
        setting.multiline !== true
            ? `; Vorgabe ${defaultLabel(setting)}`
            : ''
    }`;

    // Vorgabe wie «31.03.» endet schon mit Punkt (#313)
    return <>{text.endsWith('.') ? text : `${text}.`}</>;
}

/** Vorgabe lesbar: Schalter als «ein/aus», Auswahl mit Bezeichnung. */
function defaultLabel(setting: Setting): string {
    if (setting.type === 'bool') {
        return setting.default === true ? 'ein' : 'aus';
    }
    const option = setting.options.find(
        (o) => o.value === String(setting.default),
    );

    return option ? option.label : String(setting.default);
}
