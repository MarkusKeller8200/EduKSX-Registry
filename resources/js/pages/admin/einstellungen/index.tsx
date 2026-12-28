import { Head, useForm } from '@inertiajs/react';
import { Alert, Checkbox, Field, Input, Textarea } from '@eduksx/ui';
import { ChoiceGroup } from '@/components/choice-group';
import { LogoFields, type Logos } from '@/components/logo-fields';
import SettingsTabs from '@/components/settings-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { SaveButton } from '@/components/save-button';
import { useStoredValues } from '@/hooks/use-stored-values';
import { keepTyping } from '@/lib/after-save';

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
    source: 'default' | 'administration' | 'environment';
    source_label: string;
    locked: boolean;
};

type Group = { id: string; label: string; settings: Setting[] };

/**
 * Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Rubrik «Stufenübertritt» (Tage als TT.MM., #313)
 * und Angaben der Schule. Gespeichert werden nur Abweichungen von der Vorgabe; jede Änderung steht im Sicherheitsprotokoll. Die Regeln
 * (Format, Bereich, Pflicht) prüft der Server.
 *
 * Alles rund um Mails (Verbindungen, Absender, Versand nach Mailart, Vorlagen) steht seit #315 unter
 * Administration › Mail - Kommunikation.
 */
export default function SettingsIndex({
    groups,
    logos,
    logo_group: logoGroup,
}: {
    groups: Group[];
    logos: Logos;
    /** Rubrik, in der die Logos stehen */
    logo_group: string;
}) {
    return (
        <AdministrationLayout>
            <Head title="Administration – Einstellungen" />
            <SettingsForm groups={groups} logos={logos} logoGroup={logoGroup} />
        </AdministrationLayout>
    );
}

/** Werte des Formulars aus dem gespeicherten Stand */
function storedValues(groups: Group[]): { values: Record<string, string> } {
    return {
        values: Object.fromEntries(
            groups.flatMap((group) =>
                group.settings.map((s) => [s.key, String(s.value ?? '')]),
            ),
        ),
    };
}

function SettingsForm({
    groups,
    logos,
    logoGroup,
}: {
    groups: Group[];
    logos: Logos;
    logoGroup: string;
}) {
    const stored = storedValues(groups);
    const form = useForm<{ values: Record<string, string> }>(stored);
    useStoredValues(form, stored);
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <PageBand
                title="Einstellungen"
                actions={
                    groups.length > 0 ? (
                        <SaveButton
                            changed={form.isDirty}
                            type="submit"
                            form="einstellungen"
                            loading={form.processing}
                        >
                            Einstellungen speichern
                        </SaveButton>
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
                    form.put('/admin/einstellungen', {
                        preserveScroll: true,
                        onSuccess: keepTyping(form, (props) =>
                            storedValues(props.groups as Group[]),
                        ),
                    });
                }}
            >
                {groups.map((group, index) => (
                    <PageSection
                        key={group.label}
                        id={group.id}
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
                        {group.label === logoGroup ? (
                            <div id="logos" className="scroll-mt-24">
                                <LogoFields
                                    logos={logos}
                                    base="/admin/einstellungen"
                                    owner="school"
                                />
                            </div>
                        ) : null}
                    </PageSection>
                ))}
            </form>
        </>
    );
}

/** Hinweis eines Felds mit Stand und, wenn abweichend, der Vorgabe. */
function SettingHint({ setting }: { setting: Setting }) {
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
