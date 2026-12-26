import { useForm } from '@inertiajs/react';
import { Alert, Button, Dialog, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import { InitialPasswordField } from '@/components/initial-password-field';

const EMPTY = { name: '', email: '', initial_password: '' };

/** Konto der Schulverwaltung einer Primarschulgemeinde direkt anlegen (#593), neben der Einladung per E-Mail. */
export function DirectPrimaryAccount({
    municipality,
    disabledReason,
    assignmentsOnly,
}: {
    municipality: {
        id: string;
        name: string;
        invite_domain: string | null;
        will_be_admin: boolean;
    };
    /** Warum es gerade nicht geht; dann ist der Knopf inaktiv */
    disabledReason: string | null;
    assignmentsOnly: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm(EMPTY);
    // Fehler ohne eigenes Feld (z. B. Testmodus)
    const accountError = (form.errors as Record<string, string | undefined>)
        .account;
    const close = () => {
        setOpen(false);
        // nicht reset(): Nach dem Anlegen wären die Angaben samt Startpasswort der vorigen Person die Vorgabe
        form.setData(EMPTY);
        form.clearErrors();
    };

    return (
        <>
            <Button
                variant="outline"
                aria-label={`Konto für ${municipality.name} direkt anlegen`}
                disabled={disabledReason !== null}
                title={disabledReason ?? undefined}
                onClick={() => setOpen(true)}
            >
                Konto anlegen …
            </Button>
            <Dialog
                open={open}
                onOpenChange={(value) => (value ? setOpen(true) : close())}
                title={`Konto für ${municipality.name} anlegen`}
                description="Die Person erhält eine E-Mail und bestätigt damit ihre Adresse. Dabei gibt sie das Startpasswort ein und setzt ein eigenes. Erst dann ist das Konto aktiv."
                footer={
                    <>
                        <Button variant="outline" onClick={close}>
                            Abbrechen
                        </Button>
                        <Button
                            loading={form.processing}
                            onClick={() =>
                                form.post(
                                    `/verwaltung/schulen/${municipality.id}/konten`,
                                    { preserveScroll: true, onSuccess: close },
                                )
                            }
                        >
                            Konto anlegen
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {assignmentsOnly ? (
                        <Alert variant="info">
                            Eine neue Person kann erst liefern, wenn der
                            Organisations-Admin ihr eine Funktion gibt.
                        </Alert>
                    ) : null}
                    {municipality.will_be_admin ? (
                        <Alert variant="info">
                            Die Gemeinde hat noch keine Person mit Admin. Diese
                            Person wird Admin und kann weitere Personen ihrer
                            Gemeinde erfassen; diese bestätigen Sie hier.
                        </Alert>
                    ) : null}
                    <Field label="Name" error={form.errors.name} required>
                        <Input
                            autoComplete="off"
                            maxLength={120}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail (Benutzername)"
                        error={form.errors.email}
                        hint={`Persönliche Adresse der Schulverwaltung in der Domain ${municipality.invite_domain ?? ''}, keine private Adresse.`}
                        required
                    >
                        <Input
                            type="email"
                            autoComplete="off"
                            maxLength={254}
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <InitialPasswordField
                        value={form.data.initial_password}
                        error={form.errors.initial_password}
                        onChange={(value) =>
                            form.setData('initial_password', value)
                        }
                    />
                    <p className="text-sm text-muted-foreground">
                        Die Liste liefert die Person erst nach einer Einladung.
                        Laden Sie sie ein, bevor sie ihre Adresse bestätigt hat,
                        gilt statt des Startpassworts der Link aus der
                        Einladung.
                    </p>
                    {accountError !== undefined ? (
                        <Alert variant="destructive">{accountError}</Alert>
                    ) : null}
                </div>
            </Dialog>
        </>
    );
}
