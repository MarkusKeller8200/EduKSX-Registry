import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import DeliveryReviewTable from '@/components/delivery-review-table';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import type { DeliveryReviewRow } from '@/types/accounts';
import type { SharedProps } from '@/types/shared';

type Props = {
    municipality: { id: string; name: string };
    groups: { value: string; label: string }[];
    deliveries: {
        id: string;
        name: string;
        /** `blocked`: weshalb das Konto keine Freigabe erhalten kann */
        accounts: { id: string; name: string; blocked: string | null }[];
    }[];
    grants: DeliveryReviewRow[];
    request_days: number;
    role_model: boolean;
};

/** Schulgemeinde › Freigaben (#1031): geschützte Angaben in den Listen der Gemeinde je Konto beantragen und beenden. */
export default function DeliveryReviews({
    municipality,
    groups,
    deliveries,
    grants,
    request_days,
    role_model,
}: Props) {
    const base = `/verwaltung/schulen/${municipality.id}/freigaben`;
    const { errors: pageErrors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const form = useForm({
        delivery_id: deliveries[0]?.id ?? '',
        user_id: '',
        groups: [] as string[],
        mandate_reference: '',
        identity: false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const [ending, setEnding] = useState<DeliveryReviewRow | null>(null);
    const accounts =
        deliveries.find((d) => d.id === form.data.delivery_id)?.accounts ?? [];
    const blocked = accounts.filter((a) => a.blocked !== null);

    return (
        <AdminLayout>
            <Head title={`${municipality.name} – Freigaben für die Listen`} />
            <PageBand
                title="Freigaben für die Listen"
                back={{
                    href: `/verwaltung/schulen/${municipality.id}`,
                    label: municipality.name,
                }}
            />
            {pageErrors.request ? (
                <Alert variant="destructive">{pageErrors.request}</Alert>
            ) : null}
            <PageSection
                title="Anträge und Freigaben"
                description="Wer in der Schulverwaltung geschützte Angaben der eigenen Lieferung sehen oder als Excel-Datei speichern darf."
                panel={false}
            >
                <TablePanel>
                    <DeliveryReviewTable
                        caption="Anträge und Freigaben der laufenden Lieferungen"
                        reviews={grants}
                        onEnd={setEnding}
                    />
                </TablePanel>
            </PageSection>
            <PageSection
                title="Freigabe beantragen"
                description={`Eine zweite berechtigte Person bestätigt den Antrag innert ${request_days} Tagen unter Administration › Rollenanträge. Die Freigabe endet mit der Lieferung und mit jeder Änderung am Konto.`}
                columns={1}
            >
                {role_model ? (
                    <Alert>
                        Mit den Funktionen aus dem Rollenmodell ist diese
                        Freigabe noch nicht möglich.
                    </Alert>
                ) : deliveries.length === 0 ? (
                    <Alert>
                        Zurzeit ist keine Lieferung offen. Freigaben gelten nur
                        für eine offene Lieferung.
                    </Alert>
                ) : (
                    <form
                        className="flex max-w-prose flex-col gap-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(base, {
                                preserveScroll: true,
                                onSuccess: () => form.reset(),
                            });
                        }}
                    >
                        <Field label="Lieferung" error={errors.delivery_id}>
                            <NativeSelect
                                value={form.data.delivery_id}
                                onChange={(e) =>
                                    form.setData({
                                        ...form.data,
                                        delivery_id: e.target.value,
                                        user_id: '',
                                    })
                                }
                            >
                                {deliveries.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label="Konto" error={errors.user_id}>
                            <NativeSelect
                                required
                                value={form.data.user_id}
                                onChange={(e) =>
                                    form.setData('user_id', e.target.value)
                                }
                            >
                                <option value="">Bitte wählen</option>
                                {accounts.map((a) => (
                                    <option
                                        key={a.id}
                                        value={a.id}
                                        disabled={a.blocked !== null}
                                    >
                                        {a.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        {blocked.length > 0 ? (
                            <ul className="text-sm text-muted-foreground">
                                {blocked.map((a) => (
                                    <li key={a.id}>
                                        {a.name}: {a.blocked}
                                    </li>
                                ))}
                            </ul>
                        ) : null}
                        <fieldset className="flex flex-col gap-2">
                            <legend className="mb-2 text-sm font-medium">
                                Was braucht die Person, um die Lieferung zu
                                prüfen?
                            </legend>
                            {groups.map(({ value, label }) => (
                                <Checkbox
                                    key={value}
                                    label={label}
                                    checked={form.data.groups.includes(value)}
                                    onChange={(e) =>
                                        form.setData(
                                            'groups',
                                            e.target.checked
                                                ? [...form.data.groups, value]
                                                : form.data.groups.filter(
                                                      (v) => v !== value,
                                                  ),
                                        )
                                    }
                                />
                            ))}
                            {errors.groups ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {errors.groups}
                                </p>
                            ) : null}
                        </fieldset>
                        <Field
                            label="Geschäftsnummer"
                            hint="Nur die Nummer, keine Namen"
                            error={errors.mandate_reference}
                        >
                            <Input
                                required
                                maxLength={50}
                                value={form.data.mandate_reference}
                                onChange={(e) =>
                                    form.setData(
                                        'mandate_reference',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <div>
                            <Checkbox
                                label="Ich habe über einen zweiten Weg, zum Beispiel am Telefon, geprüft, dass die Anfrage von dieser Person kommt."
                                checked={form.data.identity}
                                onChange={(e) =>
                                    form.setData('identity', e.target.checked)
                                }
                            />
                            {errors.identity ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {errors.identity}
                                </p>
                            ) : null}
                        </div>
                        <div>
                            <Button type="submit" loading={form.processing}>
                                Beantragen
                            </Button>
                        </div>
                    </form>
                )}
            </PageSection>
            <AlertDialog
                open={ending !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEnding(null);
                    }
                }}
                title={
                    ending?.can_end
                        ? 'Freigabe beenden?'
                        : 'Antrag zurückziehen?'
                }
                description={
                    ending?.can_end
                        ? `${ending.name} sieht die geschützten Angaben ab sofort nicht mehr. Für eine neue Freigabe braucht es wieder zwei Personen.`
                        : `Der Antrag für ${ending?.name ?? ''} gilt danach nicht mehr.`
                }
                confirmLabel={ending?.can_end ? 'Beenden' : 'Zurückziehen'}
                onConfirm={() => {
                    if (ending !== null) {
                        router.delete(`${base}/${ending.id}`, {
                            preserveScroll: true,
                        });
                    }
                    setEnding(null);
                }}
            />
        </AdminLayout>
    );
}
