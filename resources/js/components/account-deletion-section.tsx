import { useForm } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Field, Input } from '@eduksx/ui';
import { useState } from 'react';
import DeletionRequestTable from '@/components/deletion-request-table';
import { PageSection, TablePanel } from '@/components/page-layout';
import type { DeletionState } from '@/types/accounts';
import { formatDate } from '@/types/shared';

/**
 * Gesperrtes Konto löschen oder, nach einer Meldung aus EduKSX-Ident, behalten (#436). Frist, zweite Person und offene
 * Anträge prüft der Server.
 */
export default function AccountDeletionSection({
    base,
    deletion,
    reportedByIdent,
}: {
    base: string;
    deletion: DeletionState;
    reportedByIdent: boolean;
}) {
    const form = useForm({ reference: '' });
    const [confirm, setConfirm] = useState<'loeschen' | 'behalten' | null>(
        null,
    );
    const possible = deletion.block_reason === null;
    const deleteLabel = deletion.second_person
        ? 'Löschung beantragen'
        : 'Konto löschen';

    const ask = (step: 'loeschen' | 'behalten') => {
        // ohne Geschäftsnummer kein Dialog: Fehler direkt am Feld
        if (form.data.reference.trim() === '') {
            form.setError(
                'reference',
                'Bitte die Geschäfts- oder Beschlussnummer angeben.',
            );
            return;
        }
        form.clearErrors('reference');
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
            ) : !possible && !reportedByIdent ? (
                <Alert variant="info">{deletion.block_reason}</Alert>
            ) : (
                <form
                    className="flex max-w-xl flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        ask(possible ? 'loeschen' : 'behalten');
                    }}
                >
                    {!possible ? (
                        <Alert variant="info">{deletion.block_reason}</Alert>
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
                        {reportedByIdent ? (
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
                        : deletion.second_person
                          ? 'Löschung beantragen?'
                          : 'Konto endgültig löschen?'
                }
                description={
                    confirm === 'behalten'
                        ? 'Die Verknüpfung mit EduKSX-Ident wird gelöst; eine neue gibt danach eine andere Person der Administration frei. Das Konto bleibt gesperrt, bis Sie es entsperren. Tun Sie das nur, wenn die Person wieder eine Aufgabe an der Schule hat.'
                        : deletion.second_person
                          ? 'Eine zweite berechtigte Person muss die Löschung bestätigen. Die Schulleitung erhält eine Mitteilung.'
                          : 'Das lässt sich nicht rückgängig machen. Die Schulleitung erhält eine Mitteilung.'
                }
                confirmLabel={
                    confirm === 'behalten'
                        ? 'Behalten'
                        : deletion.second_person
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
                            onSuccess: () => form.reset('reference'),
                        });
                    }
                }}
            />
        </PageSection>
    );
}
