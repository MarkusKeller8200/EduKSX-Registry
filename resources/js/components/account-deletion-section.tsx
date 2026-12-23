import { useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Checkbox,
    Field,
    Input,
    RadioGroup,
} from '@eduksx/ui';
import { useState } from 'react';
import DeletionRequestTable from '@/components/deletion-request-table';
import { PageSection, TablePanel } from '@/components/page-layout';
import type { DeletionState } from '@/types/accounts';
import { formatDate } from '@/types/shared';

/**
 * Gesperrtes Konto löschen oder, nach einer Meldung aus EduKSX-Ident, mit Grund behalten (#436, #488). Frist, zweite Person und offene
 * Anträge prüft der Server.
 */
export default function AccountDeletionSection({
    base,
    deletion,
}: {
    base: string;
    deletion: DeletionState;
}) {
    const form = useForm({
        reference: '',
        reason: '',
        learner: false,
    });
    const [confirm, setConfirm] = useState<'loeschen' | 'behalten' | null>(
        null,
    );
    const blockReason =
        form.data.learner && deletion.learner
            ? deletion.learner.block_reason
            : deletion.block_reason;
    const possible = blockReason === null;
    const keepable = deletion.keep_reasons !== null && !form.data.learner;
    const learnerPossible = deletion.learner?.block_reason === null;
    const secondPerson = deletion.second_person || form.data.learner;
    const deleteLabel = secondPerson ? 'Löschung beantragen' : 'Konto löschen';

    const ask = (step: 'loeschen' | 'behalten') => {
        // ohne Geschäftsnummer kein Dialog: Fehler direkt am Feld
        if (form.data.reference.trim() === '') {
            form.setError(
                'reference',
                'Bitte die Geschäfts- oder Beschlussnummer angeben.',
            );
            return;
        }
        form.clearErrors('reference', 'reason');
        if (step === 'behalten' && form.data.reason === '') {
            form.setError('reason', 'Bitte wählen, weshalb das Konto bleibt.');
            return;
        }
        setConfirm(step);
    };

    return (
        <PageSection
            id="loeschen"
            title="Löschen"
            description={
                <p>
                    Ein gesperrtes Konto lässt sich ab{' '}
                    {formatDate(deletion.due_on)} löschen. Nachweise im
                    Sicherheitsprotokoll bleiben ohne Bezug zur Person erhalten.
                    {deletion.second_person
                        ? ' Dieses Konto hat oder hatte erweiterte Rechte: Eine zweite berechtigte Person muss die Löschung bestätigen.'
                        : ''}
                </p>
            }
            panel={false}
        >
            {deletion.last_org_admin ? (
                <Alert variant="warning">
                    Dieses Konto ist das letzte mit der Verwaltung der
                    Zuweisungen für das Sicherheitsprotokoll. Bitte vorher eine
                    andere Person dafür bestimmen.
                </Alert>
            ) : null}
            {deletion.request ? (
                <TablePanel>
                    <DeletionRequestTable requests={[deletion.request]} />
                </TablePanel>
            ) : !possible && !keepable && !learnerPossible ? (
                <Alert variant="info">{blockReason}</Alert>
            ) : (
                <form
                    className="flex max-w-xl flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (possible || keepable) {
                            ask(possible ? 'loeschen' : 'behalten');
                        }
                    }}
                >
                    {!possible ? (
                        <Alert variant="info">{blockReason}</Alert>
                    ) : null}
                    {learnerPossible ? (
                        <Checkbox
                            label="Das Konto gehört einer lernenden Person"
                            hint="Lernende erhalten kein Konto der Registry. Es wird ohne Wartezeit gelöscht; eine zweite berechtigte Person muss das bestätigen. Bitte auch die Funktion in EduKSX-Ident entziehen."
                            checked={form.data.learner}
                            onChange={(e) =>
                                form.setData('learner', e.target.checked)
                            }
                        />
                    ) : null}
                    {keepable && deletion.keep_reasons ? (
                        <RadioGroup
                            legend="Grund, falls das Konto bleibt"
                            hint="Die gesetzliche Grundlage bzw. das Verfahren steht im Geschäft."
                            name="reason"
                            value={form.data.reason}
                            onChange={(value) => form.setData('reason', value)}
                            error={form.errors.reason}
                            options={Object.entries(deletion.keep_reasons).map(
                                ([value, label]) => ({ value, label }),
                            )}
                        />
                    ) : null}
                    <Field
                        label="Geschäftsnummer"
                        error={form.errors.reference}
                        hint="Geschäfts- oder Beschlussnummer, keine Namen."
                        required
                    >
                        <Input
                            value={form.data.reference}
                            maxLength={50}
                            onChange={(e) =>
                                form.setData('reference', e.target.value)
                            }
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        {possible ? (
                            <Button
                                type="submit"
                                variant="destructive"
                                loading={form.processing}
                            >
                                {deleteLabel}
                            </Button>
                        ) : null}
                        {keepable ? (
                            <Button
                                type={possible ? 'button' : 'submit'}
                                variant="outline"
                                onClick={
                                    possible ? () => ask('behalten') : undefined
                                }
                            >
                                Konto behalten
                            </Button>
                        ) : null}
                    </div>
                </form>
            )}
            <AlertDialog
                open={confirm !== null}
                onOpenChange={(value) => (value ? null : setConfirm(null))}
                title={
                    confirm === 'behalten'
                        ? 'Konto behalten?'
                        : secondPerson
                          ? 'Löschung beantragen?'
                          : 'Konto endgültig löschen?'
                }
                description={
                    confirm === 'behalten'
                        ? 'Die Verknüpfung mit EduKSX-Ident wird gelöst, falls sie noch besteht; eine neue gibt danach eine andere Person der Administration frei. Das Konto bleibt gesperrt' +
                          (deletion.last_reopening === 'never'
                              ? '. Entsperren lässt es sich nicht mehr, weil auch das Öffnen nach Prüfung schon gebraucht ist; später bleibt nur die Löschung.'
                              : deletion.last_reopening === 'review'
                                ? '. Einfach entsperren lässt es sich nicht mehr, weil das letzte Öffnen schon gebraucht ist; ohne einen Grund für das Öffnen nach Prüfung bleibt später nur die Löschung.'
                                : ', bis Sie es entsperren. Tun Sie das nur, wenn die Person wieder eine Aufgabe an der Schule hat.') +
                          ' Nach 12 Monaten wird es wieder zur Prüfung vorgelegt.'
                        : secondPerson
                          ? 'Eine zweite berechtigte Person muss die Löschung bestätigen. Die Schulleitung erhält eine Mitteilung.'
                          : 'Das lässt sich nicht rückgängig machen. Die Schulleitung erhält eine Mitteilung.'
                }
                confirmLabel={
                    confirm === 'behalten'
                        ? 'Behalten'
                        : secondPerson
                          ? 'Beantragen'
                          : 'Endgültig löschen'
                }
                tone={confirm === 'behalten' ? 'default' : 'destructive'}
                onConfirm={() => {
                    const step = confirm;
                    setConfirm(null);
                    if (step !== null) {
                        form.post(`${base}/${step}`, {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                        });
                    }
                }}
            />
        </PageSection>
    );
}
