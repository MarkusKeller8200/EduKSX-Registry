import { useForm } from '@inertiajs/react';
import { Alert, Field, NativeSelect } from '@eduksx/ui';
import { SaveButton } from '@/components/save-button';
import { afterSave } from '@/lib/after-save';

export type MailRoute = {
    group: string;
    label: string;
    hint: string;
    /** gespeicherte Verbindung (ID), leer = Standard-Verbindung */
    value: string;
    routable: boolean;
    locked_reason: string | null;
    /** Weg, über den die Mails heute gehen */
    effective: string;
    /** gespeichert, aber nicht verwendbar */
    fallback: boolean;
};

export type MailRouteOption = { id: string; name: string };

/**
 * Versand nach Mailart (#131, Auflagen 550–553): je Mailart eine aktive, geprüfte Verbindung oder die
 * Standard-Verbindung. «Anmeldung und Konto» ist nie zuordenbar; Mails mit Zugangslinks nur ausserhalb der Produktion,
 * bis Auflage 286 umgesetzt ist. Der Server prüft alles; Speichern verlangt einen frisch bestätigten zweiten Faktor.
 */
export default function MailRoutes({
    routes,
    options,
    url,
    disabled,
}: {
    routes: MailRoute[];
    options: MailRouteOption[];
    url: string;
    disabled: boolean;
}) {
    const initial: Record<string, string> = {};
    for (const route of routes) {
        if (route.routable) {
            initial[route.group] = route.value;
        }
    }
    const form = useForm<{ routes: Record<string, string> }>({
        routes: initial,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const editable = routes.some((route) => route.routable) && !disabled;

    return (
        <section
            aria-labelledby="versand-nach-mailart"
            className="mt-6 flex max-w-2xl flex-col gap-4"
        >
            <h3
                id="versand-nach-mailart"
                className="scroll-mt-4 text-base font-semibold"
            >
                Versand nach Mailart
            </h3>
            <p className="text-sm text-muted-foreground">
                Ist die gewählte Verbindung inaktiv, ungeprüft oder gelöscht,
                versendet die Registry über die Standard-Verbindung, sonst über
                die Server-Einstellung. Zur Wahl stehen nur aktive, geprüfte
                Verbindungen.
            </p>
            {errors.routes ? (
                <Alert variant="destructive">{errors.routes}</Alert>
            ) : null}
            <form
                className="flex flex-col gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(url, {
                        preserveScroll: true,
                        onSuccess: afterSave(form),
                    });
                }}
            >
                {routes.map((route) => {
                    const current = route.routable
                        ? (form.data.routes[route.group] ?? '')
                        : '';
                    const known =
                        current === '' ||
                        options.some((option) => option.id === current);

                    return (
                        <Field
                            key={route.group}
                            label={route.label}
                            error={errors[`routes.${route.group}`]}
                            disabled={!route.routable || disabled}
                            hint={
                                <>
                                    {route.hint} {route.locked_reason ?? ''}
                                    <br />
                                    Heute: {route.effective}
                                    {route.fallback
                                        ? ' (die gewählte Verbindung ist nicht verwendbar)'
                                        : ''}
                                    .
                                </>
                            }
                        >
                            <NativeSelect
                                value={current}
                                disabled={!route.routable || disabled}
                                onChange={(e) =>
                                    form.setData('routes', {
                                        ...form.data.routes,
                                        [route.group]: e.target.value,
                                    })
                                }
                            >
                                <option value="">Standard-Verbindung</option>
                                {known ? null : (
                                    <option value={current}>
                                        nicht verwendbar
                                    </option>
                                )}
                                {options.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    );
                })}
                {editable ? (
                    <div>
                        <SaveButton
                            changed={form.isDirty}
                            type="submit"
                            loading={form.processing}
                        >
                            Zuordnung speichern
                        </SaveButton>
                    </div>
                ) : null}
            </form>
        </section>
    );
}
