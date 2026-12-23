import { useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import type { IdentLinkState, IdentRequest } from '@/types/accounts';

/** Die gelöste Anmeldung gehörte zu einem anderen Konto: dafür freigeben, eine zweite Person stimmt zu (#477, VK4 d). */
export function IdentOtherAccount({
    base,
    ident,
}: {
    base: string;
    ident: IdentLinkState;
}) {
    const form = useForm({ konto: '' });
    const [confirm, setConfirm] = useState(false);
    const chosen = ident.targets.find((t) => t.id === form.data.konto);

    return (
        <details>
            <summary className="cursor-pointer font-semibold">
                Die Anmeldung gehörte zu einem anderen Konto
            </summary>
            {ident.targets.length === 0 ? (
                <p className="mt-2">
                    Kein anderes Konto kommt infrage. Es muss offen sein, ein
                    eigenes Passwort mit zweitem Faktor haben und darf noch
                    nicht verknüpft sein.
                </p>
            ) : (
                <form
                    className="mt-2 flex flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        setConfirm(true);
                    }}
                >
                    <Field
                        label="Richtiges Konto"
                        error={form.errors.konto}
                        hint="Eine zweite Person der Administration stimmt genau diesem Konto zu. Danach bestätigt es die Person selbst."
                        required
                    >
                        <NativeSelect
                            value={form.data.konto}
                            onChange={(e) =>
                                form.setData('konto', e.target.value)
                            }
                        >
                            <option value="">Bitte wählen</option>
                            {ident.targets.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {`${t.name} (${t.email})`}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <div>
                        <Button
                            type="submit"
                            variant="outline"
                            loading={form.processing}
                        >
                            Für dieses Konto freigeben
                        </Button>
                    </div>
                </form>
            )}
            <AlertDialog
                open={confirm}
                onOpenChange={setConfirm}
                title="Für das andere Konto freigeben?"
                description={`Die gelöste Anmeldung bei EduKSX-Ident lässt sich danach 7 Tage lang nur mit «${chosen?.name ?? ''}» verknüpfen, sobald eine zweite Person zustimmt. Dieses Konto hier bleibt gesperrt für neue Verknüpfungen. Rechte und Einträge gehen nicht über. Bitte vorher klären, wem die Anmeldung gehört.`}
                confirmLabel="Freigeben"
                onConfirm={() => {
                    setConfirm(false);
                    form.post(`${base}/ident-anderes-konto`, {
                        preserveScroll: true,
                    });
                }}
            />
        </details>
    );
}

/** Zweite Person: Code der Person prüfen, dann ein neues Konto freigeben oder dem genannten anderen zustimmen (#477, VK4 b). */
export function IdentDecision({
    base,
    ident,
    request,
}: {
    base: string;
    ident: IdentLinkState;
    request: IdentRequest | null;
}) {
    const form = useForm({ code: '' });
    const [confirm, setConfirm] = useState(false);
    // Nach dem Prüfen geänderter Code: zuerst wieder prüfen
    const [checked, setChecked] = useState('');
    const found = request && checked === form.data.code ? request : null;
    const target = found?.target ?? null;
    const decidable = found?.previous && (target !== null || ident.new_account);

    return (
        <div className="flex flex-col gap-4">
            <form
                className="flex flex-col gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    const code = form.data.code;
                    form.post(`${base}/ident-anfrage`, {
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => setChecked(code),
                    });
                }}
            >
                <Field
                    label="Code der Person"
                    error={form.errors.code}
                    hint="Die Person fordert ihn bei der Anmeldung mit EduKSX-Ident an. Bitte vorher persönlich oder telefonisch prüfen, wer sie ist."
                    required
                >
                    <Input
                        value={form.data.code}
                        maxLength={20}
                        autoComplete="off"
                        spellCheck={false}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        loading={form.processing}
                    >
                        Code prüfen
                    </Button>
                </div>
            </form>
            <div role="status">
                {found && !found.previous ? (
                    <Alert variant="warning">
                        Der Code gehört nicht zur gelösten Anmeldung dieses
                        Kontos. Damit lässt sich nichts freigeben. Bitte mit der
                        Person klären, mit welchem Konto sie sich bei
                        EduKSX-Ident angemeldet hat.
                    </Alert>
                ) : found && !decidable ? (
                    <Alert variant="info">
                        Der Code gehört zur gelösten Anmeldung dieses Kontos.
                        Ein neues Konto lässt sich dafür nicht freigeben: Neue
                        Konten aus EduKSX-Ident sind nicht eingeschaltet oder
                        für dieses Konto nicht vorgesehen. Die Person bestätigt
                        das bisherige Konto selbst.
                    </Alert>
                ) : found ? (
                    <Alert variant="info">
                        {`Der Code gehört zur gelösten Anmeldung dieses Kontos. Entscheiden können Sie bis ${found.expires_at} Uhr.${target ? ` Freigegeben ist das Konto «${target.name}» (${target.email}).` : ''}`}
                    </Alert>
                ) : null}
            </div>
            {decidable ? (
                <div>
                    <Button
                        variant={target ? 'default' : 'destructive'}
                        loading={form.processing}
                        onClick={() => setConfirm(true)}
                    >
                        {target
                            ? 'Dem anderen Konto zustimmen'
                            : 'Neues Konto freigeben'}
                    </Button>
                </div>
            ) : null}
            <AlertDialog
                open={confirm}
                onOpenChange={setConfirm}
                title={
                    target
                        ? `Verknüpfung mit «${target.name}» zustimmen?`
                        : 'Neues Konto freigeben?'
                }
                description={
                    target
                        ? 'Die Person bestätigt dieses Konto danach selbst mit Passwort und Code. Rechte und Einträge gehen nicht über. Beide Personen erhalten eine Mitteilung.'
                        : 'Nur, wenn dieses Konto und die Anmeldung derselben Person gehören; sonst das richtige andere Konto freigeben. Meldet sich die Person danach mit EduKSX-Ident an, entsteht ein neues Konto. Dieses hier wird dabei gesperrt, lässt sich nicht mehr öffnen und steht zur Prüfung der Löschung an. Rechte gehen nicht über. Die Person erhält eine Mitteilung.'
                }
                confirmLabel={target ? 'Zustimmen' : 'Freigeben'}
                tone={target ? 'default' : 'destructive'}
                onConfirm={() => {
                    setConfirm(false);
                    form.transform((data) => ({
                        ...data,
                        konto: target?.id ?? null,
                    }));
                    form.post(`${base}/ident-entscheid`, {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                        onFinish: () => form.transform((data) => data),
                    });
                }}
            />
        </div>
    );
}
