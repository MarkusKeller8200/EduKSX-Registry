import { router, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Button } from '@eduksx/ui';
import { useState } from 'react';
import { PageSection } from '@/components/page-layout';
import type { IdentLinkState } from '@/types/accounts';
import { formatDate, type SharedProps } from '@/types/shared';

/**
 * Verknüpfung eines Kontos mit EduKSX-Ident in der Administration (#442): Stand, lösen und nach dem Lösen eine neue
 * freigeben. Warum etwas nicht geht, sagt der Server (`problem`).
 */
export default function IdentLinkSection({
    base,
    ident,
    disabled,
}: {
    base: string;
    ident: IdentLinkState;
    disabled: boolean;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const [confirm, setConfirm] = useState<'unlink' | 'release' | null>(null);
    const [busy, setBusy] = useState(false);
    const unlink = confirm === 'unlink';

    return (
        <PageSection id="ident" title="Anmeldung mit EduKSX-Ident" columns={1}>
            <div className="flex max-w-xl flex-col gap-4">
                {errors.ident ? (
                    <Alert variant="destructive">{errors.ident}</Alert>
                ) : null}
                <p>
                    {ident.linked_at
                        ? `Verknüpft seit ${formatDate(ident.linked_at)}.`
                        : ident.released_until
                          ? `Neue Verknüpfung freigegeben bis ${ident.released_until} Uhr. Die Person verknüpft selbst über die Anmeldeseite.`
                          : ident.blocked_at
                            ? `Gelöst am ${formatDate(ident.blocked_at)}. Neu verknüpfen kann die Person erst nach einer Freigabe.`
                            : 'Nicht verknüpft. Die Person kann ihr Konto selbst über die Anmeldeseite verknüpfen, sobald es aktiv ist und einen zweiten Faktor hat.'}
                </p>
                {ident.problem ? (
                    ident.linked_at || ident.blocked_at ? (
                        <Alert variant="info">{ident.problem}</Alert>
                    ) : null
                ) : ident.linked_at ? (
                    <div>
                        <Button
                            variant="outline"
                            loading={busy}
                            onClick={() => setConfirm('unlink')}
                        >
                            Verknüpfung lösen
                        </Button>
                    </div>
                ) : ident.blocked_at && disabled ? (
                    <Alert variant="info">
                        Das Konto ist gesperrt. Freigeben lässt sich eine neue
                        Verknüpfung erst nach dem Entsperren.
                    </Alert>
                ) : ident.blocked_at && ident.release_problem ? (
                    <Alert variant="info">{ident.release_problem}</Alert>
                ) : ident.blocked_at ? (
                    <div>
                        <Button
                            variant="outline"
                            loading={busy}
                            onClick={() => setConfirm('release')}
                        >
                            {ident.released_until
                                ? 'Freigabe verlängern'
                                : 'Neue Verknüpfung freigeben'}
                        </Button>
                    </div>
                ) : null}
            </div>
            <AlertDialog
                open={confirm !== null}
                onOpenChange={(value) => (value ? null : setConfirm(null))}
                title={
                    unlink
                        ? 'Verknüpfung lösen?'
                        : 'Neue Verknüpfung freigeben?'
                }
                description={
                    unlink
                        ? 'Alle Sitzungen der Person enden sofort. Sie meldet sich mit E-Mail und Passwort an und kann erst nach einer Freigabe neu verknüpfen. Sie erhält eine Mitteilung.'
                        : 'Bitte vorher persönlich oder telefonisch klären, dass die Person selbst neu verknüpfen will. Die Freigabe gilt 7 Tage und für eine Verknüpfung. Die Person erhält eine Mitteilung.'
                }
                confirmLabel={unlink ? 'Lösen' : 'Freigeben'}
                tone={unlink ? 'destructive' : 'default'}
                onConfirm={() => {
                    setConfirm(null);
                    router.post(
                        `${base}/${unlink ? 'ident-loesen' : 'ident-freigeben'}`,
                        {},
                        {
                            preserveScroll: true,
                            onStart: () => setBusy(true),
                            onFinish: () => setBusy(false),
                        },
                    );
                }}
            />
        </PageSection>
    );
}
