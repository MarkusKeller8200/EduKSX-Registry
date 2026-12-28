import { Head, Link, useForm } from '@inertiajs/react';
import { Alert, Button, Field, Input, NativeSelect } from '@eduksx/ui';
import type { FormEvent } from 'react';
import {
    PORTAL_BUTTON,
    PortalNote,
    PortalPanel,
} from '@/components/parent-portal';
import ParentLayout from '@/layouts/parent-layout';

type Fields = {
    first_name: string;
    last_name: string;
    relationship_type: string;
    street_address: string;
    postal_code: string;
    locality: string;
    mobile_phone: string;
    phone: string;
};

const OPTIONAL = [
    {
        name: 'street_address',
        label: 'Strasse und Nummer',
        type: 'text',
        max: 200,
        fill: 'street-address',
    },
    {
        name: 'postal_code',
        label: 'PLZ',
        type: 'text',
        max: 10,
        fill: 'postal-code',
    },
    {
        name: 'locality',
        label: 'Ort',
        type: 'text',
        max: 100,
        fill: 'address-level2',
    },
    {
        name: 'mobile_phone',
        label: 'Telefon mobil',
        type: 'tel',
        max: 40,
        fill: 'tel',
    },
    {
        name: 'phone',
        label: 'Telefon privat',
        type: 'tel',
        max: 40,
        fill: 'tel-national',
    },
] as const;

/**
 * Angaben der eingeladenen zweiten Person (#846, U122, Auflage 2219): nur zu ihr selbst, nichts zum Kind oder zur einladenden Person. Die
 * E-Mail-Adresse ist fest: An sie ging der Link. Das Sekretariat prüft alles.
 */
export default function PersonInvitationForm({
    person,
    relationships,
    minutes,
}: {
    person: { first_name: string; last_name: string; email: string };
    relationships: { value: string; label: string }[];
    minutes: number;
}) {
    const form = useForm<Fields>({
        first_name: person.first_name,
        last_name: person.last_name,
        relationship_type: '',
        street_address: '',
        postal_code: '',
        locality: '',
        mobile_phone: '',
        phone: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const failed = errors.invitation ?? errors.second ?? errors.email;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/eltern/einladung/angaben', { preserveScroll: 'errors' });
    };

    return (
        <ParentLayout
            hero={{
                title: 'Ihre Angaben für die Schule',
                subtitle: 'Bitte nur Angaben zu Ihnen selbst eintragen.',
            }}
        >
            <Head title="Ihre Angaben – Zugang Übertritt" />
            <PortalPanel title="Angaben zu Ihnen">
                <PortalNote>
                    <p>
                        Die Schule braucht Ihre Angaben, um zu prüfen, ob Sie
                        erziehungsberechtigt sind, und um Sie zu erfassen. Die
                        Person, die Sie eingeladen hat, sieht nicht, was Sie
                        hier eintragen. Sind Sie erfasst und wohnen beide an der
                        gleichen Adresse, sieht sie Ihren Namen und Ihre
                        E-Mail-Adresse.
                    </p>
                    <p>
                        Mehr dazu steht unter{' '}
                        <Link
                            href="/datenschutz"
                            className="underline underline-offset-4"
                        >
                            Datenschutz
                        </Link>
                        .
                    </p>
                    <p>
                        Sie haben {minutes} Minuten Zeit, danach öffnen Sie
                        bitte den Link nochmals.
                    </p>
                </PortalNote>
                {failed ? (
                    <Alert variant="destructive" announce>
                        {failed}
                    </Alert>
                ) : null}
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Vorname"
                            error={errors.first_name}
                            required
                        >
                            <Input
                                autoComplete="given-name"
                                maxLength={100}
                                value={form.data.first_name}
                                onChange={(e) =>
                                    form.setData('first_name', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Name" error={errors.last_name} required>
                            <Input
                                autoComplete="family-name"
                                maxLength={100}
                                value={form.data.last_name}
                                onChange={(e) =>
                                    form.setData('last_name', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Beziehung zum Kind"
                            error={errors.relationship_type}
                            required
                        >
                            <NativeSelect
                                value={form.data.relationship_type}
                                placeholder="Bitte wählen"
                                onChange={(e) =>
                                    form.setData(
                                        'relationship_type',
                                        e.target.value,
                                    )
                                }
                            >
                                {relationships.map((r) => (
                                    <option key={r.value} value={r.value}>
                                        {r.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            label="E-Mail"
                            hint="An diese Adresse ging der Link."
                        >
                            <Input type="email" value={person.email} readOnly />
                        </Field>
                        {OPTIONAL.map((field) => (
                            <Field
                                key={field.name}
                                label={`${field.label} (freiwillig)`}
                                error={errors[field.name]}
                            >
                                <Input
                                    type={field.type}
                                    autoComplete={field.fill}
                                    maxLength={field.max}
                                    value={form.data[field.name]}
                                    onChange={(e) =>
                                        form.setData(field.name, e.target.value)
                                    }
                                />
                            </Field>
                        ))}
                    </div>
                    <Button
                        type="submit"
                        size="lg"
                        className={`${PORTAL_BUTTON} self-start`}
                        loading={form.processing}
                    >
                        Angaben senden
                    </Button>
                </form>
            </PortalPanel>
        </ParentLayout>
    );
}
